<?php

namespace App\Services;

use App\Models\Usuario;
use App\Models\SolicitudVale;
use App\Models\ValeCombustible;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ramsey\Uuid\Uuid;

class AvisosSistema
{
    private const TIPO_SOLICITUD = self::class.':solicitud';
    private const KILOMETRAJE_MENOR = 'KILOMETRAJE MENOR';
    private const CARGA_REPORTADA = 'Nuevo consumo reportado pendiente de verificación';

    /** Proyección de lectura: no reescribe avisos ni estados históricos. */
    public function bandeja(Usuario $usuario, bool $incluirHistorial = false): array
    {
        $notificaciones = $usuario->notifications()->latest()->orderByDesc('id');
        if (!$incluirHistorial) {
            // Un aviso leído más reciente puede ocultar un duplicado anterior del mismo vale.
            $primeroSinLeer = $usuario->notifications()->reorder()->whereNull('read_at')
                ->where('type', '<>', self::TIPO_SOLICITUD)->selectRaw('min(created_at)');
            $notificaciones->where(fn ($q) => $q->whereNull('read_at')->orWhere(
                fn ($q) => $q->where('type', '<>', self::TIPO_SOLICITUD)
                    ->where('created_at', '>=', $primeroSinLeer->getQuery())
            ));
        }
        $notificaciones = $notificaciones->get();
        $referencias = $notificaciones->map(fn ($n) => $this->referencia($n->data));
        $ids = $referencias->pluck('solicitud')->filter()->unique();
        $solicitudes = $ids->isEmpty()
            ? collect()
            : SolicitudVale::with('autorizacion.conductor')->whereKey($ids->all())->get()->keyBy('id');
        $vales = $this->cargarVales($referencias, $solicitudes);
        $historial = $notificaciones->map(function ($n, $indice) use ($usuario, $referencias, $solicitudes, $vales) {
            $referencia = $referencias->get($indice);
            if (isset($n->data['accion_solicitud'])) {
                return $this->presentarGams($n, $usuario, $solicitudes->get($referencia['solicitud']));
            }
            return $this->presentarAnterior($n, $usuario, $referencia, $solicitudes, $vales);
        })->filter()->values();
        // Un solo aviso vigente por solicitud o carga, aunque haya reintentos antiguos.
        $vigentes=$historial->where('vigente',true)->unique('clave')->where('leida',false)->values();
        return [
            'no_leidas' => $vigentes->count(),
            'avisos' => $vigentes->take(5)->all(),
            'avisos_sonoros' => $vigentes->where('sonoro', true)->pluck('id')->all(),
            'historial' => $incluirHistorial ? $historial->all() : [],
        ];
    }

    public function presentar($notificacion,Usuario $usuario): ?array
    {
        $data=$notificacion->data;
        if (isset($data['accion_solicitud'])) {
            $solicitud = SolicitudVale::with('autorizacion.conductor')->find($data['solicitud_id']);
            return $this->presentarGams($notificacion, $usuario, $solicitud);
        }
        $referencia = $this->referencia($data);
        $id = $referencia['solicitud'] ?? null;
        $solicitudes = $id ? SolicitudVale::with('autorizacion.conductor')->whereKey($id)->get()->keyBy('id') : collect();
        $vales = $this->cargarVales(collect([$referencia]), $solicitudes);
        return $this->presentarAnterior($notificacion, $usuario, $referencia, $solicitudes, $vales);
    }

