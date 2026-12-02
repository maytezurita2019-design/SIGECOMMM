<?php
namespace App\Http\Controllers;
use App\Models\{Conductor, SolicitudVale, ValeCombustible};
use App\Services\RevisionConsumoVale;
use Illuminate\Support\Facades\Validator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Schema, Storage};
use Illuminate\Support\Str;
class CargaConductorController extends Controller
{
    private function acceso(Request $r,ValeCombustible $vale): void
    {
        abort_unless(Schema::hasTable('solicitudes_vales'),503,'Cargas de conductores pendientes de habilitación.');
        abort_unless(\App\Support\ActoresSistema::permite($r->user(),\App\Support\ActoresSistema::CARGAS_GAMS),403);
        abort_unless($vale->esMunicipal(),404);
        if ($r->user()->esConductor()) {
            abort_unless($r->user()->conductor?->estado_cuenta,403);
            abort_unless(SolicitudVale::where('vale_id',$vale->id)->delConductor($r->user()->conductor->id)->where('estado','ATENDIDA')->exists(),404);
        }
    }
    public static function reglasFiltros(): array
    {
        return [
            'combustible' => 'nullable|in:GAMS-GAS,GAMS-DIE',
            'buscar' => 'nullable|string|max:150',
            'numero_vale' => ['nullable', 'string', 'max:50', 'regex:/^(?:(?:GAMS-GAS|GAMS-DIE)-\d{4}-)?\d{1,15}$/'],
            'estado' => 'nullable|in:SIN_REPORTE,REPORTADO,PENDIENTE,VERIFICADO,OBSERVADO,COMPLETADO,ANULADO,TODOS',
            'estado_vale' => 'nullable|in:EMITIDO,COMPLETADO,ANULADO,REPORTADO',
            'mes' => 'nullable|integer|between:1,12', 'anio' => 'nullable|integer|digits:4|between:1000,9999',
            'fecha_desde' => 'nullable|required_with:fecha_hasta|date_format:Y-m-d',
            'fecha_hasta' => 'nullable|required_with:fecha_desde|date_format:Y-m-d|after_or_equal:fecha_desde',
            'vehiculo_id' => 'nullable|integer', 'vehiculo' => 'nullable|string|max:100',
            'conductor' => 'nullable|string|max:200', 'factura' => 'nullable|string|max:50',
            'conductor_id' => 'nullable|integer|min:1',
            'por_pagina' => 'nullable|integer|in:10,30,50,100', 'page' => 'nullable|integer|min:1',
        ];
    }

    public static function contextoConsulta(Request $request): array
    {
        $entrada = $request->routeIs('cargas-conductores.index')
            ? $request->query()
            : $request->input('consulta', []);
        if (!is_array($entrada)) {
            return [];
        }

        $validacion = Validator::make($entrada, self::reglasFiltros());
        if ($validacion->fails()) {
            return [];
        }

        $filtros = array_filter($validacion->validated(), fn ($valor) => $valor !== null && $valor !== '');
        return $filtros ? ['consulta' => $filtros] : [];
    }

    private function navegacionDetalle(Request $request): array
    {
        $contexto = self::contextoConsulta($request);

        return [
            'contexto' => $contexto,
            'volverCargas' => route('cargas-conductores.index', $contexto['consulta'] ?? []),
        ];
    }

