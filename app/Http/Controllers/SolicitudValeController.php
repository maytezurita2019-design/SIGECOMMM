<?php
namespace App\Http\Controllers;
use App\Models\SolicitudVale;
use App\Models\ConductorVehiculo;
use App\Services\SolicitudValeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
class SolicitudValeController extends Controller
{
    public static function filtrosNavegacion(Request $request): array
    {
        return $request->only(['estado', 'conductor_id', 'desde', 'hasta', 'por_pagina', 'page']);
    }

    public function index(Request $r)
    {
        abort_if($r->user()->esConductor() && $r->user()->esPolicia(),403);
        abort_unless(Schema::hasTable('solicitudes_vales'),503,'Solicitudes pendientes de habilitación.');
        abort_unless(\App\Support\ActoresSistema::permite($r->user(),\App\Support\ActoresSistema::CARGAS_GAMS),403);
        $personal=$r->user()->esConductor();
        if($personal)abort_unless($r->user()->conductor?->estado_cuenta,403);
        $f=$r->validate([
            'solicitud_id' => 'nullable|integer|min:1',
            'conductor_id' => 'nullable|integer',
            'estado' => 'nullable|in:PENDIENTE,APROBADA,RECHAZADA,ATENDIDA',
            'desde' => 'nullable|date_format:Y-m-d',
            'hasta' => 'nullable|date_format:Y-m-d'.($r->filled('desde') ? '|after_or_equal:desde' : ''),
            ...($personal ? [] : ['por_pagina' => 'nullable|integer|in:10,30,50,100']),
            'vista' => 'nullable|in:solicitar,solicitudes,vales,cargas,consumos,reportes',
        ], [
            'hasta.after_or_equal' => 'La fecha Hasta debe ser igual o posterior a la fecha Desde.',
        ]);
        if(!empty($f['solicitud_id'])) {
            SolicitudVale::when($personal,fn($q)=>$q->delConductor($r->user()->conductor->id))->findOrFail($f['solicitud_id']);
        }
        $vista=$personal?($f['vista']??'solicitudes'):'solicitudes';
        $disponibilidadSolicitud = $vista === 'solicitar'
            ? app(SolicitudValeService::class)->disponibilidadSolicitud($r->user()->conductor->id)
            : null;
        $solicitudes=SolicitudVale::with(['autorizacion.conductor.usuario','autorizacion.vehiculo','tipoCombustible','vale.serieCorrelativa','vale.tipoCombustible'])->when($personal,fn($q)=>$q->delConductor($r->user()->conductor->id))
            ->when(!empty($f['solicitud_id']),fn($q)=>$q->whereKey($f['solicitud_id']))
            ->when(!$personal && !empty($f['conductor_id']),fn($q)=>$q->delConductor((int)$f['conductor_id']))
            ->when(!$personal && !empty($f['estado']),fn($q)=>$q->where('estado',$f['estado']))
            ->when(!$personal && !empty($f['desde']),fn($q)=>$q->where('created_at','>=',\Carbon\CarbonImmutable::parse($f['desde'],'America/La_Paz')->startOfDay()->setTimezone(config('app.timezone','UTC'))))
            ->when(!$personal && !empty($f['hasta']),fn($q)=>$q->where('created_at','<',\Carbon\CarbonImmutable::parse($f['hasta'],'America/La_Paz')->addDay()->startOfDay()->setTimezone(config('app.timezone','UTC'))))
            ->when($personal && $vista==='vales',fn($q)=>$q->with('vale.estacionServicio')->whereHas('vale',fn($v)=>$v->municipales()))
            ->when($personal && $vista==='cargas',fn($q)=>$q->whereHas('vale',fn($v)=>$v->municipales()->where('estado','EMITIDO')->where(fn($v)=>$v->whereNull('consumo_verificacion')->orWhere('consumo_verificacion','OBSERVADO'))))
            ->when($personal && in_array($vista,['consumos','reportes'],true),fn($q)=>$q->whereHas('vale',fn($v)=>$v->municipales()->whereNotNull('consumo_verificacion')))
            ->when(!$personal, fn ($q) => $q->orderByRaw('created_at DESC NULLS LAST'))
            ->orderByDesc('id')->paginate($personal ? 15 : (int) ($f['por_pagina'] ?? 10))->withQueryString();
        $autorizaciones=$personal?$r->user()->conductor->autorizaciones()->with(['vehiculo'])->whereNull('hasta')->where('desde','<=',now())->whereHas('vehiculo',fn($v)=>$v->where('estado',true))->get():collect();
        $conductoresFiltro=$personal?collect():\App\Models\Conductor::with(['usuario','autorizaciones.vehiculo:id,codigo'])->whereIn('id',ConductorVehiculo::select('conductor_id')->whereIn('id',SolicitudVale::select('autorizacion_id')))->get()->sortBy('nombre_visible');
        $tiposVale=$personal ? \App\Models\TipoCombustible::where('estado',true)->get()->filter(function($tipo){
            $nombre=mb_strtoupper($tipo->nombre,'UTF-8');
            return str_contains($nombre,'GASOLINA') || str_contains($nombre,'DIESEL') || str_contains($nombre,'DIÉSEL');
        })->values() : collect();
        if(!$personal)return view('conductores.solicitudes-gestion', compact('solicitudes','conductoresFiltro') + [
            'filtrosSolicitudes' => self::filtrosNavegacion($r),
        ]);
        return view('conductores.solicitudes',compact('solicitudes','personal','autorizaciones','vista','disponibilidadSolicitud','tiposVale'));
    }
    public function store(Request $r,SolicitudValeService $service)
    {
        abort_if($r->user()->esPolicia(),403);
        abort_unless(Schema::hasTable('solicitudes_vales'),503,'Las solicitudes están pendientes de habilitación.');
        abort_unless(\App\Support\ActoresSistema::permite($r->user(),['CONDUCTOR']) && $r->user()->conductor?->estado_cuenta,403);
        $data=$r->validate([
            'autorizacion_id'=>'required|integer',
            'tipo_combustible_id'=>'required|integer|exists:tipos_combustible,id',
            'operacion_id'=>'nullable|uuid',
        ],[
            'tipo_combustible_id.required'=>'Seleccione el tipo de vale.',
            'tipo_combustible_id.exists'=>'Seleccione un tipo de vale válido.',
        ]);
        $service->solicitar($r->user()->conductor->id, $data + ['kilometraje' => $r->input('kilometraje')]);
        return redirect()->route('conductor.inicio',[],303)->with('success','Solicitud de vale registrada correctamente');
    }
    public function revisar(Request $r,SolicitudVale $solicitud,SolicitudValeService $service)
    {
        \App\Support\ActoresSistema::exigirOperacion();
        $data=$r->validate(['decision'=>'required|in:APROBADA,RECHAZADA','motivo'=>'required_if:decision,RECHAZADA|nullable|string|max:1000|regex:/\S/u']);
        $service->revisar($solicitud->id,$data['decision']==='APROBADA',$data['motivo']??null);
        return back(303)->with('success',$data['decision']==='APROBADA'
            ?'Solicitud aprobada. Puedes emitir el vale cuando completes los datos; aún no se asignó ningún número.'
            :'Solicitud rechazada.');
    }
}