    private function referencia(array $data): array
    {
        if (isset($data['accion_solicitud'])) {
            return ['solicitud' => $data['solicitud_id']];
        }
        if (isset($data['vale_id'])) {
            return ['vale' => (int) $data['vale_id']];
        }
        $url = $data['url'] ?? '';
        if (!str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return [];
        }
        $path = parse_url($url, PHP_URL_PATH) ?: '';
        parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
        if (preg_match('~/(solicitudes-vales|mis-solicitudes)$~', $path)
            && isset($query['solicitud_id']) && ctype_digit((string) $query['solicitud_id'])) {
            return ['solicitud' => (int) $query['solicitud_id'], 'vista' => $query['vista'] ?? null];
        }
        if (preg_match('~/cargas-conductores(?:/(\d+))?$~', $path, $m)) {
            if (isset($m[1])) {
                return ['vale' => (int) $m[1]];
            }
            if (preg_match('/^(GAMS-GAS|GAMS-DIE)-(\d{4})-(\d+)$/', (string) ($query['numero_vale'] ?? ''), $n)) {
                return ['numero' => (int) $n[3], 'serie' => $n[1].':'.(int) $n[2]];
            }
        }
        return [];
    }

    private function cargarVales(Collection $referencias, Collection $solicitudes): Collection
    {
        $ids = $referencias->pluck('vale')->concat(
            $referencias->filter(fn ($r) => !empty($r['vista']))
                ->map(fn ($r) => $solicitudes->get($r['solicitud'])?->vale_id)
        )->filter()->unique()->values();
        $numeros = $referencias->pluck('numero')->filter()->unique()->values();
        if ($ids->isEmpty() && $numeros->isEmpty()) {
            return collect();
        }
        $vales = ValeCombustible::municipales()
            ->where(fn ($q) => $q->whereIntegerInRaw('id', $ids)->orWhereIntegerInRaw('numero_vale', $numeros))
            ->with('solicitudGams.autorizacion.conductor', 'serieCorrelativa')->get();
        return $vales->toBase()->keyBy('id')->union($vales->keyBy(
            fn ($v) => $v->serieCorrelativa?->codigo_serie.':'.$v->serieCorrelativa?->anio.':'.(int) $v->numero_vale
        ));
    }

    private function presentarAnterior($notificacion, Usuario $usuario, array $referencia, Collection $solicitudes, Collection $vales): ?array
    {
        $data = $notificacion->data;
        $tecnico=\App\Support\ActoresSistema::permite($usuario,['TECNICO']);
        $conductor=\App\Support\ActoresSistema::permite($usuario,['CONDUCTOR']);
        $tituloOriginal=$data['titulo']??'';$titulo=null;$destino=null;$clave=null;$vigente=false;
        if(isset($referencia['solicitud'])){
            $s=$solicitudes->get($referencia['solicitud']);if(!$s)return null;
            $personal=$conductor&&(int)$s->conductor?->usuario_id===(int)$usuario->id;
            if($referencia['vista']??null){
                if(!$personal||!$s->vale_id)return null;
                $referencia['vale'] = $s->vale_id;
            }else{
                if(!$tecnico&&!$personal)return null;
                $titulo = $tecnico && $s->estado === 'PENDIENTE'
                    ? 'Nueva solicitud de combustible'
                    : 'Solicitud de combustible · '.$s->estado_etiqueta;
                if ($tecnico && filled($s->datos_conductor['nombre'] ?? null)) {
                    $titulo .= ' · '.$s->datos_conductor['nombre'];
                }
                $destino=route($personal?'conductor.solicitudes':'solicitudes-vales.index',['solicitud_id'=>$s->id],false);
                $clave='solicitud:'.$s->id;$vigente=$tecnico?$s->estado==='PENDIENTE':true;
            }
        }
        if($titulo===null){
            $v = $vales->get($referencia['vale'] ?? (($referencia['serie'] ?? '').':'.($referencia['numero'] ?? '')));
            if (!$v) return null;
            $s=$v->solicitudGams;$personal=$conductor&&$s&&(int)$s->conductor?->usuario_id===(int)$usuario->id;
            if(!$tecnico&&!$personal)return null;
            $numero=$v->numero_vale_formateado;
            $pendiente=$v->estado==='EMITIDO'&&$v->consumo_verificacion==='PENDIENTE';
            $observado=$v->estado==='EMITIDO'&&$v->consumo_verificacion==='OBSERVADO';
            $verificado=$v->estado==='COMPLETADO'&&$v->consumo_verificacion==='VERIFICADO';
            if($tecnico){
                $titulo=($pendiente?'Carga reportada':($observado?'Carga observada':($verificado?'Carga verificada':'Vale '.$v->estado))).': vale '.$numero;
                $vigente=$pendiente;
            }else{
                $asignado=$tituloOriginal==='Vale GAMS asignado';
                $titulo=($pendiente?'Carga reportada':($observado?'Carga observada':($verificado?'Carga verificada':($v->estado==='ANULADO'?'Vale anulado':'Vale asignado')))).': '.$numero;
                $vigente=$asignado?($v->estado==='EMITIDO'&&!$v->consumo_verificacion):(str_contains($tituloOriginal,'observación')?$observado:$verificado);
            }
            $destino=$personal&&$verificado?route('conductor.solicitudes',['vista'=>'consumos','solicitud_id'=>$s->id],false):route('cargas-conductores.show',$v->id,false);
            $clave='carga:'.$v->id;
        }
        if($titulo===null)return null;
        return ['id'=>$notificacion->id,'titulo'=>$titulo,'mensaje'=>'','leida'=>$notificacion->read_at!==null,'fecha'=>$notificacion->created_at?->format('d/m H:i'),'abrir'=>route('notificaciones.abrir',$notificacion->id,false),'destino'=>$destino,'clave'=>$clave,'vigente'=>$vigente,'sonoro'=>true];
    }