    public function index(Request $r)
    {
        abort_unless(\App\Support\ActoresSistema::permite($r->user(),\App\Support\ActoresSistema::CONSULTA_GAMS),403);
        abort_unless(Schema::hasColumn((new ValeCombustible())->tablaConsumo(),'consumo_reportado_por'),503,'Cargas pendientes de habilitación.');
        $filtros = $r->validate([
            ...self::reglasFiltros(),
            'vehiculo_id' => 'nullable|integer|exists:vehiculos,id',
            'conductor_id' => 'nullable|integer|exists:conductores,id',
        ]);
        $filtros = array_filter($filtros, fn ($valor) => $valor !== null && $valor !== '');
        $porPagina = min(30, (int) ($filtros['por_pagina'] ?? 10));
        $pagina = null;
        if ((int) ($filtros['por_pagina'] ?? 10) > 30) {
            $filtros['por_pagina'] = $porPagina;
            unset($filtros['page']);
            $pagina = 1;
        }
        $base=ValeCombustible::municipales()->whereIn('estado',['EMITIDO','COMPLETADO','ANULADO']);
        $consulta=(clone $base)->with(['vehiculo','serieCorrelativa','tipoCombustible','solicitudGams']);
        if (isset($filtros['fecha_desde'], $filtros['fecha_hasta'])) {
            $consulta->whereDate('fecha_carga', '>=', $filtros['fecha_desde'])
                ->whereDate('fecha_carga', '<=', $filtros['fecha_hasta']);
            unset($filtros['anio'], $filtros['mes']);
        } else {
            if (isset($filtros['anio'])) $consulta->whereYear('fecha_carga', (int) $filtros['anio']);
            if (isset($filtros['mes'])) $consulta->whereMonth('fecha_carga', (int) $filtros['mes']);
        }
        $claveNombre = fn (Conductor $conductor) => Str::lower(Str::ascii($conductor->nombre_visible));
        $conductores = Conductor::municipales()->with('usuario:id,nombre,apellido,estado')->get()->sortBy($claveNombre);
        if (isset($filtros['conductor_id'])) {
            $conductorId = (int) $filtros['conductor_id'];
            $ci = $conductores->find($conductorId)?->ci;
            $consulta->where(function ($q) use ($conductorId, $ci) {
                $q->whereHas('solicitudGams', fn ($solicitud) => $solicitud->delConductor($conductorId));
                if (filled($ci)) {
                    // Los vales anteriores al vínculo con una autorización conservan el CI de emisión.
                    $q->orWhere(fn ($historico) => $historico->whereDoesntHave('solicitudGams.autorizacion')
                        ->where('conductor_ci', $ci));
                }
            });
            unset($filtros['conductor']);
        } elseif (isset($filtros['conductor'])) {
            $consulta->where('conductor_nombre', $filtros['conductor']);
        }
        $contexto = ['consulta' => $filtros];
        if($r->filled('vehiculo_id')) $consulta->where('vehiculo_id',(int)$r->vehiculo_id);
        if($r->filled('combustible')) $consulta->whereHas('serieCorrelativa',fn($q)=>$q->where('codigo_serie',$r->combustible));
        if($r->filled('vehiculo')) $consulta->whereHas('vehiculo',fn($q)=>$q->where('placa','like','%'.$r->vehiculo.'%')->orWhere('codigo','like','%'.$r->vehiculo.'%'));
        if($r->filled('factura')) $consulta->where('numero_factura','like','%'.$r->factura.'%');
        if ($r->filled('buscar')) {
            $buscar = '%'.$r->buscar.'%';
            $numero = 'CAST(vales_proyectados.numero_vale AS TEXT)';
            $anchoVisible = "CASE WHEN series_correlativas.codigo_serie = 'GAMS-DIE' THEN 7 ELSE 6 END";
            $ancho = "COALESCE(series_correlativas.relleno, $anchoVisible)";
            $completo = "series_correlativas.codigo_serie || '-' || CAST(series_correlativas.anio AS TEXT) || '-' || "
                ."CASE WHEN LENGTH($numero) < $ancho THEN SUBSTR('000000000000000', 1, $ancho - LENGTH($numero)) ELSE '' END || $numero";
            $visible = "REPLACE(series_correlativas.codigo_serie, '-', '_') || '-' || "
                ."CASE WHEN LENGTH($numero) < ($anchoVisible) THEN SUBSTR('0000000', 1, ($anchoVisible) - LENGTH($numero)) ELSE '' END || $numero";

            $consulta->where(function ($q) use ($buscar, $completo, $visible) {
                $q->whereRaw('CAST(numero_vale AS TEXT) LIKE ?', [$buscar])
                    ->orWhereHas('serieCorrelativa', fn ($serie) => $serie->whereRaw(
                        "(LOWER(($completo)) LIKE ? OR LOWER(($visible)) LIKE ?)",
                        [mb_strtolower($buscar), mb_strtolower($buscar)]
                    ))
                    ->orWhere('numero_factura', 'like', $buscar)
                    ->orWhereHas('vehiculo', fn ($vehiculo) => $vehiculo->where('codigo', 'like', $buscar)->orWhere('placa', 'like', $buscar));
            });
        }
        if($r->filled('numero_vale')) {
            $numero=$r->numero_vale;
            if(preg_match('/^(GAMS-GAS|GAMS-DIE)-(\d{4})-(\d+)$/',$numero,$partes)) {
                $consulta->whereHas('serieCorrelativa',fn($q)=>$q->where('codigo_serie',$partes[1])->where('anio',(int)$partes[2]));
                $numero=$partes[3];
            }
            $consulta->where('numero_vale',(int)$numero);
        }
        $nombres = $conductores->countBy($claveNombre);
        $conductoresFiltro = $conductores->mapWithKeys(function (Conductor $conductor) use ($nombres, $claveNombre) {
            $nombre = $conductor->nombre_visible;
            if ($nombres[$claveNombre($conductor)] > 1) {
                $nombre .= filled($conductor->ci) ? ' · CI '.$conductor->ci : ' · ID '.$conductor->id;
            }
            if ($conductor->estado_cuenta === false) {
                $nombre .= ' · Inactivo';
            }

            return [$conductor->id => $nombre];
        });
        $estado=$r->input('estado') ?: 'TODOS';
        $reportados=(clone $base)->conReporteCarga()->select('id');
        $verificados=(clone $base)->cargaVerificada()->select('id');
        if($estado==='SIN_REPORTE')$consulta->whereNotIn('id',$reportados);
        elseif(in_array($estado,['PENDIENTE','REPORTADO','OBSERVADO'],true))$consulta->where('estado', '<>', 'ANULADO')->whereIn('id',$reportados)->whereNotIn('id',$verificados);
        elseif(in_array($estado,['VERIFICADO','COMPLETADO'],true))$consulta->cargaVerificada();
        elseif($estado==='ANULADO')$consulta->where('estado','ANULADO');
        if ($r->estado_vale === 'REPORTADO') {
            $consulta->where('estado', 'EMITIDO')->where('consumo_verificacion', 'PENDIENTE');
        } elseif ($r->filled('estado_vale')) {
            $consulta->where('estado', $r->estado_vale);
        }
        $totalFiltrado = (clone $consulta)->where('estado', '<>', 'ANULADO')->sum('total');
        $vales=$consulta->orderByDesc('fecha')->orderByDesc('id')->paginate($porPagina, ['*'], 'page', $pagina)
            ->appends($contexto['consulta']);
        return view('conductores.cargas-gestion',compact('vales','conductoresFiltro','totalFiltrado','contexto'));
    }
    public function show(Request $r,ValeCombustible $vale)
    {
        $this->acceso($r,$vale);
        $vale->load(['vehiculo','tipoCombustible','serieCorrelativa']);
        if (!$r->user()->esConductor()) {
            $vale->load(['solicitudGams', 'revisorConsumo']);
            return view('conductores.carga-detalle', ['valeCombustible' => $vale] + $this->navegacionDetalle($r));
        }
        $solicitud=SolicitudVale::where('vale_id',$vale->id)->first();
        return view('conductores.carga',compact('vale','solicitud'));
    }
    public function edit(Request $r, ValeCombustible $vale)
    {
        $this->acceso($r,$vale);
        abort_unless($r->user()->can('vales-gams-operar'),403);
        abort_unless($vale->cargaPendienteDeVerificacion(),409,'Esta carga ya fue verificada o no admite cambios.');
        abort_unless($vale->tieneReporteCarga(),409,'El conductor todavía no ha reportado esta carga.');
        return view('conductores.carga-editar', compact('vale') + $this->navegacionDetalle($r));
    }

