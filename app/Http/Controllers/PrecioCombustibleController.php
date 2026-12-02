<?php

namespace App\Http\Controllers;

use App\Models\PrecioCombustible;
use App\Models\TipoCombustible;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PrecioCombustibleController extends Controller
{
    public function index()
    {
        $tipos = TipoCombustible::where('estado', true)
            ->orderBy('nombre')
            ->get();

        $precios = PrecioCombustible::with(['tipoCombustible', 'usuario'])
            ->orderByDesc('fecha_inicio')
            ->get();

        $vigentes = [];

        foreach ($tipos as $tipo) {
            $vigentes[$tipo->id] = PrecioCombustible::vigenteEnFecha($tipo->id, now());
        }

        return view('precios_combustible.index', [
            'tipos' => $tipos,
            'vigentes' => $vigentes,
            'precios' => $precios,
        ]);
    }

    public function store(Request $request)
    {
        if (is_string($request->input('precio_unitario'))) {
            $request->merge(['precio_unitario' => str_replace(',', '.', trim($request->input('precio_unitario')))]);
        }

        $datos = $request->validate([
            'tipo_combustible_id' => 'required|integer|exists:tipos_combustible,id',
            'precio_unitario' => ['bail', 'required', 'numeric', 'min:0.0001', 'max:99999999.9999', 'regex:/\A[0-9]{1,8}(?:\.[0-9]{1,4})?\z/'],
            'fecha_inicio' => 'required|date_format:Y-m-d',
            
        ]);

        $tipo = TipoCombustible::findOrFail($datos['tipo_combustible_id']);

        if (!$tipo->estado) {
            throw ValidationException::withMessages([
                'tipo_combustible_id' => 'El tipo de combustible seleccionado no está activo.',
            ]);
        }

        $fechaInicio = Carbon::parse($datos['fecha_inicio'])->startOfDay();
        $precio = PrecioCombustible::registrar([
            'tipo_combustible_id' => $datos['tipo_combustible_id'],
            'precio_unitario' => $datos['precio_unitario'],
            'fecha_inicio' => $fechaInicio->toDateString(),
            
            'usuario_id' => auth()->id(),
        ]);

        return redirect()->route('precios-combustible.index')
            ->with('success', 'Precio de combustible actualizado correctamente.');
    }

    public function cambiarEstado(Request $request, PrecioCombustible $precioCombustible)
    {
        $estado = $request->validate(['estado' => ['required', Rule::in(['ACTIVO', 'INACTIVO'])]])['estado'];

        DB::transaction(function () use ($precioCombustible, $estado) {
            $tipo = TipoCombustible::lockForUpdate()->findOrFail($precioCombustible->tipo_combustible_id);
            $precio = PrecioCombustible::lockForUpdate()->findOrFail($precioCombustible->id);

            if ($precio->estado === $estado) {
                return;
            }

            if ($estado === 'ACTIVO') {
                $existeConflicto = PrecioCombustible::where('tipo_combustible_id', $tipo->id)
                    ->whereKeyNot($precio->id)
                    ->where('estado', 'ACTIVO')
                    ->where(fn ($q) => $q->whereNull('fecha_fin')
                        ->orWhereDate('fecha_fin', '>=', $precio->fecha_inicio))
                    ->when($precio->fecha_fin, fn ($q) => $q->whereDate('fecha_inicio', '<=', $precio->fecha_fin))
                    ->exists();

                if ($existeConflicto) {
                    throw ValidationException::withMessages([
                        'estado' => 'No se puede activar este precio porque existe otro precio activo con vigencia superpuesta.',
                    ]);
                }
            }

            $precio->update(['estado' => $estado]);
        }, 3);

        return redirect()->route('precios-combustible.index')->with('success', $estado === 'ACTIVO'
            ? 'Precio de combustible activado correctamente.'
            : 'Precio de combustible desactivado correctamente.');
    }
}
