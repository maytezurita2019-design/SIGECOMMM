<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\Conductor;
use App\Models\ConductorVehiculo;
use App\Models\SolicitudVale;
use App\Models\Vehiculo;
use App\Support\ActoresSistema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class SolicitudValeService
{
    public const ZONA_SOLICITUDES='America/La_Paz';
    private const DIAS_PERMITIDOS = [1, 4];
    public const MENSAJE_DIAS = 'Las solicitudes de combustible únicamente se permiten los lunes y jueves';
    public const MENSAJE_PENDIENTE = 'Ya tienes una solicitud de combustible pendiente de revisión.';
    public const MENSAJE_APROBADA = 'Ya tienes una solicitud aprobada pendiente de emisión del vale.';
    public const MENSAJE_VALE_ACTIVO = 'Ya tienes un vale activo. Debe finalizar el registro y la verificación de su consumo antes de solicitar otro.';

    /** Día civil de Bolivia, independiente del reloj/zona horaria del navegador. */
    public function disponibilidadSolicitud(int $conductor): array
    {
        $ahora=\Carbon\CarbonImmutable::now(self::ZONA_SOLICITUDES);
        $restringirDias=config('solicitudes_vales.restringir_dias', true);
        $proximo=$ahora->startOfDay()->addDay();
        while($restringirDias && !in_array($proximo->dayOfWeekIso,self::DIAS_PERMITIDOS,true))$proximo=$proximo->addDay();
        $dia=$proximo->locale('es')->dayName;
        $base=['fecha'=>$ahora->toDateString(),'proxima_fecha'=>$proximo->toDateString(),'proximo_dia'=>$dia];
        if($restringirDias && !in_array($ahora->dayOfWeekIso,self::DIAS_PERMITIDOS,true))return array_merge($base,['permitida'=>false,'mensaje'=>self::MENSAJE_DIAS.' Próximo día permitido: '.$proximo->format('d/m/Y').'.']);
        $activa = SolicitudVale::delConductor($conductor)
            ->where(fn ($q) => $q->where('estado', 'PENDIENTE')
                ->orWhere(fn ($q) => $q->where('estado', 'APROBADA')->whereNull('vale_id'))
                ->orWhereHas('vale', fn ($vale) => $vale->where('estado', 'EMITIDO'))
                ->orWhere(fn ($q) => $q
                    ->whereHas('vale', fn ($vale) => $vale->where('estado', 'COMPLETADO'))
                    ->whereDoesntHave('vale', fn ($vale) => $vale->cargaVerificada())))
            ->orderByDesc('id')->first(['estado', 'vale_id']);

        $mensaje = match (true) {
            $activa === null => '',
            $activa->estado === 'PENDIENTE' => self::MENSAJE_PENDIENTE,
            $activa->vale_id === null => self::MENSAJE_APROBADA,
            default => self::MENSAJE_VALE_ACTIVO,
        };
        return $base + ['permitida' => $activa === null, 'mensaje' => $mensaje];
    }

    public function solicitar(int $conductor, array $data): SolicitudVale
    {
        abort_if(auth()->user()?->esPolicia(), 403, 'Las cuentas policiales no tienen acceso a solicitudes digitales.');
        abort_unless(ActoresSistema::permite(auth()->user(), ['CONDUCTOR']) && (int) auth()->user()->conductor?->id === $conductor, 403);

        Validator::make($data, ['kilometraje' => Vehiculo::REGLAS_KILOMETRAJE], [
            'kilometraje.regex' => Vehiculo::MENSAJE_KILOMETRAJE,
        ])->validate();

        return DB::transaction(function () use ($conductor, $data) {
            $c = Conductor::with('usuario')->lockForUpdate()->findOrFail($conductor);
            abort_unless((int) $c->usuario_id === (int) auth()->id() && $c->estado_cuenta, 403);
            $tipo=\App\Models\TipoCombustible::whereKey($data['tipo_combustible_id'])->where('estado',true)->first();
            if(!$tipo){
                throw \Illuminate\Validation\ValidationException::withMessages(['tipo_combustible_id'=>'Seleccione un tipo de vale activo.']);
            }
            $nombreTipo=mb_strtoupper($tipo->nombre,'UTF-8');
            if(!str_contains($nombreTipo,'GASOLINA') && !str_contains($nombreTipo,'DIESEL') && !str_contains($nombreTipo,'DIÉSEL')){
                throw \Illuminate\Validation\ValidationException::withMessages(['tipo_combustible_id'=>'Seleccione vale de gasolina o diésel.']);
            }
            // El bloqueo del conductor serializa también los reintentos concurrentes.
            // La clave de reintento y su huella se almacenan como valores escalares.
            $operacion=$data['operacion_id']??null;
            $huella=hash('sha256',json_encode([(int)$data['autorizacion_id'],(int)$data['tipo_combustible_id'],$data['kilometraje']],JSON_THROW_ON_ERROR));
            if($operacion){
                $previa=SolicitudVale::delConductor($c->id)->where('operacion_id',$operacion)->first();
                if($previa){
                    abort_unless(hash_equals((string)($previa->operacion_huella??''),$huella),409,'Esta operación ya fue utilizada con otros datos. Abre una nueva solicitud.');
                    return $previa;
                }
            }
            // Bajo el bloqueo del conductor: dos peticiones no pueden crear
            // solicitudes activas distintas para el mismo conductor.
            $disponibilidad=$this->disponibilidadSolicitud($c->id);
            if(!$disponibilidad['permitida'])throw \Illuminate\Validation\ValidationException::withMessages(['solicitud'=>$disponibilidad['mensaje']]);
            $a = ConductorVehiculo::with('vehiculo.unidad')->where('conductor_id', $c->id)->whereNull('hasta')->where('desde', '<=', now())->whereHas('vehiculo', fn ($v) => $v->where('estado', true))->lockForUpdate()->findOrFail($data['autorizacion_id']);
            Vehiculo::lockForUpdate()->findOrFail($a->vehiculo_id);
            $kilometrajeAnterior = $this->kilometrajeAnteriorSiDisminuye($a->vehiculo_id, $data['kilometraje']);
            $s = SolicitudVale::create(['autorizacion_id' => $a->id, 'tipo_combustible_id' => (int)$data['tipo_combustible_id'], 'datos_conductor' => ['nombre' => $c->usuario->name, 'ci' => $c->ci, 'cargo' => $c->cargo, 'unidad_id' => $a->vehiculo->unidad_id, 'unidad' => $a->vehiculo->unidad?->nombre], 'motivo' => 'Solicitud de vale GAMS', 'observaciones' => null, 'estado' => 'PENDIENTE']);
            $s->kilometraje=$data['kilometraje'];
            $s->save();
            if($operacion){
                $s->datos_conductor=array_merge($s->datos_conductor,['_operacion_id'=>$operacion,'_operacion_huella'=>$huella]);
                $s->save();
            }
            $this->auditar($s, 'SOLICITAR VALE');
            if ($kilometrajeAnterior !== null) {
                DB::afterCommit(fn () => app(AvisosSistema::class)->kilometrajeMenor($s, $kilometrajeAnterior));
            }

            return $s;
        }, 3);
    }

    private function kilometrajeAnteriorSiDisminuye(int $vehiculo, string $nuevo): ?string
    {
        if (!preg_match(Vehiculo::FORMATO_KILOMETRAJE, $nuevo)) {
            return null;
        }

        $solicitudes = SolicitudVale::whereHas('autorizacion', fn ($consulta) => $consulta->where('vehiculo_id', $vehiculo));
        $vales = \App\Models\ValeCombustible::where('vehiculo_id', $vehiculo);
        $ultimo = collect([$solicitudes, $vales])->map(fn ($consulta) => $consulta
            ->whereNotNull('kilometraje')->whereNotNull('created_at')
            ->latest('created_at')->orderByDesc('id')->lazy(100)
            ->first(fn ($registro) => preg_match(Vehiculo::FORMATO_KILOMETRAJE, (string) $registro->kilometraje)))
            ->filter()->sortByDesc('created_at')->first();

        if ($ultimo === null) {
            return null;
        }

        return \Brick\Math\BigInteger::of($nuevo)->isLessThan($ultimo->kilometraje) ? $ultimo->kilometraje : null;
    }

    public function revisar(int $id, bool $aprobar, ?string $motivo): void
    {
        ActoresSistema::exigirOperacion();
        DB::transaction(function () use ($id, $aprobar, $motivo) {
            $s = SolicitudVale::lockForUpdate()->findOrFail($id);
            abort_unless($s->estado === 'PENDIENTE', 409, 'La solicitud ya fue revisada.');
            abort_if($s->conductor->usuario_id === auth()->id(), 403, 'No puede aprobar su propia solicitud.');
            $s->update(['estado' => $aprobar ? 'APROBADA' : 'RECHAZADA', 'revisado_por' => auth()->id(), 'revisado_en' => now(), 'motivo_revision' => $aprobar ? null : $motivo]);
            $this->auditar($s, $aprobar ? 'APROBAR SOLICITUD' : 'RECHAZAR SOLICITUD');
        }, 3);
    }

    public function paraEmitir(array $datos): SolicitudVale
    {
        abort_unless(auth()->user()?->can('vales-gams-operar'), 403);
        abort_unless(Schema::hasTable('solicitudes_vales'), 503, 'La emisión vinculada a solicitudes está pendiente de habilitación.');
        request()->validate(['solicitud_id' => 'required|integer']);
        $s = SolicitudVale::with('autorizacion')->lockForUpdate()->findOrFail(request('solicitud_id'));
        if ($impedimento = $s->impedimentoEmision()) {
            throw new \App\Exceptions\SolicitudNoEmitible($impedimento);
        }
        $c = Conductor::lockForUpdate()->findOrFail($s->conductor_id);
        abort_unless($c->estado_cuenta, 409, 'Conductor inactivo.');
        abort_unless(ConductorVehiculo::whereKey($s->autorizacion_id)->where('desde','<=',now())->whereNull('hasta')->lockForUpdate()->first(), 409, 'La autorización del vehículo fue cerrada o no corresponde a la solicitud.');
        abort_if(isset($datos['vehiculo_id']) && (int) $s->vehiculo_id !== (int) $datos['vehiculo_id'],
            422, 'El vehículo emitido debe coincidir con la solicitud aprobada.');
        abort_if(isset($datos['tipo_combustible_id']) && (int) $s->tipo_combustible_id !== (int) $datos['tipo_combustible_id'],
            422, 'El tipo de combustible emitido debe coincidir con la solicitud aprobada.');

        return $s;
    }

    public function auditar(SolicitudVale $s, string $accion): void
    {
        Auditoria::create(['usuario_id' => auth()->id(), 'accion' => $accion, 'tabla' => 'solicitudes_vales', 'registro_id' => $s->id, 'datos_nuevos' => ['estado' => $s->estado, 'vale_id' => $s->vale_id], 'ip' => request()->ip(), 'descripcion' => $accion]);
        $avisos = app(AvisosSistema::class);
        if ($accion !== 'SOLICITAR VALE') {
            $avisos->leerSolicitudAtendida(auth()->user(), $s);
        }
        DB::afterCommit(fn () => $avisos->gams($s, $accion));
    }
}
