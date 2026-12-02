<?php

namespace App\Http\Controllers;

use App\Models\LoteVale;
use App\Models\Usuario;
use App\Models\ValeCombustible;
use App\Models\Vehiculo;
use App\Support\ConsumoReporte;
use App\Support\FiltrosReporte;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        if (\App\Support\ActoresSistema::permite($request->user(), ['ADMINISTRADOR'])) {
            return redirect()->route('usuarios.index');
        }

        /*
        |--------------------------------------------------------------------------
        | DATOS GENERALES
        |--------------------------------------------------------------------------
        */

        $vehiculosActivos = Vehiculo::where('estado', true)->count();
        FiltrosReporte::periodo($request);
        $filtros = $request->validate(['ambito' => 'nullable|in:todos,gams,policia']);
        $ambito = $filtros['ambito'] ?? 'todos';
        $emisiones = FiltrosReporte::consumo(ValeCombustible::query(), $request, 'fecha')
            ->when($ambito === 'gams', fn ($q) => $q->whereNull('entrega_policia_id'))
            ->when($ambito === 'policia', fn ($q) => $q->whereNotNull('entrega_policia_id'));
        $totalVales = (clone $emisiones)->count();

        $lotesActivos = LoteVale::where('estado', true)->count();

        $usuariosActivos = Usuario::where('estado', true)->count();


        /*
        |--------------------------------------------------------------------------
        | CONSUMO REAL
        |--------------------------------------------------------------------------
        |
        | GAMS:
        | Solo COMPLETADO.
        |
        | POLICÍA:
        | Solo UTILIZADO.
        |
        | No se incluyen pendientes ni anulados.
        |
        */

        $fechaConsumo = DB::raw(ConsumoReporte::fechaSql());
        $consumoReal = FiltrosReporte::consumo(ConsumoReporte::confirmados($ambito), $request);


        /*
        |--------------------------------------------------------------------------
        | TOTALES HISTÓRICOS
        |--------------------------------------------------------------------------
        */

        $totalLitros = (clone $consumoReal)
            ->sum('cantidad_litros');

        $totalConsumido = (clone $consumoReal)
            ->sum('total');


        /*
        |--------------------------------------------------------------------------
        | ESTADOS DE VALES
        |--------------------------------------------------------------------------
        */

        $sinFechas = clone $request;
        $sinFechas->merge(['fecha_inicio' => null, 'fecha_fin' => null]);

        $pendientes = $ambito === 'policia' ? 0 : FiltrosReporte::consumo(
            ValeCombustible::municipales()
                ->whereIn('estado', ['EMITIDO', 'COMPLETADO'])
                ->whereNotIn('id', ConsumoReporte::confirmados('gams')->select('id')),
            $sinFechas,
            'fecha'
        )->count();

        $completados = (clone $consumoReal)->whereNull('entrega_policia_id')
            ->count();

        $entregadosPolicia = ValeCombustible::whereHas('entregaPolicia')
            ->distinct()->count('vales_proyectados.id');

        $anulados = (clone $emisiones)->where('estado', 'ANULADO')
            ->count();


        /*
        |--------------------------------------------------------------------------
        | FECHAS
        |--------------------------------------------------------------------------
        */

        $fechaFiltro = $request->input('fecha_fin') ?? $request->input('fecha_inicio');
        $hoy = $fechaFiltro === null ? now() : \Carbon\Carbon::parse($fechaFiltro);

        $anioActual = $hoy->year;

        $mesActual = $hoy->month;

        $inicioMesActual = $hoy->copy()
            ->startOfMonth();

        $finMesActual = $hoy->copy()
            ->endOfMonth();


        $inicioMesAnterior = $hoy->copy()
            ->subMonthNoOverflow()
            ->startOfMonth();

        $finMesAnterior = $hoy->copy()
            ->subMonthNoOverflow()
            ->endOfMonth();


        /*
        |--------------------------------------------------------------------------
        | CONSUMO DEL MES ACTUAL
        |--------------------------------------------------------------------------
        */

        $litrosMesActual = (clone $consumoReal)
            ->whereBetween($fechaConsumo, [
                $inicioMesActual->toDateString(),
                $finMesActual->toDateString(),
            ])
            ->sum('cantidad_litros');


        $totalMesActual = (clone $consumoReal)
            ->whereBetween($fechaConsumo, [
                $inicioMesActual->toDateString(),
                $finMesActual->toDateString(),
            ])
            ->sum('total');


        $consumosMesActual = (clone $consumoReal)
            ->whereBetween($fechaConsumo, [
                $inicioMesActual->toDateString(),
                $finMesActual->toDateString(),
            ]);
        $valesMesActual = (clone $consumosMesActual)->count();
        $valesGamsMesActual = (clone $consumosMesActual)->municipales()->count();


        /*
        |--------------------------------------------------------------------------
        | CONSUMO DEL MES ANTERIOR
        |--------------------------------------------------------------------------
        */

        $consumoMesAnterior = FiltrosReporte::consumo(ConsumoReporte::confirmados($ambito), $sinFechas)
            ->whereBetween($fechaConsumo, [
                $inicioMesAnterior->toDateString(),
                $finMesAnterior->toDateString(),
            ]);
        $litrosMesAnterior = (clone $consumoMesAnterior)->sum('cantidad_litros');
        $totalMesAnterior = (clone $consumoMesAnterior)->sum('total');


        /*
        |--------------------------------------------------------------------------
        | COMPARACIÓN CON EL MES ANTERIOR
        |--------------------------------------------------------------------------
        */

        if ((float) $litrosMesAnterior > 0) {

            $variacionConsumo = (
                (
                    (float) $litrosMesActual
                    - (float) $litrosMesAnterior
                )
                / (float) $litrosMesAnterior
            ) * 100;

        } elseif ((float) $litrosMesActual > 0) {

            $variacionConsumo = 100;

        } else {

            $variacionConsumo = 0;

        }


        /*
        |--------------------------------------------------------------------------
        | NOMBRES DE MESES
        |--------------------------------------------------------------------------
        */

        $nombresMeses = [
            1  => 'Enero',
            2  => 'Febrero',
            3  => 'Marzo',
            4  => 'Abril',
            5  => 'Mayo',
            6  => 'Junio',
            7  => 'Julio',
            8  => 'Agosto',
            9  => 'Septiembre',
            10 => 'Octubre',
            11 => 'Noviembre',
            12 => 'Diciembre',
        ];

        $nombreMesActual = $nombresMeses[$mesActual];

        $nombreMesAnterior =
            $nombresMeses[$inicioMesAnterior->month];


        /*
        |--------------------------------------------------------------------------
        | CONSUMO DIARIO DEL MES
        |--------------------------------------------------------------------------
        |
        | Estos datos servirán para:
        |
        | - calendario
        | - gráfico del mes
        | - detectar días de mayor consumo
        |
        */

        $registrosMes = (clone $consumoReal)
            ->with('serieCorrelativa')
            ->whereBetween($fechaConsumo, [
                $inicioMesActual->toDateString(),
                $finMesActual->toDateString(),
            ])
            ->get([
                DB::raw(ConsumoReporte::fechaSql().' AS fecha'),
                'cantidad_litros',
                'total',
                'serie_correlativa_id',
            ]);

        // El mismo conjunto mensual alimenta el calendario y la distribución; cada vale se cuenta una vez.
        $distribucionCombustible = [
            'GAMS-GAS' => ['nombre' => 'GAMS Gasolina', 'litros' => 0.0, 'color' => '#087f5b'],
            'GAMS-DIE' => ['nombre' => 'GAMS Diésel', 'litros' => 0.0, 'color' => '#69b578'],
            'POL-GAS' => ['nombre' => 'Policía Gasolina', 'litros' => 0.0, 'color' => '#d5a441'],
        ];
        foreach ($registrosMes as $registro) {
            $codigo = $registro->serieCorrelativa?->codigo_serie;
            if (isset($distribucionCombustible[$codigo])) {
                $distribucionCombustible[$codigo]['litros'] += (float) $registro->cantidad_litros;
            }
        }


        $diasDelMes = $hoy->copy()
            ->daysInMonth;


        $consumoDiario = [];

        for ($dia = 1; $dia <= $diasDelMes; $dia++) {

            $consumoDiario[$dia] = [
                'litros' => 0,
                'total' => 0,
                'vales' => 0,
            ];

        }


        foreach ($registrosMes as $registro) {

            if (!$registro->fecha) {
                continue;
            }

            $dia = $registro->fecha->day;

            $consumoDiario[$dia]['litros'] +=
                (float) ($registro->cantidad_litros ?? 0);

            $consumoDiario[$dia]['total'] +=
                (float) ($registro->total ?? 0);

            $consumoDiario[$dia]['vales']++;

        }


        /*
        |--------------------------------------------------------------------------
        | DÍA DE MAYOR CONSUMO
        |--------------------------------------------------------------------------
        */

        $diaMayorConsumo = null;

        $mayorConsumo = 0;


        foreach ($consumoDiario as $dia => $datos) {

            if ($datos['litros'] > $mayorConsumo) {

                $mayorConsumo = $datos['litros'];

                $diaMayorConsumo = $dia;

            }

        }


        /*
        |--------------------------------------------------------------------------
        | CONSUMO ANUAL
        |--------------------------------------------------------------------------
        */

        $consumosAnio = (clone $consumoReal)
            ->whereYear($fechaConsumo, $anioActual)
            ->get([
                DB::raw(ConsumoReporte::fechaSql().' AS fecha'),
                'cantidad_litros',
            ]);


        $meses = [
            'Ene',
            'Feb',
            'Mar',
            'Abr',
            'May',
            'Jun',
            'Jul',
            'Ago',
            'Sep',
            'Oct',
            'Nov',
            'Dic',
        ];


        $consumoMensual = array_fill(
            0,
            12,
            0.0
        );


        foreach ($consumosAnio as $registro) {

            if ($registro->fecha) {

                $consumoMensual[
                    $registro->fecha->month - 1
                ] += (float) (
                    $registro->cantidad_litros ?? 0
                );

            }

        }


        /*
        |--------------------------------------------------------------------------
        | LOTE ACTUAL
        |--------------------------------------------------------------------------
        */

        $loteActual = LoteVale::with('periodo')
            ->where('estado', true)
            ->whereHas('periodo', function ($q) {

                $q->where('estado', true);

            })
            ->orderByDesc('periodo_id')
            ->orderBy('numero_inicial')
            ->get()
            ->first(function ($lote) {

                return $lote->siguiente_numero !== null;

            });


        /*
        |--------------------------------------------------------------------------
        | VISTA
        |--------------------------------------------------------------------------
        */

        return view('dashboard.index', compact(

            'vehiculosActivos',
            'totalVales',
            'totalLitros',
            'totalConsumido',
            'lotesActivos',
            'usuariosActivos',

            'pendientes',
            'entregadosPolicia',
            'distribucionCombustible',
            'completados',
            'anulados',

            'anioActual',
            'mesActual',

            'meses',
            'consumoMensual',

            'loteActual',

            'nombreMesActual',
            'nombreMesAnterior',

            'litrosMesActual',
            'litrosMesAnterior',

            'totalMesActual',
            'totalMesAnterior',

            'valesMesActual',
            'valesGamsMesActual',

            'variacionConsumo',

            'consumoDiario',

            'diaMayorConsumo',
            'mayorConsumo'

        ));
    }
}
