<?php

namespace App\Support;

use App\Models\ValeCombustible;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

/** Proyecciones de lectura: nunca modifica ni guarda los vales. */
class ConsumoReporte
{
    public const COLUMNAS_INSTITUCIONALES = ['Institución', 'Período', 'Combustible', 'Vales', 'Litros', 'Total (Bs)'];

    public static function fechaSql(): string
    {
        return 'COALESCE(vales_proyectados.fecha_carga, vales_proyectados.fecha)';
    }

    public static function consulta(Request $request, bool $incluirApertura = false, bool $usarFechaReal = false, bool $usarUnidadDelVehiculo = false)
    {
        FiltrosReporte::periodo($request);
        $filtros = $request->validate([
            'ambito' => 'nullable|in:todos,gams,policia',
            'verificacion' => 'nullable|in:PENDIENTE,VERIFICADO,OBSERVADO',
        ]);
        $ambito = $filtros['ambito'] ?? 'todos';
        $revision = $filtros['verificacion'] ?? null;
        if ($revision !== null && $ambito !== 'gams') {
            throw ValidationException::withMessages(['verificacion' => 'El filtro de verificación de cargas corresponde exclusivamente a GAMS.']);
        }

        $consulta = $revision === null || $revision === 'VERIFICADO'
            ? self::confirmados($ambito)
            : self::paraRevision($revision);
        $fecha = $usarFechaReal ? 'vales_proyectados.fecha_carga' : self::fechaSql();
        if ($usarFechaReal) {
            $consulta->whereNotNull($fecha);
        }
        $consulta->select('vales_proyectados.*')
            ->selectRaw($fecha.' AS fecha_consumo_reporte')
            ->with('solicitudGams')
            ->withCasts(['fecha_consumo_reporte' => 'date']);

        if ($incluirApertura) {
            AperturaHistoricaReporte::seleccionar($consulta);
        }

        return FiltrosReporte::consumo($consulta, $request, $fecha, $usarUnidadDelVehiculo);
    }

    public static function confirmados(string $ambito = 'todos')
    {
        // El cierre policial histórico se registra como UTILIZADO, sin revisión GAMS.
        return ValeCombustible::conConsumo($ambito)->where('cantidad_litros', '>', 0)
            ->where(function ($consulta) {
                $consulta->where(fn ($gams) => $gams->municipales()->cargaVerificada())
                    ->orWhere(fn ($policia) => $policia->whereNotNull('entrega_policia_id')
                        ->where(fn ($revision) => $revision->whereNull('consumo_verificacion')->orWhere('consumo_verificacion', 'VERIFICADO')));
            });
    }

    public static function sinCarga()
    {
        return ValeCombustible::municipales()->where('estado', 'EMITIDO')
            ->whereNull('consumo_reportado_por')->whereNull('consumo_enviado_en')
            ->whereNull('consumo_verificacion')->whereNull('fecha_carga')
            ->whereRaw("COALESCE(cantidad_litros, 0) <= 0 AND TRIM(COALESCE(numero_factura, '')) = ''");
    }

    private static function paraRevision(string $revision)
    {
        $consulta = ValeCombustible::municipales()->conReporteCarga()->whereIn('estado', ['EMITIDO', 'COMPLETADO']);

        if ($revision === 'OBSERVADO') {
            return $consulta->where('consumo_verificacion', 'OBSERVADO');
        }

        return $consulta->where(function ($pendiente) {
            $pendiente->whereNull('consumo_verificacion')->orWhere('consumo_verificacion', 'PENDIENTE')
                ->orWhere(fn ($registro) => $registro->where('consumo_verificacion', 'VERIFICADO')
                    ->where(fn ($revision) => $revision->whereNull('consumo_revisado_por')->orWhereNull('consumo_revisado_en')));
        });
    }

    public static function sumar($filas, string $campo): string
    {
        return (string) $filas->reduce(fn ($s, $f) => $s->plus((string) (data_get($f, $campo) ?? '0')), BigDecimal::zero());
    }

