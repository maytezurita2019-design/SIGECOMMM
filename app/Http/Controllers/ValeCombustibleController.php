<?php

namespace App\Http\Controllers;

use App\Exceptions\SolicitudNoEmitible;
use App\Models\{
    ValeCombustible,
    LoteVale,
    Vehiculo,
    AperturaProgramatica,
    TipoCombustible,
    EstacionServicio,
    NumeracionVale
};

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use App\Models\PrecioCombustible;
use App\Services\RevisionConsumoVale;

class ValeCombustibleController extends Controller
{
    private function lecturaPolicia($valor): ?string
    {
        $valor = trim((string) $valor);
        // Conservar los separadores de miles admitidos por el sistema.
        if (preg_match('/\A(?:[0-9]+|[0-9]{1,3}([., ])[0-9]{3}(?:\1[0-9]{3})*)\z/', $valor)) {
            return str_replace(['.', ',', ' '], '', $valor);
        }
        // Lecturas fraccionarias de horómetro; no convertirlas a enteros.
        if (preg_match('/\A[0-9]+[.,][0-9]+\z/', $valor)) return str_replace(',', '.', $valor);
        return null;
    }

    private function lecturasCronologicasPolicia(int $vehiculo, string $fecha, int $ignorar): array
    {
        $lecturas = ValeCombustible::where('vehiculo_id', $vehiculo)->where('id', '<>', $ignorar)
            ->where('estado', '!=', 'ANULADO')->whereNotNull('fecha')->whereNotNull('kilometraje')
            ->orderBy('fecha')->orderBy('id')->get(['fecha', 'kilometraje'])->map(function ($vale) {
                $numero = $this->lecturaPolicia($vale->kilometraje);
                return $numero === null ? null : ['fecha' => $vale->fecha->format('Y-m-d'), 'lectura' => $vale->kilometraje, 'numero' => $numero];
            })->filter()->values();
        $previas = $lecturas->filter(fn ($l) => $l['fecha'] < $fecha);
        $posteriores = $lecturas->filter(fn ($l) => $l['fecha'] > $fecha);
        $diaAnterior = $previas->last()['fecha'] ?? null;
        $diaPosterior = $posteriores->first()['fecha'] ?? null;
        $comparar = fn ($a, $b) => \Brick\Math\BigDecimal::of($a['numero'])->compareTo($b['numero']);
        return [
            'ultima' => $lecturas->last(),
            'anterior' => $previas->where('fecha', $diaAnterior)->sort($comparar)->last(),
            'posterior' => $posteriores->where('fecha', $diaPosterior)->sort($comparar)->first(),
        ];
    }

