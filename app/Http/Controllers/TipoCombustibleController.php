<?php

namespace App\Http\Controllers;

use App\Models\TipoCombustible;
use App\Models\ValeCombustible;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TipoCombustibleController extends Controller
{
    public function index()
    {
        $tiposCombustible = TipoCombustible::orderBy('nombre')->get();

        return view('tipos_combustible.index', compact('tiposCombustible'));
    }

    public function create()
    {
        return view('tipos_combustible.create');
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'nombre' => 'required|string|max:50|unique:tipos_combustible,nombre',
            'unidad_medida' => 'required|string|max:20',
            'estado' => 'required|boolean',
        ]);

        TipoCombustible::create($datos);

        return redirect()->route('tipos-combustible.index')
            ->with('success', 'Tipo de combustible registrado correctamente.');
    }

    public function show(TipoCombustible $tipoCombustible)
    {
        return view('tipos_combustible.show', compact('tipoCombustible'));
    }

    public function edit(TipoCombustible $tipoCombustible)
    {
        return view('tipos_combustible.edit', compact('tipoCombustible'));
    }

    public function update(Request $request, TipoCombustible $tipoCombustible)
    {
        $datos = $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:50',
                Rule::unique('tipos_combustible', 'nombre')
                    ->ignore($tipoCombustible->id),
            ],
            'unidad_medida' => 'required|string|max:20',
            'estado' => 'required|boolean',
        ]);

        $this->guardar($tipoCombustible, $datos);

        return redirect()->route('tipos-combustible.index')
            ->with('success', 'Tipo de combustible actualizado correctamente.');
    }

    public function destroy(TipoCombustible $tipoCombustible)
    {
        try {
            $this->guardar($tipoCombustible, ['estado' => false]);
        } catch (ValidationException $e) {
            return redirect()->route('tipos-combustible.index')
                ->with('error', $e->errors()['estado'][0]);
        }

        return redirect()->route('tipos-combustible.index')
            ->with('success', 'Tipo de combustible desactivado. Se conserva su historial.');
    }

    private function guardar(TipoCombustible $tipoCombustible, array $datos): void
    {
        DB::transaction(function () use ($tipoCombustible, $datos) {
            $actual = TipoCombustible::lockForUpdate()->findOrFail($tipoCombustible->id);
            if ($actual->estado && !(bool) $datos['estado']
                && ValeCombustible::where('tipo_combustible_id', $actual->id)->exists()) {
                throw ValidationException::withMessages([
                    'estado' => 'No se puede desactivar este tipo de combustible porque tiene vales asociados.',
                ]);
            }

            $actual->update($datos);
        }, 3);
    }
}