    public function update(Request $r, ValeCombustible $vale, RevisionConsumoVale $service)
    {
        $this->acceso($r,$vale);
        abort_unless($r->user()->can('vales-gams-operar'),403);
        $carga = $service->corregirCarga($vale->id,$r->only(['numero_factura','fecha_carga','cantidad_litros','precio_unitario','total_factura','kilometraje','motivo_correccion','version_carga']));
        return redirect()->route('cargas-conductores.index', self::contextoConsulta($r)['consulta'] ?? [])
            ->with('success','Carga actualizada. Pendiente de verificación.')
            ->with('advertencia_capacidad', $service->advertenciaCapacidad($carga));
    }
    public function registrarPorExcepcion(Request $r, ValeCombustible $vale, RevisionConsumoVale $service)
    {
        $this->acceso($r, $vale);
        $carga = $service->registrarPorExcepcion($vale->id, $r->only(['fecha_carga', 'cantidad_litros', 'numero_factura', 'justificacion']));

        return redirect()->route('cargas-conductores.show', ['vale' => $vale, ...self::contextoConsulta($r)])
            ->with('success', 'Carga registrada por excepción. Está pendiente de verificación.')
            ->with('advertencia_capacidad', $service->advertenciaCapacidad($carga));
    }

    public function precio(Request $r, ValeCombustible $vale, RevisionConsumoVale $service)
    {
        abort_unless($r->user()->esConductor(), 403);
        $this->acceso($r, $vale);
        abort_unless($vale->estado === 'EMITIDO' && in_array($vale->consumo_verificacion, [null, 'OBSERVADO'], true), 409);
        $data = $r->validate(['fecha_carga' => 'required|date_format:Y-m-d']);

        return response()->json([
            'precio_unitario' => $service->precioCargaConductor($vale, $data['fecha_carga']),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $r,ValeCombustible $vale,RevisionConsumoVale $service)
    {
        abort_unless(\App\Support\ActoresSistema::permite($r->user(),['CONDUCTOR']),403);
        $this->acceso($r,$vale);
        if (is_string($r->input('cantidad_litros'))) {
            $r->merge(['cantidad_litros' => str_replace(',', '.', $r->input('cantidad_litros'))]);
        }
        $r->validate(['comprobante'=>'prohibited'], [
            'comprobante.prohibited' => 'El reporte de carga no admite archivos adjuntos.',
        ]);
        $carga = $service->enviarDesdeConductor($vale->id, $r->only(['fecha_carga', 'cantidad_litros', 'numero_factura']), $r->user()->id);
        return back()->with('success','Carga enviada. Está pendiente de verificación del Técnico.')
            ->with('advertencia_capacidad', $service->advertenciaCapacidad($carga));
    }
    public function imprimirComprobante(Request $r, ValeCombustible $vale)
    {
        abort_unless(\App\Support\ActoresSistema::permite($r->user(), \App\Support\ActoresSistema::CONSULTA_GAMS), 403);
        $this->acceso($r, $vale);
        abort_unless($vale->tieneReporteCarga(), 404);
        $vale->load(['vehiculo', 'tipoCombustible', 'serieCorrelativa', 'solicitudGams']);

        return response()->view('conductores.carga-comprobante', compact('vale'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function comprobante(Request $r,ValeCombustible $vale)
    {
        $this->acceso($r,$vale);
        abort_unless($vale->comprobante_consumo && Storage::disk('local')->exists($vale->comprobante_consumo),404);
        return Storage::disk('local')->download($vale->comprobante_consumo,'comprobante.'.pathinfo($vale->comprobante_consumo,PATHINFO_EXTENSION),['X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store','Content-Security-Policy'=>"sandbox"]);
    }
}
