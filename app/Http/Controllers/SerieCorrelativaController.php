<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\NumeracionVale;
use App\Models\SerieCorrelativa;
use App\Models\ValeCombustible;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SerieCorrelativaController extends Controller
{
    private const SERIES = ['POL-GAS', 'GAMS-GAS', 'GAMS-DIE'];

    public function index(Request $request)
    {
        $datos = $request->validate(['anio' => ['nullable', 'integer', 'between:2020,2100']]);
        $anio = (int) ($datos['anio'] ?? now()->year);
        $series = SerieCorrelativa::query()->with(['creador', 'tipoSerie'])->withCount('vales')->where('anio', $anio)
            ->orderByRaw("CASE codigo_serie WHEN 'POL-GAS' THEN 1 WHEN 'GAMS-GAS' THEN 2 ELSE 3 END")->get();
        foreach ($series as $serie) {
            if (!in_array($serie->codigo_serie, self::SERIES, true)) {
                $serie->ultimo_formateado = (string) $serie->ultimo_numero;
                $serie->proximo_formateado = (string) ((int) $serie->ultimo_numero + 1);
                continue;
            }
            $limite = NumeracionVale::limite($serie->codigo_serie, (int) $serie->anio);
            $serie->ultimo_formateado = NumeracionVale::formatearNumero($serie->codigo_serie, (int) $serie->anio, (int) $serie->ultimo_numero);
            $serie->proximo_formateado = (int) $serie->ultimo_numero < $limite
                ? NumeracionVale::formatearNumero($serie->codigo_serie, (int) $serie->anio, (int) $serie->ultimo_numero + 1) : null;
            $serie->estado = $serie->estado ?: 'ACTIVA';
        }
        $puedeModificarSeries = auth()->user()->can('series-configurar');
        $seriesAnioActual = SerieCorrelativa::query()->where('anio', (int) now()->year)->whereIn('codigo_serie', self::SERIES)->count();
        $anioInicioSugerido = (int) now()->year;
        $configuracionActual = SerieCorrelativa::where('anio', now()->year)->get()->keyBy('codigo_serie');
        $gestionBloqueada = $configuracionActual->contains(fn ($s) => $s->bloqueada_en !== null)
            || ValeCombustible::deGestion((int) now()->year)->exists()
            || DB::table('lotes_vales')->join('periodos', 'periodos.id', '=', 'lotes_vales.periodo_id')->where('periodos.anio', now()->year)->exists();
        $configuracionesPorAnio = SerieCorrelativa::all()->groupBy('anio')->map(fn ($grupo) => [
            'bloqueada' => $grupo->contains(fn ($s) => $s->bloqueada_en !== null || $s->estado === 'INACTIVA' || (int) $s->ultimo_numero >= (int) $s->numero_inicial),
            'series' => $grupo->keyBy('codigo_serie')->map(fn ($s) => ['inicio' => $s->numero_inicial, 'relleno' => $s->relleno]),
        ]);
        return view('series_correlativas.index', compact('anio', 'series', 'puedeModificarSeries', 'seriesAnioActual', 'anioInicioSugerido', 'configuracionActual', 'gestionBloqueada', 'configuracionesPorAnio'));
    }

    public function update(Request $request, string $codigo)
    {
        abort(410, 'La modificación manual anterior fue reemplazada por configuración y activación de series.');
    }

    public function configurar(Request $request, string $codigo)
    {
        $this->autorizar($codigo);
        throw ValidationException::withMessages(['anio' => 'El inicio y relleno se configuran únicamente desde Iniciar nueva gestión.']);
    }
    public function activar(Request $request, string $codigo)
    {
        $this->autorizar($codigo);
        throw ValidationException::withMessages(['anio' => 'La gestión se configura y activa únicamente desde Iniciar nueva gestión.']);
    }
    private function autorizar(string $codigo): void
    {
        abort_unless(in_array($codigo, self::SERIES, true), 404);
        abort_unless(auth()->user()?->can('series-configurar'), 403);
    }

    private function reglasConfirmacion(): array
    {
        return [
            'anio' => ['required', 'integer', 'between:2026,' . (int) now()->year],
            'motivo' => ['required', 'string', 'min:10', 'max:1000'],
            'confirmacion' => ['required', 'string', 'max:64'],
        ];
    }

    private function confirmar(string $actual, string $esperado): void
    {
        if (!hash_equals($esperado, trim($actual))) {
            throw ValidationException::withMessages(['confirmacion' => "Escriba exactamente: {$esperado}"]);
        }
    }

    private function auditar(SerieCorrelativa $serie, string $accion, ?array $anteriores, array $nuevos, string $motivo, string $descripcion): void
    {
        Auditoria::create([
            'usuario_id' => auth()->id(), 'accion' => $accion, 'tabla' => 'series_correlativas', 'registro_id' => $serie->id,
            'datos_anteriores' => $anteriores,
            'datos_nuevos' => $nuevos + ['rol' => \App\Support\ActoresSistema::nombre(auth()->user()), 'anio' => (int) $serie->anio,
                'codigo_serie' => $serie->codigo_serie, 'motivo' => $motivo, 'fecha' => now()->toISOString()],
            'ip' => request()->ip(), 'descripcion' => $descripcion . ' Motivo: ' . $motivo,
        ]);
    }

    public function iniciarAnio(Request $request)
    {
        abort_unless(auth()->user()?->can('series-configurar'), 403);
        $reglas = $this->reglasConfirmacion();
        $reglas['anio'] = ['required', 'integer', 'between:2020,2100', 'in:' . now()->year];
        foreach (['gams_gas', 'gams_die', 'pol_gas'] as $campo) {
            $reglas['primer_' . $campo] = ['required', 'string', 'regex:/\A[0-9]{1,15}\z/'];
            $reglas['relleno_' . $campo] = ['required', 'integer', 'between:1,15'];
        }
        $datos = $request->validate($reglas);
        $anio = (int) $datos['anio'];
        $this->confirmar($datos['confirmacion'], "INICIAR {$anio}");
        if (DB::connection()->getDriverName() === 'pgsql') {
            $anioPostgres = (int) DB::selectOne("SELECT EXTRACT(YEAR FROM CURRENT_TIMESTAMP AT TIME ZONE 'America/La_Paz')::integer AS anio")->anio;
            if ($anio !== $anioPostgres) {
                throw ValidationException::withMessages([
                    'anio' => 'Los relojes de la aplicación y PostgreSQL no coinciden en la gestión actual. Solicite al responsable revisar la fecha y la zona horaria antes de iniciar una gestión. No se modificaron las series.',
                ]);
            }
        }
        $configuraciones = [];
        foreach (['GAMS-GAS' => 'gams_gas', 'GAMS-DIE' => 'gams_die', 'POL-GAS' => 'pol_gas'] as $codigo => $campo) {
            $inicio = (int) $datos['primer_' . $campo];
            $relleno = (int) $datos['relleno_' . $campo];
            if ($inicio < 1) {
                throw ValidationException::withMessages(['primer_' . $campo => "El inicio de {$codigo} debe ser un número entero positivo."]);
            }
            $configuraciones[$codigo] = ['numero_inicial' => $inicio, 'relleno' => $relleno];
        }
        try {
            DB::transaction(function () use ($anio, $configuraciones, $datos): void {
                NumeracionVale::bloquearGestion($anio);
                $existentes = SerieCorrelativa::where('anio', $anio)->whereIn('codigo_serie', self::SERIES)->get()->keyBy('codigo_serie');
                $movimientos = ValeCombustible::deGestion($anio)->exists()
                    || DB::table('lotes_vales')->join('periodos', 'periodos.id', '=', 'lotes_vales.periodo_id')->where('periodos.anio', $anio)->exists();
                if ($movimientos || $existentes->contains(fn ($s) => $s->estado === 'INACTIVA' || $s->bloqueada_en !== null || (int) $s->ultimo_numero >= (int) ($s->numero_inicial ?? ((int) $s->ultimo_numero + 1)))) {
                    throw ValidationException::withMessages(['anio' => 'La gestión ya tiene movimientos. El número inicial y el relleno están bloqueados por todo el año.']);
                }
                if ($existentes->isNotEmpty() && $existentes->count() !== 3) {
                    throw ValidationException::withMessages(['anio' => 'La gestión contiene series incompletas. Revise su integridad antes de configurarla.']);
                }
                if ($existentes->isEmpty()) {
                    $ultimaGestion = (int) SerieCorrelativa::where('anio', '<', $anio)->max('anio');
                    if ($ultimaGestion && $anio !== $ultimaGestion + 1) {
                        throw ValidationException::withMessages(['anio' => 'Solo se puede iniciar la gestión siguiente a la última asignada.']);
                    }
                }
                foreach ($configuraciones as $codigo => $configuracion) {
                    $anterior = $existentes->get($codigo);
                    if ($anterior && $configuracion['numero_inicial'] < (int) $anterior->numero_inicial) {
                        throw ValidationException::withMessages(['anio' => "El inicio de {$codigo} ya fue asignado y no puede retroceder."]);
                    }
                }
                foreach ($configuraciones as $codigo => $configuracion) {
                    $serie = $existentes->get($codigo) ?? new SerieCorrelativa();
                    $anteriores = $serie->exists ? $serie->getAttributes() : null;
                    if (!$serie->exists) {
                        $serie->creado_por = auth()->id();
                        $serie->motivo_gestion = $datos['motivo'];
                    }
                    $serie->fill($configuracion + [
                        'codigo_serie' => $codigo, 'anio' => $anio,
                        'ultimo_numero' => $configuracion['numero_inicial'] - 1,
                        'estado' => 'ACTIVA',
                    ])->save();
                    $this->auditar($serie, 'CONFIGURAR GESTION', $anteriores, $configuracion + ['ultimo_numero' => $serie->ultimo_numero], $datos['motivo'], "Configuración anual de {$codigo} para {$anio}.");
                }
                // Las gestiones anteriores conservan sus números y quedan cerradas.
                foreach (SerieCorrelativa::where('anio', '<', $anio)->where('estado', 'ACTIVA')->orderBy('id')->lockForUpdate()->get() as $anterior) {
                    $datosAnteriores = $anterior->getAttributes();
                    $anterior->update(['estado' => 'INACTIVA']);
                    $anterior->refresh();
                    $this->auditar($anterior, 'CERRAR GESTION', $datosAnteriores,
                        ['estado' => 'INACTIVA', 'fecha_cierre' => $anterior->fecha_cierre?->toISOString()],
                        $datos['motivo'], "Cierre automático al iniciar la gestión {$anio}.");
                }
            }, 3);
        } catch (QueryException $e) {
            $unica = (string) $e->getCode() === '23505'
                || ((string) $e->getCode() === '23000' && str_contains($e->getMessage(), 'UNIQUE constraint failed'));
            if (!$unica) {
                throw $e;
            }
            throw ValidationException::withMessages(['anio' => 'Otra solicitud modificó la gestión. Actualice el panel y vuelva a intentar.']);
        }
        return redirect()->route('series-correlativas.index', ['anio' => $anio])->with('success', 'Gestión configurada. El inicio y relleno se bloquearán con el primer movimiento.');
    }
}
