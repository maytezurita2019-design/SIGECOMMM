<?php

namespace App\Http\Controllers;

use App\Models\ParteDiario;
use App\Models\Vehiculo;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ParteDiarioController extends Controller
{
    public function index(Request $request)
    {
        $servicio=app(\App\Services\PartesMensuales::class);
        $filtros=$servicio->filtros($request);
        $vehiculos=$servicio->vehiculos($filtros)->paginate(30)->withQueryString();
        $partes=$servicio->partes($filtros,$vehiculos->modelKeys());
        return view('partes-diarios.mensual',compact('filtros','vehiculos','partes'));
    }

    public function store(Request $request)
    {
        if($request->has('presentaciones')) {
            app(\App\Services\PartesMensuales::class)->guardar($request);
            return redirect()->route('partes-diarios.index',$request->only('anio','mes','buscar','page'))->with('success','Presentación de partes diarios guardada. Los pendientes sin respuesta se conservaron.');
        }
        $datos = $this->validarDatos($request, true);

        DB::transaction(function () use ($request, $datos) {
        Vehiculo::whereKey($datos['vehiculo_id'])->lockForUpdate()->firstOrFail();
        // Serializar el registro por vehículo para evitar duplicados simultáneos.
        $existe = ParteDiario::where('vehiculo_id', $datos['vehiculo_id'])
            ->whereDate('fecha', $datos['fecha'])
            ->exists();

        if ($existe) {
            throw ValidationException::withMessages(['fecha' => 'Este vehículo ya tiene registrado un Parte Diario para esa fecha.']);
        }

        ParteDiario::create($this->prepararDatos($request, $datos));
        });

        // Volver al buscador sin conservar el vehículo seleccionado.
        return redirect()
            ->route('partes-diarios.index')
            ->with('success', 'Parte Diario registrado correctamente.');
    }

    public function update(Request $request, ParteDiario $parteDiario)
    {
        $datos = $this->validarDatos($request);

        DB::transaction(function () use ($request, $datos, $parteDiario) {
        Vehiculo::whereKey($parteDiario->vehiculo_id)->lockForUpdate()->firstOrFail();
        // Excluir el registro actual al comprobar duplicados.
        $duplicado = ParteDiario::where('vehiculo_id', $parteDiario->vehiculo_id)
            ->whereDate('fecha', $datos['fecha'])
            ->where('id', '!=', $parteDiario->id)
            ->exists();

        if ($duplicado) {
            throw ValidationException::withMessages(['fecha' => 'Ya existe otro registro para este vehículo en esa fecha.']);
        }

        $actualizacion = $this->prepararDatos($request, $datos);
        if (!array_key_exists('realizo_actividad', $datos) && !$request->boolean('presentado')) {
            unset($actualizacion['realizo_actividad']);
        }
        $parteDiario->update($actualizacion);
        });

        return redirect()
            ->route('partes-diarios.index')
            ->with('success', 'Parte Diario actualizado correctamente.');
    }

    private function validarDatos(Request $request, bool $crear = false): array
    {
        $reglas = [
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'presentado' => ['required', 'boolean'],
            'realizo_actividad' => ['nullable', 'boolean'],
            'odometro_funciona' => [Rule::requiredIf(fn () => $request->boolean('presentado')), 'nullable', 'boolean'],
            'km_inicial' => ['nullable', 'integer', 'min:0', 'max:9223372036854775807'],
            'km_final' => ['nullable', 'integer', 'min:0', 'max:9223372036854775807'],
            'observacion' => ['nullable', 'string', 'max:1000'],
        ];

        if ($crear) {
            $reglas['vehiculo_id'] = ['required', 'integer', Rule::exists('vehiculos', 'id')->where('estado', true)];
        }

        $datos = $request->validate($reglas, [
            'vehiculo_id.required' => 'Debe seleccionar un vehículo.',
            'fecha.required' => 'Debe ingresar la fecha del Parte Diario.',
            'presentado.required' => 'Debe indicar si presentó el Parte Diario.',
            'odometro_funciona.required_if' => 'Debe indicar si el odómetro funciona.',
            'km_inicial.integer' => 'El kilometraje inicial debe ser un número entero.',
            'km_final.integer' => 'El kilometraje final debe ser un número entero.',
        ]);

        if ($request->filled('realizo_actividad') && !Schema::hasColumn('partes_diarios', 'realizo_actividad')) {
            throw ValidationException::withMessages(['realizo_actividad' => 'El registro de actividad requiere aplicar la migración pendiente en un despliegue autorizado.']);
        }
        if (array_key_exists('realizo_actividad', $datos) && $datos['realizo_actividad'] !== null
            && !$request->boolean('realizo_actividad') && $request->boolean('presentado')) {
            throw ValidationException::withMessages(['presentado' => 'Un vehículo sin actividad no puede tener un parte entregado.']);
        }

        if ($request->boolean('presentado') && $request->boolean('odometro_funciona')) {
            if (
                ($datos['km_inicial'] ?? null) === null ||
                ($datos['km_final'] ?? null) === null
            ) {
                throw ValidationException::withMessages([
                    'km_inicial' => 'Debe ingresar el kilometraje inicial y final cuando el odómetro funciona.',
                ]);
            }

            if ($datos['km_final'] < $datos['km_inicial']) {
                throw ValidationException::withMessages([
                    'km_final' => 'El kilometraje final no puede ser menor al inicial.',
                ]);
            }
        }

        return $datos;
    }

    private function prepararDatos(Request $request, array $datos): array
    {
        $presentado = $request->boolean('presentado');
    
        $odometroFunciona = $presentado
            ? $request->boolean('odometro_funciona')
            : null;

        $funciona = $presentado && $odometroFunciona === true;

        $resultado = [
            'fecha' => $datos['fecha'],
            'presentado' => $presentado,
            'odometro_funciona' => $odometroFunciona,
            'km_inicial' => $funciona ? $datos['km_inicial'] : null,
            'km_final' => $funciona ? $datos['km_final'] : null,
            'observacion' => $datos['observacion'] ?? null,
        ] + (isset($datos['vehiculo_id'])
            ? ['vehiculo_id' => $datos['vehiculo_id']]
            : []);
        if (Schema::hasColumn('partes_diarios', 'realizo_actividad')) {
            $resultado['realizo_actividad'] = $presentado ? true : (isset($datos['realizo_actividad']) ? $request->boolean('realizo_actividad') : null);
        }
        return $resultado;
    }

}

