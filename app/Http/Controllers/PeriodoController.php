<?php

namespace App\Http\Controllers;

use App\Models\Periodo;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PeriodoController extends Controller
{
    public function index()
    {
        $periodos = Periodo::orderByDesc('anio')
            ->orderByDesc('mes')
            ->get();

        return view('periodos.index', compact('periodos'));
    }

    public function create()
    {
        return view('periodos.create');
    }

    public function store(Request $request)
    {
        // Obtener automáticamente el año actual.
        $anioActual = now()->year;

        $datos = $request->validate([
            'anio' => 'required|integer|min:2000|max:' . $anioActual,
        ], [
            'anio.required' => 'El año de la gestión es obligatorio.',
            'anio.integer' => 'El año debe ser un número válido.',
            'anio.min' => 'El año no puede ser menor a 2000.',
            'anio.max' => 'No se pueden registrar períodos de años futuros. La gestión actual es ' . $anioActual . '.',
        ]);

        $anio = $datos['anio'];

        $existe = Periodo::where('anio', $anio)->exists();

        if ($existe) {
            return back()
                ->withErrors([
                    'anio' => 'Ya existen períodos registrados para la gestión ' . $anio . '.',
                ])
                ->withInput();
        }

        DB::transaction(function () use ($anio) {

            for ($mes = 1; $mes <= 12; $mes++) {

                $fecha = Carbon::create($anio, $mes, 1);

                Periodo::create([
                    'mes' => $mes,
                    'anio' => $anio,
                    'fecha_inicio' => $fecha->copy()->startOfMonth(),
                    'fecha_fin' => $fecha->copy()->endOfMonth(),
                    'estado' => true,
                ]);
            }

        });

        return redirect()->route('periodos.index')
            ->with(
                'success',
                'Los 12 períodos de la gestión ' . $anio . ' fueron registrados correctamente.'
            );
    }

    public function show(Periodo $periodo)
    {
        return view('periodos.show', compact('periodo'));
    }

    public function edit(Periodo $periodo)
    {
        return view('periodos.edit', compact('periodo'));
    }

    public function update(Request $request, Periodo $periodo)
    {
        // El año máximo permitido cambia automáticamente.
        $anioActual = now()->year;

        $datos = $request->validate([
            'mes' => 'required|integer|min:1|max:12',
            'anio' => 'required|integer|min:2000|max:' . $anioActual,
            'fecha_inicio' => 'required|date_format:Y-m-d',
            'fecha_fin' => 'required|date_format:Y-m-d|after_or_equal:fecha_inicio',
            'estado' => 'required|boolean',
        ], [
            'anio.required' => 'El año de la gestión es obligatorio.',
            'anio.integer' => 'El año debe ser un número válido.',
            'anio.min' => 'El año no puede ser menor a 2000.',
            'anio.max' => 'No se pueden registrar períodos de años futuros. La gestión actual es ' . $anioActual . '.',
        ]);

        $existe = Periodo::where('mes', $datos['mes'])
            ->where('anio', $datos['anio'])
            ->where('id', '!=', $periodo->id)
            ->exists();

        if ($existe) {
            return back()
                ->withErrors([
                    'mes' => 'Ya existe un período para ese mes y año.',
                ])
                ->withInput();
        }

        foreach (['fecha_inicio', 'fecha_fin'] as $campo) {
            $fecha = Carbon::parse($datos[$campo]);
            if ($fecha->year !== (int) $datos['anio'] || $fecha->month !== (int) $datos['mes']) {
                throw ValidationException::withMessages([$campo => 'La fecha debe pertenecer al mes y año del período.']);
            }
        }

        if ($periodo->lotesVales()->exists() && (
            (int) $datos['mes'] !== (int) $periodo->mes ||
            (int) $datos['anio'] !== (int) $periodo->anio ||
            $datos['fecha_inicio'] !== Carbon::parse($periodo->fecha_inicio)->toDateString() ||
            $datos['fecha_fin'] !== Carbon::parse($periodo->fecha_fin)->toDateString()
        )) {
            throw ValidationException::withMessages(['mes' => 'No se pueden cambiar las fechas de un período con lotes asociados.']);
        }

        $periodo->update($datos);

        return redirect()->route('periodos.index')
            ->with('success', 'Período actualizado correctamente.');
    }

    public function destroy(Periodo $periodo)
    {
        if ($periodo->lotesVales()->exists()) {
            return redirect()->route('periodos.index')
                ->with(
                    'error',
                    'No se puede eliminar porque tiene lotes de vales asociados.'
                );
        }

        $periodo->delete();

        return redirect()->route('periodos.index')
            ->with('success', 'Período eliminado correctamente.');
    }
}