    private function presentarGams($notificacion, Usuario $usuario, ?SolicitudVale $solicitud): ?array
    {
        $data = $notificacion->data;
        $accion = $data['accion_solicitud'];
        if (!$solicitud) {
            return null;
        }

        $pendiente = $accion === 'SOLICITAR VALE';
        $kilometraje = $accion === self::KILOMETRAJE_MENOR;
        if ($pendiente || $kilometraje) {
            if (!\App\Support\ActoresSistema::permite($usuario, ['TECNICO']) || !$usuario->can('vales-gams-operar')) {
                return null;
            }
            $destino = route('solicitudes-vales.index', ['solicitud_id' => $solicitud->id], false);
        } else {
            if (!\App\Support\ActoresSistema::permite($usuario, ['CONDUCTOR'])
                || (int) $solicitud->conductor?->usuario_id !== (int) $usuario->id) {
                return null;
            }
            if ($accion === 'ATENDER SOLICITUD' && !$solicitud->vale_id) {
                return null;
            }
            $destino = $accion === 'ATENDER SOLICITUD'
                ? route('cargas-conductores.show', $solicitud->vale_id, false)
                : route('conductor.solicitudes', ['solicitud_id' => $solicitud->id], false);
        }

        return [
            'id' => $notificacion->id,
            'titulo' => $pendiente && $solicitud->estado !== 'PENDIENTE'
                ? 'Solicitud de combustible · '.$solicitud->estado_etiqueta
                : $data['titulo'],
            'categoria' => $kilometraje ? 'kilometraje' : ($pendiente && $solicitud->estado === 'PENDIENTE' ? 'pendiente' : null),
            'mensaje' => $data['mensaje'],
            'leida' => $notificacion->read_at !== null,
            'fecha' => $notificacion->created_at?->setTimezone(SolicitudValeService::ZONA_SOLICITUDES)->format('d/m/Y H:i'),
            'abrir' => route('notificaciones.abrir', $notificacion->id, false),
            'destino' => $destino,
            'clave' => 'solicitud:'.$solicitud->id.':'.$accion,
            'vigente' => !$pendiente || $solicitud->estado === 'PENDIENTE',
            'sonoro' => true,
        ];
    }

