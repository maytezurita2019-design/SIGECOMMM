<?php

namespace App\Support;

use App\Models\ParteDiario;
use Illuminate\Http\Request;

class ConsolidacionVehiculos
{
    /** Clave de agrupación compartida; no consulta informes ni cargas policiales. */
    public static function claveVale($vale): ?string
    {
        return $vale->vehiculo_id!==null?'vehiculo:'.$vale->vehiculo_id:null;
    }
    public static function preparar($vales, Request $request)
    {
        $meses = $vales->pluck('fecha_consumo_reporte')->filter()->map(fn ($fecha) => $fecha->format('Y-m'))->unique();
        if ($vales->isEmpty()) {
            return collect();
        }
        $partes = \App\Services\PartesMensuales::respuestas(ParteDiario::whereIn('vehiculo_id', $vales->pluck('vehiculo_id')->filter()->unique())
            ->where(function ($consulta) use ($meses) {
                foreach ($meses as $mes) {
                    $inicio = \Carbon\Carbon::parse($mes.'-01');
                    $consulta->orWhereBetween('fecha', [$inicio->toDateString(), $inicio->copy()->endOfMonth()->toDateString()]);
                }
            })->get());
        return $vales->groupBy(fn ($v) => json_encode([self::claveVale($v), $v->fecha_consumo_reporte?->format('Y-m'), ConsumoReporte::institucion($v),
            $v->tipo_combustible_id, $v->apertura_programatica_id, $v->apertura_codigo_reporte, $v->fuente_id_reporte,
            $v->fuente_codigo_reporte, $v->organismo_id_reporte, $v->organismo_codigo_reporte, $v->solicitudGams?->unidad_id_snapshot,
            (string) $v->precio_unitario]))->map(function ($grupo) use ($partes, $request) {
            $v = $grupo->first();
            $mes = $v->fecha_consumo_reporte?->format('Y-m');
            $dias = $partes->filter(fn ($p) => $p->vehiculo_id == $v->vehiculo_id && $p->fecha?->format('Y-m') === $mes
                && (!$request->filled('fecha_inicio') || $p->fecha->format('Y-m-d') >= $request->fecha_inicio)
                && (!$request->filled('fecha_fin') || $p->fecha->format('Y-m-d') <= $request->fecha_fin));
            $estados = $dias->toBase()->map(fn ($p) => ParteDiario::estadoPara($p));
            foreach ($grupo->pluck('fecha_consumo_reporte')->map(fn ($f) => $f?->format('Y-m-d'))->unique() as $dia) {
                if (!$dias->contains(fn ($p) => $p->fecha->format('Y-m-d') === $dia)) $estados->push('NO DETERMINADO');
            }
            $estado = $estados->contains('PENDIENTE') ? 'PENDIENTE' : ($estados->contains('NO DETERMINADO') ? 'NO DETERMINADO'
                : ($estados->contains('ENTREGADO') ? 'ENTREGADO' : 'SIN ACTIVIDAD'));
            if(ConsumoReporte::institucion($v)==='GAMS')$estado=\App\Services\PartesMensuales::estado($partes,(int)$v->vehiculo_id,$mes??'');
            return (object) ['fecha' => $v->fecha_consumo_reporte, 'periodo' => $mes, 'institucion'=>ConsumoReporte::institucion($v),
                'numero_vale_formateado' => $grupo->count() === 1 ? $v->numero_vale_completo : $grupo->count() . ' vales',
                'vehiculo_id' => $v->vehiculo_id, 'codigo' => $v->vehiculo?->codigo ?? '-', 'placa' => $v->vehiculo?->placa ?? '-',
                'unidad' => ConsumoReporte::nombreUnidad($v) ?? 'Sin unidad registrada',
                'cantidad_cargas' => $grupo->count(),
                'tipo_vehiculo' => $v->vehiculo?->tipo ?? '-', 'combustible' => $v->tipoCombustible?->nombre ?? '-',
                'apertura' => $v->apertura_codigo_reporte ?? '-', 'fuente' => $v->fuente_codigo_reporte ?? '-',
                'organismo' => $v->organismo_codigo_reporte ?? '-',
                'parte_diario' => $estado, 'litros' => ConsumoReporte::sumar($grupo,'cantidad_litros'), 'precio_unitario' => $v->precio_unitario, 'total' => ConsumoReporte::sumar($grupo,'total')];
        })->values();
    }
}