    public function lecturasPolicia(Request $request, ValeCombustible $valeCombustible)
    {
        abort_unless($valeCombustible->entregaPolicia && $valeCombustible->estado === 'ENTREGADO', 409);
        $datos = $request->validate([
            'vehiculo_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('vehiculos', 'id')->where('estado', true)],
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today',
                'after_or_equal:' . $valeCombustible->entregaPolicia->fecha_entrega->format('Y-m-d')],
        ]);
        return response()->json($this->lecturasCronologicasPolicia((int) $datos['vehiculo_id'], $datos['fecha'], $valeCombustible->id))
            ->header('Cache-Control', 'no-store, private');
    }

    private function esDiesel(TipoCombustible $tipo): bool
    {
        $nombre = mb_strtoupper(trim($tipo->nombre), 'UTF-8');

        return str_contains($nombre, 'DIESEL') || str_contains($nombre, 'DIÉSEL');
    }

    private function validarUbicacionGams(
        TipoCombustible $tipo,
        array $datos,
        ?ValeCombustible $valeExistente = null,
        bool $emision = false
    ): array {
        $idEstacion = $datos['estacion_servicio_id'] ?? $valeExistente?->estacion_servicio_id;

        if ($this->esDiesel($tipo)) {
            if ($emision && !$idEstacion) {
                throw ValidationException::withMessages([
                    'estacion_servicio_id' => 'Seleccione una estación de servicio activa.',
                ]);
            }

            $lugar = trim((string) (array_key_exists('lugar_entrega', $datos)
                ? $datos['lugar_entrega'] : $valeExistente?->lugar_entrega));
            if ($lugar === '') {
                throw ValidationException::withMessages([
                    'lugar_entrega' => 'Escriba el lugar de entrega para el vale de diésel.',
                ]);
            }

            if ($idEstacion) {
                $estacion = EstacionServicio::find($idEstacion);
                if (!$estacion) {
                    throw ValidationException::withMessages([
                        'estacion_servicio_id' => 'La estación de servicio seleccionada no existe.',
                    ]);
                }

                if (!$estacion->estado && (int) $idEstacion !== (int) $valeExistente?->estacion_servicio_id) {
                    throw ValidationException::withMessages([
                        'estacion_servicio_id' => 'Seleccione una estación activa.',
                    ]);
                }
            }

            return ['estacion_servicio_id' => $idEstacion, 'lugar_entrega' => $lugar];
        }

        $esGasolina = str_contains(mb_strtoupper($tipo->nombre, 'UTF-8'), 'GASOLINA');
        if (!$esGasolina) {
            throw ValidationException::withMessages([
                'tipo_combustible_id' => 'GAMS solo puede emitir vales de gasolina o diésel.',
            ]);
        }

        if ($emision && !$idEstacion) {
            throw ValidationException::withMessages([
                'estacion_servicio_id' => 'Seleccione una estación de servicio activa.',
            ]);
        }

        if ($idEstacion) {
            $estacion = EstacionServicio::find($idEstacion);
            if (!$estacion) {
                throw ValidationException::withMessages([
                    'estacion_servicio_id' => 'La estación de servicio seleccionada no existe.',
                ]);
            }

            if (!$estacion->estado && (int) $idEstacion !== (int) $valeExistente?->estacion_servicio_id) {
                throw ValidationException::withMessages([
                    'estacion_servicio_id' => 'Seleccione una estación activa.',
                ]);
            }
        }

        return ['estacion_servicio_id' => $idEstacion, 'lugar_entrega' => null];
    }

    private function normalizarDecimales(Request $request): void
    {
        foreach (['cantidad_litros', 'precio_unitario'] as $campo) {
            if (is_string($request->input($campo))) {
                $valor = trim($request->input($campo));

                $request->merge([
                    $campo => $valor === ''
                        ? null
                        : str_replace(',', '.', $valor)
                ]);
            }
        }
    }
    private function validarKilometrajeAnterior(int $vehiculoId, string $nuevo, ?int $valeIgnorarId = null): void
    {
        if (!preg_match(Vehiculo::FORMATO_KILOMETRAJE, $nuevo)) {
            return;
        }

        $lectura = \Brick\Math\BigInteger::of($nuevo);
        if ($lectura->isGreaterThan(PHP_INT_MAX)) {
            throw ValidationException::withMessages([
                'kilometraje' => 'El kilometraje supera el máximo permitido.',
            ]);
        }

        $consulta = ValeCombustible::query()
            ->where('vehiculo_id', $vehiculoId)
            ->where('estado', '!=', 'ANULADO')
            ->whereNotNull('kilometraje');

        if ($valeIgnorarId !== null) {
            $consulta->where('id', '<>', $valeIgnorarId);
        }

        $ultimoVale = $consulta->orderByDesc('fecha')->orderByDesc('id')->lazy(100)
            ->first(fn ($vale) => preg_match(Vehiculo::FORMATO_KILOMETRAJE, (string) $vale->kilometraje));

        if ($ultimoVale && $lectura->isLessThan($ultimoVale->kilometraje)) {
            $formatear = fn (string $lectura) => preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', ltrim($lectura, '0') ?: '0');
            throw ValidationException::withMessages([
                'kilometraje' => 'El kilometraje ingresado ('.$formatear($nuevo)
                    .' km) es menor al último kilometraje registrado para este vehículo ('.$formatear($ultimoVale->kilometraje)
                    .' km). Verifique el dato antes de continuar.',
            ]);
        }
    }

    private function calcularTotal(array $datos): ?string
    {
        if (!isset(
            $datos['cantidad_litros'],
            $datos['precio_unitario']
        )) {
            return null;
        }

        return \App\Services\RevisionConsumoVale::total(
            (string) $datos['cantidad_litros'],
            (string) $datos['precio_unitario']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | LISTADO DE VALES
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        $filtros = $request->only(['buscar', 'numero_vale', 'mes', 'anio', 'por_pagina', 'page']);
        $filtros['anio'] ??= now()->year;
        $filtros['estado_vale'] = $request->input('estado');
        $filtros['combustible'] = match ($request->input('combustible')) {
            'gasolina' => 'GAMS-GAS',
            'diesel' => 'GAMS-DIE',
            default => null,
        };

        $numero = $filtros['numero_vale'] ?? '';
        if ($request->input('tipo') === 'POLICIA'
            || (is_string($numero) && str_starts_with($numero, 'POL-GAS-'))) {
            return redirect()->route('lotes-vales.index');
        }

        $datos = \Illuminate\Support\Facades\Validator::make(
            $filtros, CargaConductorController::reglasFiltros()
        )->validated();

        return redirect()->route('cargas-conductores.index', array_filter($datos, fn ($valor) => $valor !== null && $valor !== ''));
    }

    /*
    |--------------------------------------------------------------------------
    | FORMULARIO PARA EMITIR VALE GAMS
    |--------------------------------------------------------------------------
    */

   public function create(Request $request)
{
$request->validate([
    'combustible' => 'nullable|in:gasolina,diesel',
]);

$combustibleSeleccionado = $request->query('combustible', 'gasolina');
    $solicitudEmision = null;
    if ($request->filled('solicitud_id') || old('solicitud_id')) {
        $request->validate(['solicitud_id'=>'nullable|integer']);
        $solicitudEmision = \App\Models\SolicitudVale::with('tipoCombustible')->findOrFail($request->input('solicitud_id',old('solicitud_id')));
        if ($impedimento = $solicitudEmision->impedimentoEmision()) {
            return redirect()->route('solicitudes-vales.index')->with('solicitud_aviso', $impedimento);
        }
        $tipoSolicitado = $solicitudEmision->tipoCombustible;
        $codigoSolicitado = $tipoSolicitado?->estado
            ? NumeracionVale::codigoSerie(null, 'GAMS', $tipoSolicitado->nombre)
            : null;
        if ($codigoSolicitado === null) {
            return redirect()->route('solicitudes-vales.index')
                ->with('solicitud_aviso', 'El combustible solicitado ya no está disponible para emitir un vale GAMS.');
        }
        $combustibleSeleccionado = $codigoSolicitado === 'GAMS-DIE' ? 'diesel' : 'gasolina';
    }
    $vehiculos = Vehiculo::with([
        'unidad',
        'aperturaProgramatica.fuenteFinanciamiento',
        'aperturaProgramatica.organismoFinanciador',
    ])
        ->where('estado', true)
        ->when($solicitudEmision,fn($q)=>$q->whereKey($solicitudEmision->vehiculo_id))
        ->orderBy('codigo')
        ->get();

    $tiposCombustible = TipoCombustible::where('estado', true)
        ->orderBy('nombre')
        ->get();

    $anio = (int) now()->year;
    $numerosSugeridos = [];
    $numerosFormateadosSugeridos = [];
    $erroresSugeridos = [];
    $codigosSerieSugeridos = [];
    $estadosSerieSugeridos = [];
    foreach ($tiposCombustible as $tipo) {
        $codigo = NumeracionVale::codigoSerie(null, 'GAMS', $tipo->nombre);
        if ($codigo !== null) {
            $codigosSerieSugeridos[$tipo->id] = $codigo;
            try {
                $numero = NumeracionVale::siguiente($anio, $codigo);
                $estadoSerie = NumeracionVale::estado($codigo, $anio) ?? 'ACTIVA';
                $numerosSugeridos[$tipo->id] = $numero;
                $estadosSerieSugeridos[$tipo->id] = $estadoSerie;
                $numerosFormateadosSugeridos[$tipo->id] = NumeracionVale::formatearNumero(
                    $codigo,
                    $anio,
                    $numero
                );
                if ($estadoSerie !== 'ACTIVA') {
                    $erroresSugeridos[$codigo] = "La serie {$codigo} del año {$anio} está EN_CONFIGURACION. TECNICO debe activarla antes de emitir.";
                }
            } catch (\RuntimeException $exception) {
                $erroresSugeridos[$codigo] = $this->mensajeSerieNoConfigurada($exception);
            }
        }
    }

    $codigoSerieSeleccionada = $combustibleSeleccionado === 'diesel' ? 'GAMS-DIE' : 'GAMS-GAS';
    $tipoSeleccionadoId = $solicitudEmision?->tipo_combustible_id
        ?? array_search($codigoSerieSeleccionada, $codigosSerieSugeridos, true);
    $numeroSugerido = $tipoSeleccionadoId === false
        ? ''
        : ($numerosFormateadosSugeridos[$tipoSeleccionadoId] ?? '');

    $estacionesServicio = EstacionServicio::where('estado', true)
        ->orderBy('nombre')
        ->get();

    return view(
        'vales_combustible.create',
        compact(
            'vehiculos',
            'solicitudEmision',
            'anio',
            'numeroSugerido',
            'tiposCombustible',
            'estacionesServicio',
            'numerosSugeridos',
            'numerosFormateadosSugeridos',
            'erroresSugeridos',
            'estadosSerieSugeridos',
            'combustibleSeleccionado',
            'codigoSerieSeleccionada',
            'codigosSerieSugeridos'
        ) + ['contexto' => CargaConductorController::contextoConsulta($request)]
    );
}

    public function previsualizarSerie(Request $request)
    {
        $datos = $request->validate([
            'anio' => ['required', 'integer', 'between:2026,' . ((int) now()->year + 1)],
        ]);
        $anio = (int) $datos['anio'];
        $series = [];

        foreach (['GAMS-GAS', 'GAMS-DIE'] as $codigo) {
            try {
                $numero = NumeracionVale::siguiente($anio, $codigo);
                $series[$codigo] = [
                    'disponible' => true,
                    'numero' => $numero,
                    'formateado' => NumeracionVale::formatearNumero($codigo, $anio, $numero),
                    'estado' => NumeracionVale::estado($codigo, $anio) ?? 'ACTIVA',
                    'activa' => NumeracionVale::estado($codigo, $anio) === 'ACTIVA',
                ];
                if (!$series[$codigo]['activa']) {
                    $series[$codigo]['mensaje'] = "La serie {$codigo} del año {$anio} está EN_CONFIGURACION. TECNICO debe activarla antes de emitir.";
                }
            } catch (\RuntimeException $exception) {
                $series[$codigo] = [
                    'disponible' => false,
                    'mensaje' => $this->mensajeSerieNoConfigurada($exception),
                ];
            }
        }

        return response()->json([
            'anio' => $anio,
            'series' => $series,
        ]);
    }

    private function mensajeSerieNoConfigurada(\RuntimeException $exception): string
    {
        if (
            str_contains($exception->getMessage(), 'requiere configuración')
            || str_contains($exception->getMessage(), 'Falta la serie histórica')
        ) {
            return 'Las series correlativas del año seleccionado todavía no han sido configuradas. Solicite al TECNICO iniciar el nuevo año.';
        }
        if (str_contains($exception->getMessage(), 'EN_CONFIGURACION')) {
            return $exception->getMessage();
        }

        return $exception->getMessage();
    }
    /*
    |--------------------------------------------------------------------------
    | GUARDAR / EMITIR VALE GAMS
    |--------------------------------------------------------------------------
    */

   public function store(Request $request)
{
    $request->validate(['solicitud_id'=>'nullable|integer|exists:solicitudes_vales,id']);
    $request->validate(['emision_token' => ['nullable', 'uuid']]);
    try {
        if (!$request->filled('emision_token')) {
            return $this->emitirGams($request);
        }

        // Un formulario representa una emisión, incluso ante doble clic o reenvío.
        $cache = \Illuminate\Support\Facades\Cache::store('file');
        $clave = 'emision-gams:' . hash('sha256', auth()->id() . ':' . $request->input('solicitud_id') . ':' . $request->input('emision_token'));
        return $cache->lock($clave . ':lock', 120)->block(5, function () use ($cache, $clave, $request) {
            if ($destino = $cache->get($clave)) {
                return redirect()->to($destino);
            }
            $respuesta = $this->emitirGams($request);
            $cache->forever($clave, $respuesta->getTargetUrl());
            return $respuesta;
        });
    } catch (SolicitudNoEmitible $exception) {
        return redirect()->route('solicitudes-vales.index')->with('solicitud_aviso', $exception->getMessage());
    } catch (\Illuminate\Contracts\Cache\LockTimeoutException $exception) {
        throw ValidationException::withMessages([
            'emision_token' => 'La emisión sigue en proceso. Espere y vuelva a enviar este mismo formulario.',
        ]);
    }
}

   protected function emitirGams(Request $request)
{
    $this->normalizarDecimales($request);
    abort_unless(auth()->user()?->can('vales-gams-operar'), 403);
    $vinculado = $request->filled('solicitud_id');

    $datos = $request->validate([
        'numero_vale' => ['prohibited'],
        'serie_correlativa_id' => ['prohibited'],
        'combustible' => ['nullable', 'in:gasolina,diesel'],
        'fecha' => 'required|date|before_or_equal:today',
        'tipo_combustible_id' => ($vinculado ? 'sometimes' : 'required').'|integer|exists:tipos_combustible,id',
        'estacion_servicio_id' => 'nullable|integer|exists:estaciones_servicio,id',
        'lugar_entrega' => 'nullable|string|max:150',

        'vehiculo_id' =>
            ($vinculado ? 'sometimes' : 'required').'|integer|exists:vehiculos,id,estado,1',

        'detalle_asignacion' => [
            'required',
            'string',
            'max:1000',
        ],

        'kilometraje' => Vehiculo::REGLAS_KILOMETRAJE,
    ], [
        'kilometraje.required' => 'Debe ingresar el kilometraje u horómetro para emitir el vale.',
        'kilometraje.regex' => Vehiculo::MENSAJE_KILOMETRAJE,
    ]);

    $vale = DB::transaction(function () use ($datos, $vinculado) {
    $solicitud = $vinculado ? app(\App\Services\SolicitudValeService::class)->paraEmitir($datos) : null;
    if ($solicitud) {
        $datos['tipo_combustible_id'] = $solicitud->tipo_combustible_id;
        $datos['vehiculo_id'] = $solicitud->vehiculo_id;
    }

    $tipoCombustible = TipoCombustible::whereKey($datos['tipo_combustible_id'])->where('estado', true)->first();
    if (!$tipoCombustible) {
        throw ValidationException::withMessages(['tipo_combustible_id' => 'El combustible debe estar activo.']);
    }
    $codigoSerie = NumeracionVale::codigoSerie(null, 'GAMS', $tipoCombustible->nombre);
    if ($codigoSerie === null) {
        throw ValidationException::withMessages([
            'tipo_combustible_id' => 'GAMS solo puede emitir vales de gasolina o diésel.',
        ]);
    }

    if (isset($datos['combustible'])) {
        $serieEsperada = $datos['combustible'] === 'diesel' ? 'GAMS-DIE' : 'GAMS-GAS';
        if ($codigoSerie !== $serieEsperada) {
            throw ValidationException::withMessages([
                'tipo_combustible_id' => 'El combustible debe coincidir con el módulo GAMS seleccionado.',
            ]);
        }
    }
    $this->validarKilometrajeAnterior((int) $datos['vehiculo_id'], $datos['kilometraje']);

    $datos = array_merge(
        $datos,
        $this->validarUbicacionGams($tipoCombustible, $datos, emision: true)
    );

    $vehiculo = Vehiculo::with([
        'unidad',
        'aperturaProgramatica.fuenteFinanciamiento',
        'aperturaProgramatica.organismoFinanciador',
    ])
        ->where('estado', true)
        ->findOrFail($datos['vehiculo_id']);

    if (!$vehiculo->apertura_programatica_id) {
        throw \Illuminate\Validation\ValidationException::withMessages([
            'vehiculo_id' =>
                'El vehículo seleccionado no tiene una Apertura Programática asignada. Edite el vehículo y asigne AP, FF y OF antes de emitir el vale.',
        ]);
    }

    if (!$vehiculo->aperturaProgramatica) {
        throw \Illuminate\Validation\ValidationException::withMessages([
            'vehiculo_id' =>
                'La Apertura Programática asignada al vehículo no existe.',
        ]);
    }

    if (!$vehiculo->aperturaProgramatica->estado) {
        throw \Illuminate\Validation\ValidationException::withMessages([
            'vehiculo_id' =>
                'La Apertura Programática asignada al vehículo está inactiva.',
        ]);
    }

    $datos['apertura_programatica_id'] =
        $vehiculo->apertura_programatica_id;

    $datos['observacion'] = null;

            $anio = (int) date(
                'Y',
                strtotime($datos['fecha'])
            );

/*
|--------------------------------------------------------------------------
| BLOQUEAR SERIE ACTIVA
|--------------------------------------------------------------------------
|
| Esto evita que dos usuarios puedan emitir el mismo número
| simultáneamente.
|
*/

try {
    $serie = NumeracionVale::bloquear($anio, $codigoSerie);
} catch (\RuntimeException $exception) {
    if (
        str_contains($exception->getMessage(), 'no está configurada')
        || str_contains($exception->getMessage(), 'Falta la serie histórica')
        || str_contains($exception->getMessage(), 'EN_CONFIGURACION')
    ) {
        throw ValidationException::withMessages([
            'fecha' => $this->mensajeSerieNoConfigurada($exception),
        ]);
    }

    throw $exception;
}

/*
|--------------------------------------------------------------------------
| SIGUIENTE NÚMERO DE LA SERIE ACTIVA
|--------------------------------------------------------------------------
|
| Cada serie mantiene su propio correlativo.
| No se consideran números pertenecientes a series anteriores.
|
*/

$numero = ((int) $serie->ultimo_numero) + 1;

if ($numero > NumeracionVale::limite($codigoSerie, $anio)) {
    throw ValidationException::withMessages([
        'numero_vale' => 'La serie alcanzó su número máximo. No se puede emitir otro vale.',
    ]);
}

/*
|--------------------------------------------------------------------------
| VERIFICAR QUE EL NÚMERO NO EXISTA EN LA SERIE ACTIVA
|--------------------------------------------------------------------------
|
| El mismo número puede existir en una serie anterior.
| Lo que no puede repetirse es dentro de la misma serie.
|
*/

$existe = ValeCombustible::query()
    ->where('serie_correlativa_id', $serie->id)
    ->where('numero_vale', $numero)
    ->exists();

if ($existe) {
    throw ValidationException::withMessages([
        'numero_vale' =>
            'El número de vale ' .
            NumeracionVale::formatear(
    $codigoSerie,
    $anio,
    $numero
) .
            ' ya existe en la serie activa.',
    ]);
}

/*
|--------------------------------------------------------------------------
| ACTUALIZAR NUMERACIÓN DE LA SERIE
|--------------------------------------------------------------------------
*/

NumeracionVale::avanzar(
    $serie,
    $numero
);

/*
|--------------------------------------------------------------------------
| CREAR VALE GAMS
|--------------------------------------------------------------------------
|
| El vale se asocia a su serie correlativa.
|
*/

$vale = ValeCombustible::create([
    ...($solicitud ? ['conductor_nombre'=>$solicitud->datos_conductor['nombre'],'conductor_ci'=>$solicitud->datos_conductor['ci'],'conductor_cargo'=>$solicitud->datos_conductor['cargo']] : []),
    'serie_correlativa_id' => $serie->id,
    'numero_vale' => $numero,
    'fecha' => $datos['fecha'],
    'anio' => (int) $serie->anio,
    'tipo_combustible_id' => $datos['tipo_combustible_id'],
    'estacion_servicio_id' => $datos['estacion_servicio_id'],
    'lugar_entrega' => $datos['lugar_entrega'],

    'vehiculo_id' => $datos['vehiculo_id'],

    'apertura_programatica_id' =>
        $datos['apertura_programatica_id'],

    'kilometraje' =>
        $datos['kilometraje'] ?? null,

    'observacion' =>
        $datos['observacion'] ?? null,

    'detalle_asignacion' =>
        $datos['detalle_asignacion'],

    'usuario_id' =>
        auth()->id(),

    'estado' => 'EMITIDO',
]);
        if ($solicitud) {
            $solicitud->update(['vale_id'=>$vale->id,'tipo_combustible_id'=>$vale->tipo_combustible_id,'estado'=>'ATENDIDA']);
            app(\App\Services\SolicitudValeService::class)->auditar($solicitud,'ATENDER SOLICITUD');
        }
        return $vale;
        }, 3);

        /*
        |--------------------------------------------------------------------------
        | EMITIR E IMPRIMIR
        |--------------------------------------------------------------------------
        */

        if ($request->boolean('imprimir')) {

            return redirect()->route(
                'vales-combustible.imprimir',
                [
                    'valeCombustible' => $vale,
                    'auto' => 1
                ]
            );
        }

        /*
        |--------------------------------------------------------------------------
        | EMITIR SIN IMPRIMIR
        |--------------------------------------------------------------------------
        */


return redirect()
    ->route('vales-combustible.show', $vale)
    ->with(
        'success',
        'Vale GAMS N.º ' .
NumeracionVale::formatear(
    $vale->tipoCombustible &&
    str_contains(mb_strtoupper($vale->tipoCombustible->nombre), 'GASOLINA')
        ? 'GAMS-GAS'
        : 'GAMS-DIE',
    (int) $vale->anio,
    (int) $vale->numero_vale
).
        ' emitido correctamente.'
    );
    }

    /*
    |--------------------------------------------------------------------------
    | MOSTRAR VALE
    |--------------------------------------------------------------------------
    */

    public function showDesdeSolicitudes(ValeCombustible $valeCombustible)
    {
        abort_unless($valeCombustible->esMunicipal(), 404);

        return $this->show($valeCombustible);
    }

   public function show(ValeCombustible $valeCombustible)
{
    $valeCombustible->load([
        'loteVale',
        'periodo',
        'entregaPolicia.loteVale.periodo',
        'tipoCombustible',
        'serieCorrelativa',
        'estacionServicio',
        'vehiculo.unidad',
        'aperturaProgramatica',
        'usuario'
    ]);

    $request = request();
    $navegacion = $this->navegacionVale($valeCombustible, $request);
    if ($request->routeIs('solicitudes-vales.vale')) {
        $filtrosSolicitudes = SolicitudValeController::filtrosNavegacion($request);
        $navegacion['volverVale'] = route('solicitudes-vales.index', $filtrosSolicitudes);
        $navegacion['parametrosAnulacion'] = [
            'valeCombustible' => $valeCombustible, 'origen' => 'solicitudes', ...$filtrosSolicitudes,
        ];
    }
    $vista = view(
        'vales_combustible.show',
        compact('valeCombustible') + $navegacion
    );
    return session()->has('clave_consumo_entrega')
        ? response($vista)->header('Cache-Control', 'no-store, private')
        : $vista;
}

    /*
    |--------------------------------------------------------------------------
    | IMPRIMIR VALE
    |--------------------------------------------------------------------------
    */

    public function imprimir(
        ValeCombustible $valeCombustible
    ) {
        abort_if(
            !$valeCombustible->entrega_policia_id &&
            $valeCombustible->estado === 'ANULADO',
            409,
            'No se pueden imprimir vales anulados.'
        );

        if (
            $valeCombustible->entrega_policia_id &&
            $valeCombustible->estado === 'ENTREGADO'
        ) {

            return view(
                'entregas_policia.imprimir',
                [
                    'entregaPolicia' =>
                        $valeCombustible->entregaPolicia,

                    'vales' =>
                        collect([$valeCombustible])
                ]
            );
        }

        $valeCombustible->load([
            'periodo',
            'vehiculo.unidad',
            'aperturaProgramatica.fuenteFinanciamiento',
            'aperturaProgramatica.organismoFinanciador',
            'usuario',
            'tipoCombustible',
            'serieCorrelativa',
            'estacionServicio',
        ]);

        $numeroValeFormateado = $valeCombustible->numero_vale_formateado;

        if (!$valeCombustible->entrega_policia_id) {
            $numeroValeFormateado = $valeCombustible->numero_vale_completo;
            return view('vales_combustible.imprimir_gams', compact('valeCombustible', 'numeroValeFormateado'));
        }

        return view(
            'vales_combustible.imprimir',
            compact('valeCombustible', 'numeroValeFormateado')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | EDITAR VALE POLICÍA
    |--------------------------------------------------------------------------
    */

    private function navegacionVale(ValeCombustible $vale, Request $request): array
    {
        $contexto = CargaConductorController::contextoConsulta($request);
        $parametrosVale = ['valeCombustible' => $vale, ...$contexto];

        return [
            'parametrosVale' => $parametrosVale,
            'parametrosAnulacion' => $parametrosVale,
            'volverVale' => route('cargas-conductores.index', $contexto['consulta'] ?? []),
        ];
    }

  public function edit(ValeCombustible $valeCombustible)
{
    $valeCombustible->exigirMunicipal();
    abort_if($valeCombustible->entrega_policia_id && in_array($valeCombustible->estado,['ENTREGADO','ASIGNADO'],true),403,'Registre el informe y verifique las facturas desde Control de Policía.');
    /*
    |--------------------------------------------------------------------------
    | POLICÍA
    |--------------------------------------------------------------------------
    */


    /*
    |--------------------------------------------------------------------------
    | GAMS
    |--------------------------------------------------------------------------
    */

    abort_unless(
        in_array(
            $valeCombustible->estado,
            ['EMITIDO', 'COMPLETADO']
        ),
        409,
        'Este vale GAMS no puede modificarse.'
    );

    abort_if($valeCombustible->consumo_verificacion !== null, 409, 'El consumo enviado debe gestionarse desde la revisión del vale.');

    $valeCombustible->load([
        'vehiculo.unidad',
        'vehiculo.aperturaProgramatica.fuenteFinanciamiento',
        'vehiculo.aperturaProgramatica.organismoFinanciador',
        'tipoCombustible',
        'serieCorrelativa',
        'estacionServicio',
    ]);

    $vehiculos = Vehiculo::with([
        'unidad',
        'aperturaProgramatica.fuenteFinanciamiento',
        'aperturaProgramatica.organismoFinanciador',
    ])
        ->where(function ($query) use ($valeCombustible) {

            $query->where('estado', true);

            if ($valeCombustible->vehiculo_id) {
                $query->orWhere(
                    'id',
                    $valeCombustible->vehiculo_id
                );
            }
        })
        ->orderBy('codigo')
        ->get();

    $tiposCombustible = TipoCombustible::where('estado', true)
        ->orderBy('nombre')
        ->get();

    $estacionesServicio = EstacionServicio::where('estado', true)
        ->when($valeCombustible->estacion_servicio_id, function ($query) use ($valeCombustible) {
            $query->orWhere('id', $valeCombustible->estacion_servicio_id);
        })
        ->orderBy('nombre')
        ->get();

    return view(
        'vales_combustible.edit',
        compact(
            'valeCombustible',
            'vehiculos',
            'tiposCombustible',
            'estacionesServicio'
        ) + $this->navegacionVale($valeCombustible, request())
    );
}    /*
    |--------------------------------------------------------------------------
    | ACTUALIZAR VALE POLICÍA
    |--------------------------------------------------------------------------
    */

   public function update(
    Request $request,
    ValeCombustible $valeCombustible
) {
    $valeCombustible->exigirMunicipal();
    abort_if($valeCombustible->entrega_policia_id && in_array($valeCombustible->estado,['ENTREGADO','ASIGNADO'],true),403,'Registre el informe y verifique las facturas desde Control de Policía.');
    NumeracionVale::exigirGestionActual((int) $valeCombustible->anio);

    /*
    |--------------------------------------------------------------------------
    | POLICÍA
    |--------------------------------------------------------------------------
    */



   /*
|--------------------------------------------------------------------------
| GAMS
|--------------------------------------------------------------------------
*/

abort_unless(
    $valeCombustible->entrega_policia_id === null &&
    in_array(
        $valeCombustible->estado,
        ['EMITIDO', 'COMPLETADO']
    ),
    409,
    'Este vale GAMS no puede modificarse.'
);

$this->normalizarDecimales($request);

$estaCompletado =
    $valeCombustible->estado === 'COMPLETADO';


$reglas = [

    'fecha' => [
        'required',
        'date',
        'before_or_equal:today',
    ],

    'vehiculo_id' => [
        'required',
        'integer',
        'exists:vehiculos,id',
    ],

    'kilometraje' => $request->input('kilometraje') === $valeCombustible->kilometraje
        ? ['required', 'string', 'max:50']
        : Vehiculo::REGLAS_KILOMETRAJE,

    'estacion_servicio_id' => [
        'nullable',
        'integer',
        'exists:estaciones_servicio,id',
    ],

    'lugar_entrega' => ['nullable', 'string', 'max:150'],
];


/*
|--------------------------------------------------------------------------
| DATOS DE CARGA PARA VALES COMPLETADOS
|--------------------------------------------------------------------------
*/

if ($estaCompletado) {

    $reglas['tipo_combustible_id'] = $valeCombustible->tipo_combustible_id === null
        ? ['required', 'integer', 'exists:tipos_combustible,id']
        : ['required', 'integer', 'in:' . $valeCombustible->tipo_combustible_id];

    $reglas['numero_factura'] = [
        'required',
        'string',
        'max:50',
    ];

    $reglas['cantidad_litros'] = [
        'required',
        'numeric',
        'gt:0',
        'regex:/^\d{1,8}(?:\.\d{1,13})?$/',
    ];

    $reglas['fecha_carga'] = 'nullable|date_format:Y-m-d|before_or_equal:today|after_or_equal:fecha';

    $reglas['observacion'] = [
        'nullable',
        'string',
        'max:1000',
    ];
}


$datos = $request->validate($reglas, ['kilometraje.regex' => Vehiculo::MENSAJE_KILOMETRAJE]);

$tipoVale = null;
if ($estaCompletado) {
    $tipoVale = TipoCombustible::findOrFail($datos['tipo_combustible_id']);
    if (!$tipoVale->estado && (int) $tipoVale->id !== (int) $valeCombustible->tipo_combustible_id) {
        throw ValidationException::withMessages([
            'tipo_combustible_id' => 'Seleccione un combustible activo.',
        ]);
    }

    if ($valeCombustible->tipo_combustible_id === null) {
        $codigoCombustible = NumeracionVale::codigoSerie(null, 'GAMS', $tipoVale->nombre);
        $serie = $valeCombustible->serieCorrelativa()->first();
        if ($codigoCombustible === null || !$serie || $serie->codigo_serie !== $codigoCombustible) {
            throw ValidationException::withMessages([
                'tipo_combustible_id' => 'No se puede asignar ese combustible porque no coincide con la serie correlativa del vale.',
            ]);
        }
    }
} elseif ($valeCombustible->tipo_combustible_id !== null) {
    $tipoVale = TipoCombustible::findOrFail($valeCombustible->tipo_combustible_id);
}

if ($tipoVale !== null) {
    $datos = array_merge(
        $datos,
        $this->validarUbicacionGams($tipoVale, $datos, $valeCombustible)
    );
} else {
    $datos['lugar_entrega'] = null;
}

$this->validarKilometrajeAnterior((int) $datos['vehiculo_id'], $datos['kilometraje'], $valeCombustible->id);

/*
|--------------------------------------------------------------------------
| VEHÍCULO
|--------------------------------------------------------------------------
*/

$vehiculo = Vehiculo::with([
    'unidad',
    'aperturaProgramatica.fuenteFinanciamiento',
    'aperturaProgramatica.organismoFinanciador',
])
    ->findOrFail($datos['vehiculo_id']);


if (!$vehiculo->estado) {

    throw ValidationException::withMessages([
        'vehiculo_id' =>
            'El vehículo seleccionado está inactivo.',
    ]);
}


if (!$vehiculo->apertura_programatica_id) {

    throw ValidationException::withMessages([
        'vehiculo_id' =>
            'El vehículo seleccionado no tiene una Apertura Programática asignada.',
    ]);
}


if (!$vehiculo->aperturaProgramatica) {

    throw ValidationException::withMessages([
        'vehiculo_id' =>
            'La Apertura Programática asignada al vehículo no existe.',
    ]);
}


if (!$vehiculo->aperturaProgramatica->estado) {

    throw ValidationException::withMessages([
        'vehiculo_id' =>
            'La Apertura Programática asignada al vehículo está inactiva.',
    ]);
}


$datos['apertura_programatica_id'] =
    $vehiculo->apertura_programatica_id;


/*
|--------------------------------------------------------------------------
| RECALCULAR TOTAL SI ESTÁ COMPLETADO
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| ACTUALIZAR
|--------------------------------------------------------------------------
*/

DB::transaction(function () use (
    $valeCombustible,
    $datos,
    $estaCompletado
) {

    $vale = ValeCombustible::buscarParaActualizar($valeCombustible->id);


    $vale->exigirMunicipal();
    abort_unless(
        $vale->entrega_policia_id === null &&
        in_array(
            $vale->estado,
            ['EMITIDO', 'COMPLETADO']
        ),
        409,
        'Este vale GAMS no puede modificarse.'
    );


    abort_if($vale->consumo_verificacion !== null, 409, 'Este consumo debe gestionarse mediante su revisión.');

    // Si se cambia la asignación antes del envío, la credencial entregada deja de autorizarlo.
    if ($vale->consumo_clave_hash !== null) {
        $vale->consumo_clave_hash = null;
    }

    $actualizacion = [

        'fecha' =>
            $datos['fecha'],

        'vehiculo_id' =>
            $datos['vehiculo_id'],

        'kilometraje' =>
            $datos['kilometraje'] ?? null,

        'apertura_programatica_id' =>
            $datos['apertura_programatica_id'],

        'estacion_servicio_id' =>
            $datos['estacion_servicio_id'] ?? $valeCombustible->estacion_servicio_id,

        'lugar_entrega' => $datos['lugar_entrega'],
    ];


    if ($estaCompletado) {
        $fechaCarga = $datos['fecha_carga'] ?? $vale->fecha_carga?->toDateString();
        if ($fechaCarga !== null && $fechaCarga < $datos['fecha']) {
            throw ValidationException::withMessages(['fecha_carga' => 'La carga no puede ser anterior a la emisión.']);
        }
        $datos['precio_unitario'] = app(RevisionConsumoVale::class)
            ->precioAplicado($vale, (int) $datos['tipo_combustible_id'], $fechaCarga);
        $datos['total'] = $this->calcularTotal($datos);

        $actualizacion += [
            'fecha_carga' => $fechaCarga,

            'tipo_combustible_id' =>
                $datos['tipo_combustible_id'],

            'numero_factura' =>
                $datos['numero_factura'],

            'cantidad_litros' =>
                $datos['cantidad_litros'],

            'precio_unitario' =>
                $datos['precio_unitario'],

            'total' =>
                $datos['total'],

            'observacion' =>
                $datos['observacion'] ?? null,

            'estado' =>
                'COMPLETADO',
        ];
    }


    $vale->update($actualizacion);

}, 3);


return redirect()
    ->route(
        'vales-combustible.show',
        ['valeCombustible' => $valeCombustible, ...CargaConductorController::contextoConsulta($request)]
    )
    ->with(
        'success',
        $estaCompletado
            ? 'Vale completado actualizado correctamente.'
            : 'Vale actualizado correctamente.'
    );}
    /*
    |--------------------------------------------------------------------------
    | FORMULARIO COMPLETAR GAMS
    |--------------------------------------------------------------------------
    */

    public function completarFormulario(
    ValeCombustible $valeCombustible
) {
    $valeCombustible->exigirMunicipal();
    abort_unless(
        !$valeCombustible->entrega_policia_id &&
        $valeCombustible->estado === 'EMITIDO',
        409,
        'Solo se pueden completar vales normales en estado EMITIDO.'
    );

    abort_if($valeCombustible->consumo_verificacion !== null, 409, 'El consumo enviado debe gestionarse desde la revisión del vale.');

    $valeCombustible->load([
        'periodo',
        'loteVale',
        'estacionServicio',
        'tipoCombustible',
        'serieCorrelativa',
        'vehiculo.unidad',
        'vehiculo.aperturaProgramatica.fuenteFinanciamiento',
        'vehiculo.aperturaProgramatica.organismoFinanciador',
    ]);

    $tiposCombustible = TipoCombustible::where(function ($query) use ($valeCombustible) {
        $query->where('estado', true);

        if ($valeCombustible->tipo_combustible_id !== null) {
            $query->orWhere('id', $valeCombustible->tipo_combustible_id);
        }
    })
        ->orderBy('nombre')
        ->get();

    $estacionesServicio = EstacionServicio::where(function ($query) use ($valeCombustible) {
        $query->where('estado', true);

        if ($valeCombustible->estacion_servicio_id !== null) {
            $query->orWhere('id', $valeCombustible->estacion_servicio_id);
        }
    })
        ->orderBy('nombre')
        ->get();


    $preciosPorTipo = PrecioCombustible::whereIn('tipo_combustible_id', $tiposCombustible->modelKeys())
        ->get(['tipo_combustible_id', 'precio_unitario', 'fecha_inicio', 'fecha_fin'])
        ->groupBy('tipo_combustible_id')
        ->map(fn ($precios) => $precios->map(fn ($precio) => [
            'inicio' => $precio->fecha_inicio->toDateString(),
            'fin' => $precio->fecha_fin?->toDateString(),
            'precio' => $precio->precio_unitario,
        ]));

    return view(
        'vales_combustible.completar',
        compact(
            'valeCombustible',
            'tiposCombustible',
            'estacionesServicio',
            'preciosPorTipo'
        ) + $this->navegacionVale($valeCombustible, request())
    );

        
    }

    /*
    |--------------------------------------------------------------------------
    | COMPLETAR VALE GAMS
    |--------------------------------------------------------------------------
    */

    public function completar(
    Request $request,
    ValeCombustible $valeCombustible
) {
    $valeCombustible->exigirMunicipal();
    NumeracionVale::exigirGestionActual((int) $valeCombustible->anio);

    $this->normalizarDecimales($request);

    $tipoCombustibleRules = $valeCombustible->tipo_combustible_id === null
        ? ['required', 'integer', 'exists:tipos_combustible,id']
        : ['sometimes', 'nullable', 'integer', 'in:' . $valeCombustible->tipo_combustible_id];

    $datos = $request->validate([

        'tipo_combustible_id' => $tipoCombustibleRules,
        'estacion_servicio_id' => ['nullable', 'integer', 'exists:estaciones_servicio,id'],
        'lugar_entrega' => ['nullable', 'string', 'max:150'],

        'numero_factura' => [
            'required',
            'string',
            'max:50',
        ],

        'cantidad_litros' => [
            'required',
            'numeric',
            'gt:0',
            'regex:/^\d{1,8}(?:\.\d{1,13})?$/',
        ],

        'fecha_carga' => 'required|date_format:Y-m-d|before_or_equal:today',
    ]);

    DB::transaction(function () use (
        $valeCombustible,
        $datos
    ) {

        $vale = ValeCombustible::buscarParaActualizar($valeCombustible->id);

        $vale->exigirMunicipal();
        abort_unless(
            !$vale->entrega_policia_id &&
            $vale->estado === 'EMITIDO',
            409,
            'Solo se pueden completar vales normales en estado EMITIDO.'
        );

        abort_if($vale->consumo_verificacion !== null, 409, 'El consumo enviado debe verificarse u observarse desde el detalle del vale.');

        $tipoCombustibleId = $vale->tipo_combustible_id
            ?? $datos['tipo_combustible_id']
            ?? null;
        if ($tipoCombustibleId === null) {
            throw ValidationException::withMessages([
                'tipo_combustible_id' => 'Seleccione el tipo de combustible.',
            ]);
        }

        $tipo = TipoCombustible::findOrFail($tipoCombustibleId);
        if (!$tipo->estado && (int) $tipoCombustibleId !== (int) $vale->tipo_combustible_id) {
            throw ValidationException::withMessages([
                'tipo_combustible_id' => 'Seleccione un combustible activo.',
            ]);
        }

        if ($vale->serie_correlativa_id) {
            $codigoCombustible = NumeracionVale::codigoSerie(null, 'GAMS', $tipo->nombre);
            $serie = $vale->serieCorrelativa()->first();
            if ($codigoCombustible === null || !$serie || $serie->codigo_serie !== $codigoCombustible) {
                throw ValidationException::withMessages([
                    'tipo_combustible_id' => 'El combustible no corresponde a la serie correlativa de este vale.',
                ]);
            }
        }

        $ubicacion = $this->validarUbicacionGams($tipo, $datos, $vale);

        if ($vale->fecha && $datos['fecha_carga'] < $vale->fecha->toDateString()) {
            throw ValidationException::withMessages(['fecha_carga' => 'La carga no puede ser anterior a la emisión.']);
        }
        $datos['precio_unitario'] = app(RevisionConsumoVale::class)
            ->precioAplicado($vale, (int) $tipoCombustibleId, $datos['fecha_carga']);
        $datos['total'] = $this->calcularTotal($datos);

        $vale->update([
            'fecha_carga' => $datos['fecha_carga'],

            'tipo_combustible_id' =>
                $tipoCombustibleId,

            'estacion_servicio_id' =>
                $ubicacion['estacion_servicio_id'],

            'lugar_entrega' => $ubicacion['lugar_entrega'],

            'numero_factura' =>
                $datos['numero_factura'],

            'cantidad_litros' =>
                $datos['cantidad_litros'],

            'precio_unitario' =>
                $datos['precio_unitario'],

            'total' =>
                $datos['total'],

            'estado' =>
                'COMPLETADO',
        ]);

    }, 3);

    return redirect()
        ->route(
            'vales-combustible.show',
            ['valeCombustible' => $valeCombustible, ...CargaConductorController::contextoConsulta($request)]
        )
        ->with(
            'success',
            'Vale completado correctamente.'
        );
}
    /*
    |--------------------------------------------------------------------------
    | ANULAR VALE GAMS
    |--------------------------------------------------------------------------
    */

    public function anular(
        Request $request,
        ValeCombustible $valeCombustible
    ) {
        abort_unless($request->user()?->can('vales-gams-operar'), 403);
        $valeCombustible->exigirMunicipal();

        $datos = $request->validate([
            'motivo_anulacion' =>
                ['required', 'string', 'max:1000', 'regex:/\S/u'],
            'confirmar_sin_carga' => ['sometimes', 'accepted'],
        ]);

        DB::transaction(
            function () use (
                $valeCombustible,
                $datos,
                $request
            ) {

                $vale = ValeCombustible::buscarParaActualizar($valeCombustible->id);

                $vale->exigirMunicipal();
                abort_if($vale->consumo_verificacion === 'VERIFICADO', 409, 'Un consumo verificado requiere revisión excepcional para anular el vale.');
                NumeracionVale::exigirGestionActual((int) $vale->anio);
                abort_unless($vale->admiteAnulacionOrdinariaGams(), 409, 'El vale no admite anulación ordinaria en su estado actual.');
                if ($vale->tieneReporteCarga() && !isset($datos['confirmar_sin_carga'])) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'confirmar_sin_carga' => 'Confirma que el combustible no fue cargado realmente.',
                    ]);
                }

                $vale->update([
                    'estado' =>
                        'ANULADO',

                    'motivo_anulacion' =>
                        $datos['motivo_anulacion'],

                    'fecha_anulacion' =>
                        now(),
                ]);
                app(\App\Services\AvisosSistema::class)->leerCargaAtendida($request->user(), $vale);
            },
            3
        );

        $desdeCargas = $request->query('origen') === 'cargas';
        $destino = $request->query('origen') === 'solicitudes'
            ? redirect()->route('solicitudes-vales.vale', [
                'valeCombustible' => $valeCombustible,
                ...SolicitudValeController::filtrosNavegacion($request),
            ])
            : redirect()->route(
                $desdeCargas ? 'cargas-conductores.show' : 'vales-combustible.show',
                [($desdeCargas ? 'vale' : 'valeCombustible') => $valeCombustible, ...CargaConductorController::contextoConsulta($request)]
            );

        return $destino->with('success', 'Vale anulado. El número queda conservado y no podrá reutilizarse.');
    }

    /*
    |--------------------------------------------------------------------------
    | ELIMINAR
    |--------------------------------------------------------------------------
    */

   public function destroy(ValeCombustible $valeCombustible)
{
    abort(403, 'Los vales emitidos no pueden eliminarse. Utilice la opción Anular para conservar el historial y la numeración.');
}}
