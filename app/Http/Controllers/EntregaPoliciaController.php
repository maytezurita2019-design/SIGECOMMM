<?php

namespace App\Http\Controllers;

use App\Models\{
    EntregaPolicia,
    LoteVale,
    NumeracionVale,
    ValeCombustible,
    TipoCombustible
};

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EntregaPoliciaController extends Controller
{
    private const CANTIDADES_PAGINA = [10, 30];

    public function index(Request $request)
    {
        $cantidadesPagina = self::CANTIDADES_PAGINA;
        $filtros = $request->validate([
            'mes' => ['nullable', Rule::in([...range(1, 12), 'todo'])],
            'anio' => 'required_if:mes,todo|nullable|integer|between:1900,2200',
            'por_pagina' => 'nullable|integer|in:'.implode(',', $cantidadesPagina),
        ]);
        $mes = $filtros['mes'] ?? null;
        if ($mes === null || $mes === '') {
            unset($filtros['anio']);
        }
        $porPagina = (int) ($filtros['por_pagina'] ?? 30);
        $consulta=EntregaPolicia::with('loteVale.serieCorrelativa')
            ->withExists('vales')
            ->when($mes && $mes !== 'todo', fn ($q) => $q->whereMonth('fecha_entrega', $mes))
            ->when($filtros['anio'] ?? null, fn ($q, $anio) => $q
                ->whereYear('fecha_entrega', $anio)
                ->whereHas('loteVale.periodo', fn ($periodo) => $periodo->where('anio', $anio)));
        $entregas=$consulta->orderByDesc('fecha_entrega')->orderByDesc('id')->paginate($porPagina)->appends($filtros);
        if ($request->expectsJson()) {
            return response()->json([
                'tabla' => view('entregas_policia.partials.filas_entregas', compact('entregas', 'filtros'))->render(),
                'paginacion' => (string) $entregas->links('conductores.partials.paginacion-solicitudes', [
                    'etiquetaPaginacion' => 'Páginas de entregas',
                ]),
                'resultados' => [
                    'inicio' => $entregas->firstItem() ?? 0,
                    'fin' => $entregas->lastItem() ?? 0,
                    'total' => $entregas->total(),
                ],
            ])->header('Cache-Control', 'private,no-store');
        }
        return view('entregas_policia.index', compact('entregas', 'filtros', 'porPagina', 'cantidadesPagina'));
    }

    public function show(Request $request, EntregaPolicia $entregaPolicia)
    {
        $entregaPolicia->load(['loteVale.periodo', 'loteVale.serieCorrelativa', 'usuario']);
        $resumen = app(\App\Services\DetalleEntregaPolicial::class)->resumen($entregaPolicia);
        $volver = route('entregas-policia.index', $request->only(['mes', 'anio', 'por_pagina', 'page']));

        return view('entregas_policia.show', compact('entregaPolicia', 'resumen', 'volver'));
    }

    public function create()
    {
        $fechaEntrega = now('America/La_Paz')->toDateString();
        $lotes = LoteVale::with('periodo')
            ->where('estado', true)
            ->whereHas('periodo', function ($q) use ($fechaEntrega) {
                $q->where('estado', true)
                    ->where('fecha_inicio', '<=', $fechaEntrega)
                    ->where('fecha_fin', '>=', $fechaEntrega);
            })
            ->whereDoesntHave('valesCombustible')
            ->whereDoesntHave('entregasPolicia')
            ->where(fn($q)=>$q->whereNull('serie_correlativa_id')->orWhereHas('serieCorrelativa',fn($s)=>$s->where('codigo_serie','POL-GAS')))
            ->orderBy('numero_inicial')
            ->get();

        $token = (string) Str::uuid();

        return view(
            'entregas_policia.create',
            compact('lotes', 'token', 'fechaEntrega')
        );
    }

    public function store(Request $request)
    {
        \App\Support\ActoresSistema::exigirOperacion();
        $datos = $request->validate([
            'lote_vale_id' =>
                'required|integer|exists:lotes_vales,id',

            'contrato' =>
                'required|string|max:150',

            'recibido_por' =>
                'required|string|max:150',

            'solicitud_token' =>
                'required|uuid',
        ]);

        $ahora = now('America/La_Paz');
        $fechaEntrega = $ahora->toDateString();
        $usuarioId = $request->user()->id;
        DB::transaction(function () use ($datos, $ahora, $fechaEntrega, $usuarioId) {

            $existente = EntregaPolicia::where(
                'solicitud_token',
                $datos['solicitud_token']
            )->first();

            if ($existente) {
                return $existente;
            }

            $lote = LoteVale::with('periodo')
                ->lockForUpdate()
                ->findOrFail($datos['lote_vale_id']);

            if (EntregaPolicia::where('lote_vale_id', $lote->id)->exists()) {
                throw ValidationException::withMessages([
                    'lote_vale_id' => 'Este lote ya fue entregado a la Polic?a.',
                ]);
            }

            if (
                !$lote->estado ||
                !$lote->periodo ||
                !$lote->periodo->estado
            ) {
                throw ValidationException::withMessages([
                    'lote_vale_id' =>
                        'El lote seleccionado no est? disponible.',
                ]);
            }

            $loteUtilizado = ValeCombustible::delLote((int) $lote->id)->exists();

            if ($loteUtilizado) {
                throw ValidationException::withMessages([
                    'lote_vale_id' =>
                        'Este lote ya tiene vales registrados y no puede entregarse completo a la Polic?a.',
                ]);
            }

            $fechaInicio = $lote->periodo
                ->fecha_inicio
                ->format('Y-m-d');

            $fechaFin = $lote->periodo
                ->fecha_fin
                ->format('Y-m-d');

            if (
                $fechaEntrega < $fechaInicio ||
                $fechaEntrega > $fechaFin
            ) {
                throw ValidationException::withMessages([
                    'lote_vale_id' => 'El período del lote debe incluir la fecha de hoy.',
                ]);
            }

            $inicio = (int) $lote->numero_inicial;
            $fin = (int) $lote->numero_final;

            $cantidad = $fin - $inicio + 1;

            $tipoGasolina = TipoCombustible::query()
                ->whereRaw("UPPER(nombre) LIKE ?", ['%GASOLINA%'])
                ->orderBy('id')->first();
            if (!$tipoGasolina) {
                throw ValidationException::withMessages([
                    'lote_vale_id' => 'Configure el tipo de combustible Gasolina antes de registrar esta entrega.',
                ]);
            }


            if ($cantidad < 1) {
                throw ValidationException::withMessages([
                    'lote_vale_id' =>
                        'El rango del lote seleccionado no es v?lido.',
                ]);
            }

           $serie = NumeracionVale::bloquear(
    (int) $lote->periodo->anio,
    'POL-GAS'
);

            if (
                $lote->serie_correlativa_id !== null
                && (int) $lote->serie_correlativa_id !== (int) $serie->id
            ) {
                throw ValidationException::withMessages([
                    'lote_vale_id' => 'El lote no corresponde a la serie POL-GAS de su gesti?n.',
                ]);
            }

/*
|--------------------------------------------------------------------------
| VERIFICAR N?MEROS DUPLICADOS DENTRO DE LA SERIE ACTIVA
|--------------------------------------------------------------------------
|
| Un mismo n?mero puede existir en una serie anterior.
| Por ejemplo:
|
| Serie 1 -> 000001
| Serie 2 -> 000001
|
| Lo que no puede existir es el mismo n?mero dos veces
| dentro de la misma serie.
|
*/

$numeroDuplicado = ValeCombustible::query()
    ->where('serie_correlativa_id', $serie->id)
    ->whereBetween(
        'numero_vale',
        [$inicio, $fin]
    )
    ->exists();

if ($numeroDuplicado) {
    throw ValidationException::withMessages([
        'lote_vale_id' =>
            'Uno o m?s n?meros de este lote ya est?n registrados en la serie activa.',
    ]);
}

            $entrega = EntregaPolicia::create([
                'lote_vale_id' => $lote->id,

                'contrato' =>
                    $datos['contrato'],

                'dependencia' => 'POLICIA',

                'recibido_por' =>
                    $datos['recibido_por'],

                'fecha_entrega' =>
                    $fechaEntrega,

                'solicitud_token' =>
                    $datos['solicitud_token'],

                'usuario_id' =>
                    $usuarioId,
            ]);

$bloque = [];
$tablaEmision = (new ValeCombustible())->tablaEmision();
$esPostgres = DB::connection()->getDriverName() === 'pgsql';
$qrDisponible = \Illuminate\Support\Facades\Schema::hasColumn($tablaEmision, 'qr_token');
if ($esPostgres && (int) DB::table('tipos_serie_correlativa')->where('codigo_serie', $serie->codigo_serie)->value('tipo_combustible_id') !== (int) $tipoGasolina->id) {
    throw ValidationException::withMessages(['lote_vale_id' => 'El combustible no corresponde a la serie de la entrega policial.']);
}

for ($numero = $inicio; $numero <= $fin; $numero++) {

$registroQr = $qrDisponible ? ValeCombustible::generarDatosQr() : [];
$fila = $registroQr + [
    'serie_correlativa_id' => $serie->id,
    'numero_vale' => $numero,
    'fecha' => $fechaEntrega,
    'anio' => (int) $serie->anio,
    'entrega_policia_id' => $entrega->id,
    'usuario_id' => $usuarioId,
    'apertura_programatica_id' => null,
    'tipo_combustible_id' => $tipoGasolina->id,
    'estado' => 'ENTREGADO',
    'created_at' => $ahora,
    'updated_at' => $ahora,
];
    if ($esPostgres) {
        unset($fila['tipo_combustible_id']);
        $fila['serie_correlativa_id'] = null;
    }
    $bloque[] = $fila;

    if (count($bloque) === 1000) {
        DB::table($tablaEmision)->insert($bloque);
        $bloque = [];
    }
}

if (!empty($bloque)) {
    DB::table($tablaEmision)->insert($bloque);
}

        }, 3);

        return redirect()->route('entregas-policia.index')
            ->with('success', 'Lote entregado correctamente a Policía');
    }

    /** Consulta del QR ya impreso: no asigna vales ni registra consumos. */
    public function consultaQr(string $token)
    {
        $vale=ValeCombustible::where('qr_token',$token)->whereNotNull('entrega_policia_id')->whereHas('serieCorrelativa',fn($q)=>$q->where('codigo_serie','POL-GAS'))->firstOrFail();
        return response()->view('entregas_policia.consulta_qr',compact('vale'))->header('Cache-Control','no-store')->header('Referrer-Policy','no-referrer')->header('X-Robots-Tag','noindex, nofollow');
    }
    public function vale(EntregaPolicia $entregaPolicia,ValeCombustible $valeCombustible)
    {
        abort_unless((int)$valeCombustible->entrega_policia_id===(int)$entregaPolicia->id,404);
        $lector=app(\App\Services\DetalleEntregaPolicial::class);
        $fila=$lector->filas(new \Illuminate\Database\Eloquent\Collection([$valeCombustible]))->first();
        $historial=$lector->historial($valeCombustible);
        return view('entregas_policia.vale',compact('entregaPolicia','valeCombustible','fila','historial'));
    }

    public function imprimir(
        EntregaPolicia $entregaPolicia
    ) {
        $vales = $entregaPolicia
            ->vales()
            ->whereIn('estado', ['ENTREGADO','ASIGNADO'])
            ->with(['periodo', 'serieCorrelativa', 'tipoCombustible', 'vehiculo'])
            ->orderBy('numero_vale')
            ->get();

        return response()->view(
            'entregas_policia.imprimir',
            compact(
                'entregaPolicia',
                'vales'
            )
        )->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function cerrar(Request $request, ValeCombustible $valeCombustible)
    {
        abort(410, 'Registre la anulaci?n de sobrantes desde el detalle de la entrega a Polic?a.');
    }
}
