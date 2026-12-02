<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Http\Request;

class FiltrosReporte
{
    public static function periodo(Request $request): void
    {
        $f = $request->validate([
            'periodicidad' => 'nullable|in:general,mensual,anual,diario,personalizado',
            'mes' => 'required_if:periodicidad,mensual|nullable|integer|between:1,12',
            'anio' => 'required_if:periodicidad,mensual,anual|nullable|integer|between:2000,2100',
        ]);
        switch ($f['periodicidad'] ?? 'personalizado') {
            case 'general': $request->merge(['fecha_inicio' => null, 'fecha_fin' => null]); break;
            case 'mensual':
                $inicio = Carbon::create((int) $f['anio'], (int) $f['mes'], 1)->startOfDay();
                $request->merge(['fecha_inicio' => $inicio->toDateString(), 'fecha_fin' => $inicio->copy()->endOfMonth()->toDateString()]);
                break;
            case 'anual': $request->merge(['fecha_inicio' => $f['anio'] . '-01-01', 'fecha_fin' => $f['anio'] . '-12-31']); break;
            case 'diario':
                $dia = $request->validate(['fecha_inicio' => 'required|date_format:Y-m-d']);
                $request->merge(['fecha_fin' => $dia['fecha_inicio']]);
                break;
        }
        $request->validate(['fecha_inicio' => 'nullable|date_format:Y-m-d', 'fecha_fin' => 'nullable|date_format:Y-m-d|after_or_equal:fecha_inicio']);
    }

    public static function consumo($consulta, Request $request, ?string $fechaSql=null, bool $usarUnidadDelVehiculo = false)
    {
        $f = $request->validate([
            'vehiculo_id' => 'nullable|integer|exists:vehiculos,id', 'unidad_id' => 'nullable|integer|exists:unidades,id',
            'apertura_programatica_id' => 'nullable|integer|exists:aperturas_programaticas,id',
            'fuente_financiamiento_id' => 'nullable|integer|exists:fuentes_financiamiento,id',
            'organismo_financiador_id' => 'nullable|integer|exists:organismos_financiadores,id',
            'tipo_combustible_id' => 'nullable|integer|exists:tipos_combustible,id',
            'combustible' => 'nullable|in:todos,gasolina,diesel',
            'lote_vale_id'=>'nullable|integer|exists:lotes_vales,id','numero_vale'=>'nullable|integer|min:1',
        ]);
        foreach (['vehiculo_id', 'apertura_programatica_id', 'tipo_combustible_id', 'numero_vale'] as $columna) {
            if (!empty($f[$columna])) $consulta->where($columna, $f[$columna]);
        }
        if (!empty($f['lote_vale_id'])) $consulta->delLote((int) $f['lote_vale_id']);
        if (!empty($f['combustible']) && $f['combustible'] !== 'todos') {
            $consulta->whereHas('tipoCombustible', fn ($t) => $t->whereRaw('LOWER(nombre) LIKE ?', [$f['combustible'] === 'diesel' ? 'di_sel%' : 'gasolina%']));
        }
        if (!empty($f['unidad_id'])) {
            $consulta->where(function ($vales) use ($f, $usarUnidadDelVehiculo) {
                $vales->whereHas('solicitudGams', fn ($s) => $s->where('unidad_id_snapshot', $f['unidad_id']));
                if ($usarUnidadDelVehiculo) {
                    $vales->orWhere(fn ($sinUnidadHistorica) => $sinUnidadHistorica
                        ->whereDoesntHave('solicitudGams', fn ($s) => $s->whereNotNull('unidad_id_snapshot'))
                        ->whereHas('vehiculo', fn ($vehiculo) => $vehiculo->where('unidad_id', $f['unidad_id'])));
                }
            });
        }
        foreach (['fuente_financiamiento_id', 'organismo_financiador_id'] as $columna) {
            if (!empty($f[$columna])) {
                $consulta->whereRaw(AperturaHistoricaReporte::campoApertura($columna).' = ?', [(string) $f[$columna]]);
            }
        }
        if ($request->filled('fecha_inicio')) $consulta->whereRaw('('.($fechaSql??ConsumoReporte::fechaSql()).') >= ?', [$request->fecha_inicio]);
        if ($request->filled('fecha_fin')) $consulta->whereRaw('('.($fechaSql??ConsumoReporte::fechaSql()).') <= ?', [$request->fecha_fin]);
        return $consulta;
    }
}