    public function emitir(int $usuario, string $evento, string $titulo, string $mensaje, string $url, array $datos = []): void
    {
        if (! Schema::hasTable('notifications')) {
            return;
        }
        if (! Usuario::whereKey($usuario)->where('estado', true)->whereHas('rol', fn ($q) => $q->where('estado', true))->exists()) {
            return;
        }
        DB::table('notifications')->insertOrIgnore([
            'id' => Uuid::uuid5(Uuid::NAMESPACE_URL, 'sigecom|'.$usuario.'|'.$evento)->toString(),
            'type' => isset($datos['accion_solicitud']) ? self::TIPO_SOLICITUD : self::class,
            'notifiable_type' => Usuario::class,
            'notifiable_id' => $usuario,
            'data' => json_encode(compact('titulo', 'mensaje', 'url') + $datos, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function tecnicos(string $evento, string $titulo, string $mensaje, string $url, array $datos = []): void
    {
        // Compatibilidad de las cuentas existentes antes y después del renombrado.
        foreach (Usuario::where('estado', true)->whereHas('rol', fn ($q) => $q->whereRaw('UPPER(TRIM(nombre)) IN (?, ?, ?)', \App\Support\ActoresSistema::ALIASES_TECNICOS)->where('estado', true))->pluck('id') as $id) {
            $this->emitir($id, $evento, $titulo, $mensaje, $url, $datos);
        }
    }

    public function leerSolicitudAtendida(Usuario $usuario, SolicitudVale $solicitud): void
    {
        if (!Schema::hasTable('notifications')) {
            return;
        }

        $usuario->unreadNotifications()->whereIn('type', [self::TIPO_SOLICITUD, self::class])->get()
            ->filter(function ($aviso) use ($solicitud) {
                $data = $aviso->data;
                if ($aviso->type === self::TIPO_SOLICITUD) {
                    return ($data['accion_solicitud'] ?? null) === 'SOLICITAR VALE'
                        && (int) ($data['solicitud_id'] ?? 0) === (int) $solicitud->id;
                }

                $url = parse_url($data['url'] ?? '', PHP_URL_PATH) ?: '';
                return str_ends_with($url, '/solicitudes-vales')
                    && $this->referencia($data) === ['solicitud' => (int) $solicitud->id, 'vista' => null];
            })->markAsRead();
    }

    public function leerCargaAtendida(Usuario $usuario, ValeCombustible $vale): void
    {
        if (!Schema::hasTable('notifications')) {
            return;
        }

        $serie = $vale->serieCorrelativa?->codigo_serie.':'.$vale->serieCorrelativa?->anio;
        $usuario->unreadNotifications()->where('type', self::class)->get()
            ->filter(function ($aviso) use ($vale, $serie) {
                $data = $aviso->data;
                $reportado = isset($data['accion_consumo'])
                    ? $data['accion_consumo'] === 'ENVIAR CONSUMO'
                    : ($data['titulo'] ?? null) === self::CARGA_REPORTADA;
                if (!$reportado) {
                    return false;
                }
                $referencia = $this->referencia($data);
                return $referencia === ['vale' => (int) $vale->id]
                    || $referencia === ['numero' => (int) $vale->numero_vale, 'serie' => $serie];
            })->markAsRead();
    }

    public function gams(SolicitudVale $s, string $accion): void
    {
        $evento = 'GAMS:'.$s->id.':'.$accion;
        $datos = ['solicitud_id' => $s->id, 'accion_solicitud' => $accion];
        if ($accion === 'SOLICITAR VALE') {
            $vehiculo = $s->vehiculo;
            $mensaje = implode(' · ', array_filter([
                $s->datos_conductor['nombre'],
                trim($vehiculo?->codigo.' '.$vehiculo?->placa),
                $s->tipoCombustible?->nombre,
                $s->created_at?->setTimezone(SolicitudValeService::ZONA_SOLICITUDES)->format('d/m/Y H:i'),
            ]));
            $url = route('solicitudes-vales.index', ['solicitud_id' => $s->id], false);
            $this->avisarTecnicosGams($evento, 'Nueva solicitud de vale de combustible', $mensaje, $url, $datos);
            return;
        }

        [$titulo, $mensaje, $url] = match ($accion) {
            'ATENDER SOLICITUD' => [
                'Vale de combustible emitido',
                $s->vale->numero_vale_completo,
                route('cargas-conductores.show', $s->vale_id, false),
            ],
            'APROBAR SOLICITUD' => [
                'Tu solicitud de vale fue aprobada',
                'Solicitud #'.$s->id.' pendiente de emisión.',
                route('conductor.solicitudes', ['solicitud_id' => $s->id], false),
            ],
            'RECHAZAR SOLICITUD' => [
                'Tu solicitud de vale fue rechazada',
                'Solicitud #'.$s->id.'. '.$s->motivo_revision,
                route('conductor.solicitudes', ['solicitud_id' => $s->id], false),
            ],
        };
        $this->emitir($s->conductor->usuario_id, $evento, $titulo, $mensaje, $url, $datos);
    }

    public function kilometrajeMenor(SolicitudVale $solicitud, string $anterior): void
    {
        $mensaje = implode(' · ', [
            'Placa: '.($solicitud->vehiculo?->placa ?: 'Sin placa'),
            $solicitud->datos_conductor['nombre'],
            'Anterior: '.$anterior.' km',
            'Nuevo: '.$solicitud->kilometraje.' km',
            $solicitud->created_at?->setTimezone(SolicitudValeService::ZONA_SOLICITUDES)->format('d/m/Y H:i'),
        ]);
        $url = route('solicitudes-vales.index', ['solicitud_id' => $solicitud->id], false);
        $this->avisarTecnicosGams('GAMS:'.$solicitud->id.':'.self::KILOMETRAJE_MENOR, 'Kilometraje menor al anterior', $mensaje, $url, [
            'solicitud_id' => $solicitud->id,
            'accion_solicitud' => self::KILOMETRAJE_MENOR,
        ]);
    }

    private function avisarTecnicosGams(string $evento, string $titulo, string $mensaje, string $url, array $datos): void
    {
        $tecnicos = Usuario::with('rol')->where('estado', true)
            ->whereHas('rol', fn ($consulta) => $consulta->whereRaw('UPPER(TRIM(nombre)) IN (?, ?, ?)', \App\Support\ActoresSistema::ALIASES_TECNICOS)->where('estado', true))
            ->get();

        foreach ($tecnicos as $tecnico) {
            if ($tecnico->can('vales-gams-operar')) {
                $this->emitir($tecnico->id, $evento, $titulo, $mensaje, $url, $datos);
            }
        }
    }

    public function consumo(\App\Models\ValeCombustible $vale, string $accion, int $auditoria): void
    {
        if (!Schema::hasTable('solicitudes_vales') || !Schema::hasTable('notifications')) return;
        $solicitud = \App\Models\SolicitudVale::where('vale_id', $vale->id)->with('autorizacion.conductor')->first();
        if (!$solicitud || !$vale->esMunicipal()) return;
        $evento = 'GAMS:CONSUMO:'.$vale->id.':'.$auditoria;
        $url = route('cargas-conductores.show', $vale->id, false);
        if ($accion === 'ENVIAR CONSUMO') {
            $url=route('cargas-conductores.index',['numero_vale'=>$vale->numero_vale_completo,'estado'=>'TODOS'],false);
            $this->tecnicos($evento, self::CARGA_REPORTADA, 'Vale '.$vale->numero_vale_completo.'. Compare los datos con la factura física.', $url, [
                'vale_id' => $vale->id,
                'accion_consumo' => $accion,
            ]);
        } else {
            if($accion==='VERIFICAR CONSUMO')$url=route('conductor.solicitudes',['vista'=>'consumos','solicitud_id'=>$solicitud->id],false);
            $titulo = $accion === 'OBSERVAR CONSUMO' ? 'Tu reporte de combustible tiene una observación' : 'Tu consumo de combustible fue verificado';
            $detalle = $vale->consumo_observacion ?? ($accion === 'OBSERVAR CONSUMO' ? 'Consumo observado. Debe corregirse antes de verificarlo.' : 'Consumo COMPLETADO.');
            $this->emitir($solicitud->conductor->usuario_id, $evento, $titulo, 'Vale '.$vale->numero_vale_completo.'. '.$detalle, $url);
        }
    }

}
