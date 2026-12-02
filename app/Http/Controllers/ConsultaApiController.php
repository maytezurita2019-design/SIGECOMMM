<?php

namespace App\Http\Controllers;

use App\Models\Vehiculo;
use App\Models\SerieCorrelativa;
use App\Models\ValeCombustible;
use Illuminate\Http\Request;

/** API interna de consulta: sesión existente, roles institucionales y listas explícitas de campos. */
class ConsultaApiController extends Controller
{
    public function vehiculos(Request $request)
    {
        $datos = $request->validate(['estado' => ['nullable', 'boolean'], 'buscar' => ['nullable', 'string', 'max:100']]);
        $filas = Vehiculo::query()->when(isset($datos['estado']), fn ($q) => $q->where('estado', $datos['estado']))
            ->when(!empty($datos['buscar']), fn ($q) => $q->where(fn ($q) => $q->where('codigo', 'like', '%' . $datos['buscar'] . '%')->orWhere('placa', 'like', '%' . $datos['buscar'] . '%')))
            ->orderBy('id')->paginate(30, ['id', 'codigo', 'placa', 'tipo', 'estado', 'unidad_id']);
        return response()->json($filas)->header('Cache-Control', 'private, no-store');
    }

    public function series(Request $request)
    {
        $datos = $request->validate(['anio' => ['nullable', 'integer', 'between:2020,2100']]);
        return response()->json(SerieCorrelativa::where('anio', $datos['anio'] ?? now()->year)->orderBy('codigo_serie')
            ->get(['codigo_serie', 'anio', 'estado', 'numero_inicial', 'relleno', 'ultimo_numero']))->header('Cache-Control', 'private, no-store');
    }

    public function consumos(Request $request)
    {
        $datos = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'], 'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'vehiculo_id' => ['nullable', 'integer', 'exists:vehiculos,id'],
        ]);
        $filas = ValeCombustible::conConsumo()->with('serieCorrelativa:id,anio')
            ->when(!empty($datos['desde']), fn ($q) => $q->whereDate('fecha', '>=', $datos['desde']))
            ->when(!empty($datos['hasta']), fn ($q) => $q->whereDate('fecha', '<=', $datos['hasta']))
            ->when(!empty($datos['vehiculo_id']), fn ($q) => $q->where('vehiculo_id', $datos['vehiculo_id']))
            ->orderBy('id')->paginate(30, ['id', 'anio', 'numero_vale', 'serie_correlativa_id', 'vehiculo_id', 'tipo_combustible_id', 'fecha', 'cantidad_litros', 'precio_unitario', 'total']);
        $filas->through(fn (ValeCombustible $vale) => $vale->makeHidden('serieCorrelativa'));
        return response()->json($filas)->header('Cache-Control', 'private, no-store');
    }
}
