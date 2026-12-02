<?php

namespace App\Services;

use App\Models\Vehiculo;
use Illuminate\Support\Facades\Schema;

class SeguimientoPartes
{
    /** Una fila por vehículo/fecha; la ausencia de parte nunca se interpreta como inactividad. */
    public function consulta(array $filtros): \Illuminate\Database\Eloquent\Builder
    {
        $fecha = $filtros['fecha_seguimiento'] ?? now()->toDateString();
        $tieneActividad = Schema::hasColumn('partes_diarios', 'realizo_actividad');
        $estado = "CASE WHEN pd.presentado = TRUE THEN 'ENTREGADO' "
            . ($tieneActividad ? "WHEN pd.realizo_actividad = TRUE THEN 'PENDIENTE' WHEN pd.realizo_actividad = FALSE THEN 'SIN ACTIVIDAD' " : '')
            . "ELSE 'NO DETERMINADO' END";
        return Vehiculo::query()->with('unidad')
            ->leftJoin('partes_diarios as pd', function ($join) use ($fecha) {
                $join->on('pd.vehiculo_id', '=', 'vehiculos.id')->whereDate('pd.fecha', '=', $fecha);
            })
            // También se conserva en el seguimiento un vehículo inactivo con parte en esa fecha.
            ->where(fn ($q) => $q->where('vehiculos.estado', true)->orWhereNotNull('pd.id'))
            ->when(!empty($filtros['vehiculo_id']), fn ($q) => $q->where('vehiculos.id', $filtros['vehiculo_id']))
            ->when(!empty($filtros['estado']), fn ($q) => $q->whereRaw("($estado) = ?", [$filtros['estado']]))
            ->select('vehiculos.*', 'pd.id as parte_id', 'pd.observacion as observacion_parte', 'pd.km_inicial', 'pd.km_final')
            ->selectRaw("$estado AS estado_parte")->orderBy('vehiculos.codigo');
    }
}
