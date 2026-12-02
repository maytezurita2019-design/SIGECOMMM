<?php

namespace App\Http\Controllers;

use App\Models\{Auditoria, Conductor, ConductorVehiculo, TipoCombustible, Usuario, Vehiculo};
use App\Services\AsignarConductorVehiculo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ConductorController extends Controller
{
    public function portal(Request $request)
    {
        $this->disponible();
        abort_unless(\App\Support\ActoresSistema::permite($request->user(), ['CONDUCTOR']),403);
        abort_if($request->user()->esPolicia(),403,'Las cuentas policiales no tienen acceso operativo.');
        $conductor=$request->user()->conductor;
        abort_unless($conductor?->estado_cuenta,403,'Su ficha de conductor no está habilitada.');
        $f=$request->validate(['vista'=>'nullable|in:perfil']);
        $conductor->load(['usuario', 'asignacionActiva.vehiculo.unidad', 'autorizaciones.vehiculo']);
        if(($f['vista']??null)==='perfil')return view('conductores.perfil',compact('conductor'));
        $q=\App\Models\SolicitudVale::delConductor($conductor->id);
        $resumen=[
            'solicitudes'=>(clone $q)->count(),
            'pendientes'=>(clone $q)->where('estado','PENDIENTE')->count(),
            'vales'=>(clone $q)->whereHas('vale',fn($v)=>$v->municipales())->count(),
            'cargas_pendientes'=>(clone $q)->whereHas('vale',fn($v)=>$v->municipales()->where('estado','<>','ANULADO')->where('consumo_verificacion','PENDIENTE'))->count(),
            'por_reportar'=>(clone $q)->whereHas('vale',fn($v)=>$v->municipales()->where('estado','EMITIDO')->where(fn($q)=>$q->whereNull('consumo_verificacion')->orWhere('consumo_verificacion','OBSERVADO')))->count(),
            'observados'=>(clone $q)->whereHas('vale',fn($v)=>$v->municipales()->where('estado','<>','ANULADO')->where('consumo_verificacion','OBSERVADO'))->count(),
            'verificados'=>(clone $q)->whereHas('vale',fn($v)=>$v->municipales()->where('consumo_verificacion','VERIFICADO'))->count(),
        ];
        $ultimas=(clone $q)->with(['autorizacion.vehiculo','tipoCombustible','vale.serieCorrelativa'])->orderByDesc('id')->limit(5)->get();
        return view('conductores.portal',compact('conductor','resumen','ultimas'));
    }

    private function disponible(): void
    {
        abort_unless(Schema::hasTable('conductores'), 503, 'Gestión de conductores pendiente de habilitación. No se aplicaron sus migraciones.');
    }

    private function autorizarGestion(): void
    {
        abort_unless(auth()->user()?->can('conductores-gestionar'),403,'La gestión de conductores y asignaciones corresponde al Técnico de Parque Automotor.');
    }

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->can('combustible-consultar'),403);
        $this->disponible();
        $f=$request->validate(['buscar'=>'nullable|string|max:150']);
        $conductores=Conductor::municipales()->with(['usuario', 'asignacionActiva.vehiculo.unidad'])->when($f['buscar']??null,function($q,$text){
            $patron = '%'.mb_strtolower($text).'%';
            $q->where(fn($q)=>$q->whereRaw('LOWER(cargo) LIKE ?', [$patron])
                ->orWhere('ci','like','%'.$text.'%')->when(Schema::hasColumn('conductores','nombre_completo'),fn($q)=>$q->orWhereRaw('LOWER(nombre_completo) LIKE ?', [$patron]))
                ->orWhereHas('usuario',fn($u)=>$u->whereRaw("LOWER(COALESCE(nombre,'') || ' ' || COALESCE(apellido,'')) LIKE ?",[$patron]))
                ->orWhereHas('asignacionActiva.vehiculo', fn ($v) => $v->whereRaw('LOWER(codigo) LIKE ?', [$patron])
                    ->orWhereRaw('LOWER(placa) LIKE ?', [$patron])
                    ->orWhereHas('unidad', fn ($u) => $u->whereRaw('LOWER(nombre) LIKE ?', [$patron]))));
        })->orderBy('id')->paginate(15)->withQueryString();
        return view('conductores.index',compact('conductores'));
    }

    public function create() { $this->autorizarGestion(); $this->disponible(); return $this->formulario(new Conductor()); }
    public function edit(Conductor $conductor) { $this->autorizarGestion(); $this->exigirMunicipal($conductor); return $this->formulario($conductor); }
    private function exigirMunicipal(Conductor $conductor): void
    {
        abort_unless(Conductor::municipales()->whereKey($conductor->id)->exists(),404);
    }
    private function formulario(Conductor $conductor)
    {
        $conductor->loadMissing('usuario');
        $registroDisponible = Conductor::registroIndependienteDisponible();
        $vehiculos = Vehiculo::autorizablesPara($conductor)->orderBy('codigo')->get();
        $vehiculoActualId = $conductor->exists ? $conductor->asignacionActiva?->vehiculo_id : null;
        return view('conductores.form', compact('conductor', 'registroDisponible', 'vehiculos', 'vehiculoActualId'));
    }

    public function store(Request $request) { return $this->guardar($request,new Conductor()); }
    public function update(Request $request, Conductor $conductor) { return $this->guardar($request,$conductor); }
    private function guardar(Request $request, Conductor $conductor)
    {
        $this->autorizarGestion();
        $this->disponible();
        if($conductor->exists)$this->exigirMunicipal($conductor);
        if (is_string($request->input('nombre_completo'))) $request->merge(['nombre_completo'=>preg_replace('/\s+/u',' ',trim($request->input('nombre_completo')))]);
        if (is_string($request->input('ci'))) $request->merge(['ci'=>mb_strtoupper(preg_replace('/\s+/u','',trim($request->input('ci'))))]);
        if (is_string($request->input('telefono'))) $request->merge(['telefono'=>trim($request->input('telefono')) ?: null]);
        if (is_string($request->input('categoria_licencia'))) {
            $categoria = mb_strtoupper(trim($request->input('categoria_licencia')));
            $request->merge(['categoria_licencia' => $categoria === '' ? null : $categoria]);
        }
        $rules=[
            'ci'=>['required','string','regex:/\A[0-9]{5,12}(?:-[0-9A-Z]{1,4})?\z/',Rule::unique('conductores','ci')->ignore($conductor->id)],
            'cargo'=>'required|string|max:150','telefono'=>['nullable','string','regex:/\A[0-9]{8}\z/'],
            'categoria_licencia' => ['nullable', 'string', 'max:10', Rule::in(array_keys(Conductor::CATEGORIAS_LICENCIA))],
        ];
        $rules['usuario_id']=['prohibited'];
        $rules['vehiculo_id'] = ['nullable', 'integer', Rule::exists('vehiculos', 'id')];
        if (!Conductor::registroIndependienteDisponible()) throw ValidationException::withMessages(['nombre_completo'=>'Registro pendiente de habilitación: se requiere la estructura para registrar conductores de forma independiente.']);
        $rules['nombre_completo']='required|string|max:200';
        $data=$request->validate($rules,[
            'nombre_completo.required'=>'Ingrese el nombre y los apellidos completos del conductor.',
            'nombre_completo.max'=>'El nombre completo no debe superar los 200 caracteres.',
            'ci.required'=>'Ingrese el CI del conductor.',
            'ci.regex'=>'Use entre 5 y 12 dígitos y, si corresponde, un complemento con guion (ej. 1234567-1A).',
            'ci.unique'=>'El CI ya está registrado. Revise la ficha existente antes de registrar otro conductor.',
            'telefono.regex'=>'Ingrese un número telefónico boliviano de 8 dígitos.',
            'categoria_licencia.in' => 'Seleccione una categoría de licencia válida.',
            'usuario_id.prohibited'=>'La cuenta de acceso se vincula posteriormente desde Usuarios; no debe seleccionarla al registrar al conductor.',
        ]);
        $conductor = DB::transaction(function()use($conductor,$data,$request){
            $vehiculo = isset($data['vehiculo_id'])
                ? Vehiculo::lockForUpdate()->findOrFail($data['vehiculo_id'])
                : null;
            unset($data['vehiculo_id']);
            $conductor = $conductor->exists ? Conductor::lockForUpdate()->findOrFail($conductor->id) : new Conductor();
            $before=$conductor->getAttributes();
            $data['telefono'] = $data['telefono'] ?? ($conductor->usuario?->telefono ? '' : null);
            $conductor->fill($data)->save();
            if ($vehiculo) {
                app(AsignarConductorVehiculo::class)->guardar($vehiculo, ['conductor_id' => $conductor->id]);
            }
            $this->auditar($request,'GUARDAR CONDUCTOR','conductores',$conductor->id,$before,$conductor->getAttributes());
            return $conductor;
        },3);
        return redirect()->route('conductores.show',$conductor)->with('success','Conductor guardado.');
    }

    public function show(Conductor $conductor)
    {
        abort_unless(auth()->user()?->can('combustible-consultar'),403);
        $this->exigirMunicipal($conductor);
        $conductor->load(['usuario', 'asignacionActiva.vehiculo.unidad', 'autorizaciones.vehiculo']);
        return view('conductores.show', compact('conductor'));
    }

    public function autorizarAcceso(Request $request, Conductor $conductor)
    {
        $this->autorizarGestion();
        $this->exigirMunicipal($conductor);
        $datos = $request->validate(['estado' => 'required|boolean']);
        $activo = (bool) $datos['estado'];

        DB::transaction(function () use ($request, $conductor, $activo) {
            $cuenta = Usuario::with('rol')->lockForUpdate()->find($conductor->usuario_id);
            abort_unless($cuenta?->esConductor(), 409, 'La ficha requiere una cuenta vinculada de conductor.');
            abort_if($cuenta->estado === $activo, 409, 'La cuenta ya tiene ese estado. Actualice la ficha.');

            if (!$cuenta->autorizacionEstadoConductor()) {
                $this->auditar($request, Usuario::AUTORIZACION_ESTADO_CONDUCTOR, 'usuarios', $cuenta->id,
                    ['estado' => $cuenta->estado], ['estado' => $activo]);
            }
        }, 3);

        return back()->with('success', 'Autorización registrada. El Administrador de Sistemas aplicará el cambio desde Usuarios.');
    }

    public function autorizar(Request $request, Conductor $conductor)
    {
        $this->autorizarGestion();
        $this->exigirMunicipal($conductor);
        $data=$request->validate(['vehiculo_id'=>['required','integer',Rule::exists('vehiculos','id')]]);
        DB::transaction(function()use($data,$request,$conductor){
            $c=Conductor::findOrFail($conductor->id);
            $this->exigirMunicipal($c);
            $vehiculo=Vehiculo::findOrFail($data['vehiculo_id']);
            app(AsignarConductorVehiculo::class)->guardar($vehiculo,['conductor_id'=>$c->id]);
        },3);
        return back()->with('success','Vehículo asignado.');
    }

    public function revocar(Request $request, Conductor $conductor, ConductorVehiculo $autorizacion)
    {
        $this->autorizarGestion();
        $this->exigirMunicipal($conductor);
        abort_unless((int)$autorizacion->conductor_id===(int)$conductor->id,404);
        DB::transaction(function()use($request,$conductor,$autorizacion){
            Conductor::whereKey($conductor->id)->lockForUpdate()->firstOrFail();
            $a=ConductorVehiculo::lockForUpdate()->findOrFail($autorizacion->id);
            abort_if($a->hasta,409,'La autorización ya está cerrada.');
            $before=$a->getAttributes();$fecha=now();if($a->desde&&$a->desde->greaterThan($fecha))$fecha=$a->desde->copy();$a->update(['hasta'=>$fecha]);
            $this->auditar($request,'CERRAR AUTORIZACIÓN','conductor_vehiculo',$a->id,$before,$a->getAttributes());
        });
        return back()->with('success','Asignación finalizada; se conserva su historial.');
    }

    private function auditar(Request $r,string $action,string $table,int $id,array $before,array $after): void
    {
        Auditoria::create(['usuario_id'=>$r->user()->id,'accion'=>$action,'tabla'=>$table,'registro_id'=>$id,'datos_anteriores'=>$before,'datos_nuevos'=>$after,'ip'=>$r->ip(),'descripcion'=>$action]);
    }
}
