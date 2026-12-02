<?php

namespace App\Http\Controllers;

use App\Models\AperturaProgramatica;
use App\Models\Unidad;
use App\Models\Vehiculo;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VehiculoController extends Controller
{
    /**
     * Normaliza los datos de texto antes de validarlos.
     */
    private function normalizar(Request $request): void
    {
        $datos = [];

        foreach ([
            'codigo',
            'placa',
            'tipo',
            'industria',
            'marca',
            'color',
        ] as $campo) {

            if (is_string($request->input($campo))) {

                $valor = preg_replace(
                    '/\s+/',
                    ' ',
                    trim((string) $request->input($campo))
                );

                $datos[$campo] = in_array(
                    $campo,
                    ['codigo', 'placa'],
                    true
                )
                    ? mb_strtoupper($valor)
                    : $valor;
            }
        }

        if (is_string($request->input('detalle_asignacion_predeterminado'))) {
            $datos['detalle_asignacion_predeterminado'] = trim(
                (string) $request->input('detalle_asignacion_predeterminado')
            );
        }

        if (is_string($request->input('capacidad_tanque_litros'))) {
            $datos['capacidad_tanque_litros'] = str_replace(',', '.', trim($request->input('capacidad_tanque_litros')));
        }
        $request->merge($datos);
    }

    /**
     * Reglas de validación.
     */
    private function reglas(?Vehiculo $vehiculo = null): array
    {
        return [

            'conductor_id' => ['prohibited'],
            'combustible_autorizado_id' => ['prohibited'],


            'codigo' => [
                'required',
                'string',
                'max:30',
                'regex:/^[A-Z0-9][A-Z0-9._\/-]*$/',

                Rule::unique('vehiculos', 'codigo')
                    ->ignore($vehiculo?->id),
            ],

            'placa' => [
                'required',
                'string',
                'max:20',
                'regex:/^[A-Z0-9][A-Z0-9 .\/-]*$/',

                Rule::unique('vehiculos', 'placa')
                    ->ignore($vehiculo?->id),
            ],

            'tipo' => [
                'nullable',
                'string',
                'max:100',
            ],

            'industria' => [
                'nullable',
                'string',
                'max:100',
            ],

            'marca' => [
                'nullable',
                'string',
                'max:100',
            ],

            'color' => [
                'nullable',
                'string',
                'max:50',
            ],

            'capacidad_tanque_litros' => [
                $vehiculo === null ? 'required' : 'nullable',
                'numeric',
                'gt:0',
                'max:99999999.99',
                'regex:/\A[0-9]{1,8}(?:\.[0-9]{1,2})?\z/',
            ],

            'detalle_asignacion_predeterminado' => [
                'nullable',
                'string',
            ],

            'unidad_id' => [
                'required',
                'integer',
                Rule::exists('unidades', 'id')->where(fn ($q) => $q->where('estado', true)->when($vehiculo !== null, fn ($q) => $q->orWhere('id', $vehiculo->unidad_id))),
            ],

            'apertura_programatica_id' => [
                'required',
                'integer',
                Rule::exists('aperturas_programaticas', 'id')->where(fn ($q) => $q->where('estado', true)->when($vehiculo !== null, fn ($q) => $q->orWhere('id', $vehiculo->apertura_programatica_id))),
            ],

            'estado' => [
                'required',
                'boolean',
            ],
        ];
    }

    /**
     * Mensajes personalizados de validación.
     */
    private function mensajes(): array
    {
        return [

            'capacidad_tanque_litros.required' => 'Ingresa la capacidad del tanque',
            'capacidad_tanque_litros.numeric' => 'La capacidad del tanque debe ser un número mayor a 0.',
            'capacidad_tanque_litros.gt' => 'La capacidad del tanque debe ser mayor a 0.',
            'capacidad_tanque_litros.max' => 'La capacidad del tanque no puede superar 99999999.99 litros.',
            'capacidad_tanque_litros.regex' => 'Ingresa una capacidad válida con hasta dos decimales.',

            'codigo.required' =>
                'El código del vehículo es obligatorio.',

            'codigo.unique' =>
                'Ya existe un vehículo con este código.',

            'codigo.regex' =>
                'El código contiene caracteres no permitidos.',

            'placa.required' =>
                'La placa es obligatoria.',

            'placa.unique' =>
                'Esta placa ya está registrada en otro vehículo.',

            'placa.regex' =>
                'La placa contiene caracteres no permitidos.',

            'unidad_id.required' =>
                'Seleccione la unidad responsable.',

            'unidad_id.exists' =>
                'La unidad seleccionada no existe.',

            'apertura_programatica_id.required' =>
                'Seleccione la asignación presupuestaria.',

            'apertura_programatica_id.exists' =>
                'La apertura programática seleccionada no existe.',
        ];
    }

    /**
     * Listado de vehículos.
     */
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'unidad_id' => 'nullable|integer|exists:unidades,id',
            'buscar' => 'nullable|string|max:100',
            'por_pagina' => 'nullable|integer|in:10,30',
        ]);
        $unidadId = $filtros['unidad_id'] ?? null;
        $buscar = trim($filtros['buscar'] ?? '');
        $porPagina = (int) ($filtros['por_pagina'] ?? 10);
        $patronPlaca = strtr(mb_strtolower($buscar), ['!' => '!!', '%' => '!%', '_' => '!_']);
        $unidades = Unidad::orderBy('nombre')->get(['id', 'nombre']);
        $vehiculos = Vehiculo::query()->with('unidad')
            ->when($unidadId, fn ($q) => $q->where('unidad_id', $unidadId))
            ->when($buscar !== '', fn ($q) => $q->whereRaw("LOWER(placa) LIKE ? ESCAPE '!'", ['%'.$patronPlaca.'%']))
            ->orderByDesc('id')
            ->get();

        return view(
            'vehiculos.index',
            compact('vehiculos', 'unidades', 'unidadId', 'buscar', 'porPagina')
        );
    }

    /**
     * Formulario para registrar vehículo.
     */
    public function create()
    {
        $unidades = Unidad::where('estado', true)
            ->orderBy('nombre')
            ->get();

        $aperturas = AperturaProgramatica::with([
            'fuenteFinanciamiento',
            'organismoFinanciador',
        ])
            ->where('estado', true)
            ->orderBy('codigo')
            ->get();

        return view(
            'vehiculos.create',
            compact(
                'unidades',
                'aperturas'
            )
        );
    }

    /**
     * Registrar vehículo.
     */
    public function store(Request $request)
    {
        \App\Support\ActoresSistema::exigirOperacion();
        $this->normalizar($request);

        $datos = $request->validate(
            $this->reglas(),
            $this->mensajes()
        );


        \Illuminate\Support\Facades\DB::transaction(fn()=>Vehiculo::create($datos),3);

        return redirect()
            ->route('vehiculos.index')
            ->with(
                'success',
                'Vehículo registrado correctamente.'
            );
    }

    /**
     * Mostrar vehículo.
     */
    public function show(Vehiculo $vehiculo)
    {
        $vehiculo->load([
            'unidad',
            'asignacionActiva.conductor.usuario',
            'aperturaProgramatica.fuenteFinanciamiento',
            'aperturaProgramatica.organismoFinanciador',
        ]);

        return view(
            'vehiculos.show',
            compact('vehiculo')
        );
    }

    /**
     * Formulario para editar vehículo.
     */
    public function edit(Vehiculo $vehiculo)
    {
        $unidades = Unidad::where('estado', true)
            ->orWhere('id', $vehiculo->unidad_id)
            ->orderBy('nombre')
            ->get();

        $aperturas = AperturaProgramatica::with([
            'fuenteFinanciamiento',
            'organismoFinanciador',
        ])
            ->where(function ($query) use ($vehiculo) {

                $query->where('estado', true);

                if ($vehiculo->apertura_programatica_id) {
                    $query->orWhere(
                        'id',
                        $vehiculo->apertura_programatica_id
                    );
                }
            })
            ->orderBy('codigo')
            ->get();

        return view(
            'vehiculos.edit',
            compact(
                'vehiculo',
                'unidades',
                'aperturas'
            )
        );
    }

    /**
     * Actualizar vehículo.
     */
    public function update(
        Request $request,
        Vehiculo $vehiculo
    ) {
        \App\Support\ActoresSistema::exigirOperacion();
        if($request->input('operacion')==='estado'){
            $data=$request->validate(['estado'=>'required|boolean','estado_anterior'=>'required|boolean']);
            \Illuminate\Support\Facades\DB::transaction(function()use($vehiculo,$data){
                $actual=Vehiculo::whereKey($vehiculo->id)->lockForUpdate()->firstOrFail();
                if($actual->estado===(bool)$data['estado'])return;
                abort_unless($actual->estado===(bool)$data['estado_anterior'],409,'El estado cambió. Actualiza el listado antes de continuar.');
                // El observador existente registra estado anterior, nuevo estado y usuario.
                $actual->update(['estado'=>(bool)$data['estado']]);
            },3);
            return redirect()->route('vehiculos.index')->with('success',$data['estado']?'Vehículo reactivado correctamente.':'Vehículo desactivado correctamente.');
        }
        $this->normalizar($request);

        $datos = $request->validate(
            $this->reglas($vehiculo),
            $this->mensajes()
        );


        \Illuminate\Support\Facades\DB::transaction(function () use ($vehiculo, $datos, $request) {
            $actual = Vehiculo::whereKey($vehiculo->id)->lockForUpdate()->firstOrFail();
            $actual->update(\Illuminate\Support\Arr::except($datos,['conductor_id','combustible_autorizado_id']));
        },3);

        return redirect()
            ->route('vehiculos.index')
            ->with(
                'success',
                'Vehículo actualizado correctamente.'
            );
    }

    /**
     * Eliminar vehículo.
     */
    public function asignacion(Vehiculo $vehiculo)
    {
        $vehiculo->load(['unidad', 'asignacionActiva.conductor.usuario']);
        $historial=$vehiculo->asignacionesConductores()->with(['conductor.usuario'])->orderByDesc('id')->get();
        $conductoresAsignables = \App\Models\Conductor::with('usuario.rol')
            ->where(fn ($q) => $q->whereNull('usuario_id')->orWhereHas('usuario', fn ($u) => $u->where('estado', true)
                ->whereHas('rol', fn ($r) => $r->where('nombre', 'CONDUCTOR')->where('estado', true))))
            ->get()->filter(fn ($c) => !$c->usuario?->esPolicia())->sortBy(fn ($c) => $c->nombre_visible);

        return view('vehiculos.asignacion', compact('vehiculo', 'historial', 'conductoresAsignables'));
    }

    public function guardarAsignacion(Request $request, Vehiculo $vehiculo)
    {
        \App\Support\ActoresSistema::exigirOperacion();
        $datos=$request->validate([
            'conductor_id'=>'required|integer|exists:conductores,id',
            'confirmacion'=>'accepted',
        ]);
        \Illuminate\Support\Facades\DB::transaction(function()use($vehiculo,$datos){
            app(\App\Services\AsignarConductorVehiculo::class)->guardar($vehiculo,$datos);
        },3);
        return redirect()->route('vehiculos.asignacion',$vehiculo)->with('success','Asignación guardada; se conserva el historial anterior.');
    }

    public function destroy(Vehiculo $vehiculo)
    {
        if ($vehiculo->valesCombustible()->exists()) {

            return redirect()
                ->route('vehiculos.index')
                ->with(
                    'error',
                    'No se puede eliminar porque tiene vales registrados. Puede marcarlo como inactivo.'
                );
        }

        $vehiculo->delete();

        return redirect()
            ->route('vehiculos.index')
            ->with(
                'success',
                'Vehículo eliminado correctamente.'
            );
    }

}