    public static function resumenInstitucional($vales)
    {
        return $vales->groupBy(fn ($vale) => json_encode([
            self::institucion($vale), $vale->fecha_consumo_reporte?->format('Y-m'), $vale->tipo_combustible_id,
        ]))->map(function ($grupo) {
            $vale = $grupo->first();
            return [
                self::institucion($vale), $vale->fecha_consumo_reporte?->format('Y-m'),
                $vale->tipoCombustible?->nombre, $grupo->count(),
                self::sumar($grupo, 'cantidad_litros'), self::sumar($grupo, 'total'),
            ];
        })->values();
    }

    public static function resumenUnidades($vales)
    {
        return $vales->groupBy(fn ($vale) => $vale->solicitudGams?->unidad_id_snapshot
            ?? ($vale->entrega_policia_id ? '' : ($vale->vehiculo?->unidad_id ?? '')))
            ->map(function ($grupo) {
                $tipos = $grupo->groupBy(function ($vale) {
                    $nombre = mb_strtolower((string) $vale->tipoCombustible?->nombre);
                    return match (true) {
                        str_contains($nombre, 'gasolina') => 'gasolina',
                        str_contains($nombre, 'diésel'), str_contains($nombre, 'diesel') => 'diesel',
                        default => 'otros',
                    };
                });

                return (object) [
                    'unidad' => self::nombreUnidad($grupo->first()) ?? 'SIN UNIDAD REGISTRADA',
                    'vehiculos' => $grupo->pluck('vehiculo_id')->filter()->unique()->count(),
                    'vales' => $grupo->count(),
                    'gasolina' => self::sumar($tipos->get('gasolina', collect()), 'cantidad_litros'),
                    'diesel' => self::sumar($tipos->get('diesel', collect()), 'cantidad_litros'),
                    'otros' => self::sumar($tipos->get('otros', collect()), 'cantidad_litros'),
                    'litros' => self::sumar($grupo, 'cantidad_litros'),
                    'total' => self::sumar($grupo, 'total'),
                ];
            })->sortBy('unidad')->values();
    }

    /** Solo las columnas de magnitudes se escriben como números. */
    public static function filaExcel($hoja, int $fila, array $valores, array $columnasNumericas = []): void
    {
        foreach (array_values($valores) as $indice => $valor) {
            $columna = $indice + 1;
            $numerico = in_array($columna, $columnasNumericas, true) && is_numeric($valor);
            $hoja->setCellValueExplicit([$columna, $fila], $numerico ? $valor : (string) ($valor ?? 'No registrado'),
                $numerico ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
        }
    }

    public static function institucion($vale): string
    {
        return $vale->entrega_policia_id ? 'POLICÍA' : 'GAMS';
    }

    public static function nombreUnidad($vale): ?string
    {
        return $vale->solicitudGams?->unidad_nombre_snapshot
            ?: ($vale->entrega_policia_id ? null : $vale->vehiculo?->unidad?->nombre);
    }

    public static function aperturas($vales)
    {
        return $vales->groupBy(fn ($v) => json_encode([
            $v->apertura_programatica_id, $v->apertura_codigo_reporte, $v->fuente_id_reporte, $v->fuente_codigo_reporte,
            $v->organismo_id_reporte, $v->organismo_codigo_reporte, self::nombreUnidad($v),
            self::institucion($v), $v->tipo_combustible_id, (string)$v->precio_unitario,
            $v->fecha_consumo_reporte?->format('Y-m'),
        ]))->map(function ($grupo) {
            $v = $grupo->first();
            return (object) ['apertura'=>$v->apertura_codigo_reporte ?? 'No registrado',
                'fuente'=>$v->fuente_codigo_reporte ?? 'No registrado',
                'organismo'=>$v->organismo_codigo_reporte ?? 'No registrado',
                'unidad'=>self::nombreUnidad($v) ?? 'No registrado',
                'institucion'=>self::institucion($v), 'periodo'=>$v->fecha_consumo_reporte?->format('Y-m') ?? 'No registrado',
                'combustible'=>$v->tipoCombustible?->nombre ?? 'No registrado',
                'litros'=>self::sumar($grupo,'cantidad_litros'), 'precio_unitario'=>$v->precio_unitario,
                'total'=>self::sumar($grupo,'total'), 'cantidad_vales'=>$grupo->count()];
        })->values();
    }
}
