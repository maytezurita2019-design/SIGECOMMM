<?php

namespace App\Services;

use App\Models\{Auditoria, EstacionServicio, NumeracionVale, ValeCombustible};
use App\Models\PrecioCombustible;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Operaciones internas. El acceso del conductor deberá autorizarse antes de llamarlas. */
class RevisionConsumoVale
{
    public const LITROS_CONDUCTOR = 'regex:/^\d{1,8}(?:\.\d{1,3})?$/D';

    public function advertenciaCapacidad(ValeCombustible $vale): ?string
    {
        $capacidad = $vale->vehiculo?->capacidad_tanque_litros;
        if ($capacidad === null) {
            return 'No hay una capacidad del tanque registrada para este vehículo.';
        }

        $litros = BigDecimal::of((string) $vale->cantidad_litros)->stripTrailingZeros();
        if (!$litros->isGreaterThan($capacidad)) {
            return null;
        }

        $capacidad = BigDecimal::of($capacidad)->stripTrailingZeros();
        $cantidad = str_replace('.', ',', (string) $litros);
        $referencia = str_replace('.', ',', (string) $capacidad);

        return "Advertencia: los {$cantidad} litros reportados superan la capacidad registrada del tanque ({$referencia} litros). Verifique la cantidad ingresada.";
    }

    public function precioCargaConductor(ValeCombustible $vale, string $fecha): string
    {
        return PrecioCombustible::precioHistorico($vale->tipo_combustible_id, $fecha)->precio_unitario;
    }

    public function precioAplicado(ValeCombustible $vale, int $tipoCombustibleId, ?string $fecha): string
    {
        if ((int) $vale->tipo_combustible_id === $tipoCombustibleId
            && $fecha === $vale->fecha_carga?->toDateString()
            && $vale->precio_unitario !== null) {
            return $vale->precio_unitario;
        }

        if ($fecha === null) {
            throw ValidationException::withMessages(['fecha_carga' => 'Indique la fecha de carga para determinar el precio.']);
        }

        return PrecioCombustible::precioHistorico($tipoCombustibleId, $fecha)->precio_unitario;
    }

    public static function total(string $litros, string $precio): string
    {
        $total = BigDecimal::of($litros)->multipliedBy($precio)->toScale(2, RoundingMode::HALF_UP);
        if ($total->isGreaterThan('999999999999.99')) {
            throw ValidationException::withMessages(['cantidad_litros' => 'El total supera el máximo permitido.']);
        }
        return (string) $total;
    }

    public function enviar(int $id, array $entrada): ValeCombustible
    {
        return $this->guardarEnvio($id,$entrada);
    }

    public function enviarDesdeConductor(int $id,array $entrada,int $usuario): ValeCombustible
    {
        abort_unless(\App\Support\ActoresSistema::permite(auth()->user(), ['CONDUCTOR']) && (int) auth()->id() === $usuario, 403);
        unset($entrada['precio_unitario'],$entrada['total'],$entrada['total_factura'],$entrada['kilometraje']);
        return $this->guardarEnvio($id,$entrada,$usuario);
    }

    public function corregirCarga(int $id, array $entrada): ValeCombustible
    {
        abort_unless(auth()->user()?->can('vales-gams-operar'), 403);
        Validator::make($entrada,['motivo_correccion'=>'required|string|max:1000|regex:/\S/u','version_carga'=>'required|string|size:64'])->validate();
        return $this->guardarEnvio($id, $entrada, null, true);
    }

    public function registrarPorExcepcion(int $id, array $entrada): ValeCombustible
    {
        abort_unless(auth()->user()?->can('vales-gams-operar'), 403);
        $datos = Validator::make($entrada, [
            'justificacion' => ['required', 'string', 'max:1000', 'regex:/\S/u'],
        ])->validate();

        return $this->guardarEnvio($id, $entrada, justificacion: trim($datos['justificacion']));
    }

    private function guardarEnvio(int $id,array $entrada,?int $actor=null,bool $correccion=false, ?string $justificacion = null): ValeCombustible
    {
        if (is_string($entrada['numero_factura'] ?? null)) {
            $entrada['numero_factura'] = trim($entrada['numero_factura']);
        }
        $datos = Validator::make($entrada, [
            'numero_factura' => ['required', 'string', 'max:50', 'regex:/\S/u'],
            'fecha_carga' => ['bail', 'required', 'date_format:Y-m-d', 'before_or_equal:'.today(config('app.timezone'))->toDateString()],
            'cantidad_litros' => ['required', 'numeric', 'gt:0', $actor !== null || $justificacion !== null
                ? self::LITROS_CONDUCTOR : 'regex:/^\d{1,8}(?:\.\d{1,13})?$/'],
            'precio_unitario' => $correccion ? ['prohibited'] : ['exclude'],
            'total_factura' => ['nullable', 'numeric', 'gt:0', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/'],
            'kilometraje' => ['sometimes','nullable','string','max:50'],
        ], [
            'fecha_carga.required' => 'Indique la fecha real de carga.',
            'fecha_carga.date_format' => 'Ingrese una fecha de carga válida en formato AAAA-MM-DD.',
            'fecha_carga.before_or_equal' => 'La fecha de carga no puede ser posterior a hoy.',
            'cantidad_litros.regex' => $actor !== null || $justificacion !== null
                ? 'Ingresa una cantidad con hasta tres decimales.'
                : 'Ingresa una cantidad válida con hasta trece decimales.',
            'precio_unitario.prohibited' => 'El precio unitario se determina automáticamente.',
        ])->validate();

        return DB::transaction(function () use ($id, $datos, $actor, $correccion, $entrada, $justificacion) {
            $vale = ValeCombustible::buscarParaActualizar($id);
            $antes=$vale->only(['consumo_verificacion','numero_factura','fecha_carga','cantidad_litros','precio_unitario','total','total_factura','kilometraje']);
            if($correccion && !hash_equals($vale->versionCarga(),$entrada['version_carga']))throw ValidationException::withMessages(['carga'=>'La carga cambió desde que abriste el formulario. Vuelve a abrir Editar para revisar los datos actuales.']);
            if ($actor !== null) {
                abort_unless(\App\Models\SolicitudVale::where('vale_id',$id)->where('estado','ATENDIDA')->whereHas('autorizacion.conductor.usuario',fn($q)=>$q->whereKey($actor)->where('estado',true))->exists(),403,'Este vale no está asignado a su cuenta.');
            }
            if ($correccion) {
                $vale->exigirMunicipal();
                abort_unless($vale->cargaPendienteDeVerificacion(), 409, 'La carga ya fue verificada o el vale no admite cambios.');
                abort_unless($vale->tieneReporteCarga(),409,'El conductor todavía no ha reportado esta carga.');
            } else {
                $this->exigirEmisionGams($vale);
                abort_unless(in_array($vale->consumo_verificacion, [null, 'OBSERVADO'], true), 409, 'El consumo ya fue enviado.');
                if ($justificacion !== null) {
                    abort_if($vale->tieneReporteCarga(), 409, 'El vale ya tiene un consumo registrado.');
                }
            }
            $vale->load(['vehiculo', 'tipoCombustible', 'serieCorrelativa']);
            abort_unless($vale->vehiculo && $vale->tipoCombustible && $vale->serieCorrelativa, 409, 'El vale requiere completar sus datos institucionales.');
            abort_unless($vale->serieCorrelativa->codigo_serie === NumeracionVale::codigoSerie(null, 'GAMS', $vale->tipoCombustible->nombre), 409, 'El combustible no corresponde al vale.');
            if ($vale->fecha && $datos['fecha_carga'] < $vale->fecha->toDateString()) {
                throw ValidationException::withMessages(['fecha_carga' => 'La carga no puede ser anterior a la emisión.']);
            }
            $datos['precio_unitario'] = $actor === null
                ? $this->precioAplicado($vale, $vale->tipo_combustible_id, $datos['fecha_carga'])
                : $this->precioCargaConductor($vale, $datos['fecha_carga']);
            if ($correccion) {
                $datos += ['total_factura' => $vale->total_factura];
            }
            // Serializa facturas de la misma estación, incluso cuando pertenecen a vales distintos.
            abort_unless($vale->estacion_servicio_id, 409, 'El Técnico debe asignar la estación antes de habilitar el envío.');
            EstacionServicio::whereKey($vale->estacion_servicio_id)->lockForUpdate()->firstOrFail();
            if (!empty($datos['numero_factura']) && ValeCombustible::where('estacion_servicio_id', $vale->estacion_servicio_id)
                ->where('id', '<>', $vale->id)->where('estado', '<>', 'ANULADO')
                ->whereRaw('LOWER(TRIM(numero_factura)) = ?', [mb_strtolower($datos['numero_factura'])])->exists()) {
                throw ValidationException::withMessages(['numero_factura' => 'La factura ya está registrada para esta estación.']);
            }
            $vale->forceFill([
                ...$datos,
                ...($actor ? ['consumo_reportado_por'=>$actor,'numero_factura'=>$datos['numero_factura']?:null] : []),
                ...($justificacion !== null ? ['consumo_reportado_por' => auth()->id()] : []),
                'total_factura' => $datos['total_factura'] ?? null,
                'total' => self::total((string) $datos['cantidad_litros'], (string) $datos['precio_unitario']),
                'consumo_verificacion' => 'PENDIENTE',
                'consumo_enviado_en' => now(),
                'consumo_observacion' => null,
                'consumo_revisado_por' => null,
                'consumo_revisado_en' => null,
            ])->save();
            if ($justificacion !== null) {
                $this->auditar($vale, 'REGISTRAR CARGA POR EXCEPCIÓN', auth()->id(), $antes, $justificacion);
            } else {
                $this->auditar($vale, $correccion ? 'CORREGIR CARGA' : 'ENVIAR CONSUMO', $correccion ? auth()->id() : $actor,$correccion?$antes:[], $correccion?trim($entrada['motivo_correccion']):null);
            }
            return $vale;
        }, 3);
    }

    public function revisar(int $id, int $usuario, ?string $motivo = null): ValeCombustible
    {
        return $this->registrarRevision($id, $usuario, $motivo !== null, $motivo);
    }

    public function observar(int $id, int $usuario, ?string $motivo = null): ValeCombustible
    {
        return $this->registrarRevision($id, $usuario, true, $motivo);
    }

    private function registrarRevision(int $id, int $usuario, bool $observado, ?string $motivo): ValeCombustible
    {
        abort_unless(auth()->user()?->can('vales-gams-operar'), 403);
        abort_unless((int) auth()->id() === $usuario, 403);
        if ($motivo !== null) {
            Validator::make(['motivo' => $motivo], ['motivo' => ['required', 'string', 'max:1000', 'regex:/\S/u']])->validate();
        }
        return DB::transaction(function () use ($id, $usuario, $observado, $motivo) {
            $vale = ValeCombustible::buscarParaActualizar($id);
            $vale->exigirMunicipal();
            abort_unless($vale->cargaPendienteDeVerificacion(), 409, 'La carga ya fue verificada o el vale no admite revisión.');
            if(!$vale->tieneReporteCarga())throw ValidationException::withMessages(['carga'=>'El conductor todavía no ha reportado esta carga. No se puede verificar.']);
            abort_if($vale->consumo_verificacion === 'OBSERVADO', 409, 'Corrige los datos de la carga antes de verificarla.');
            abort_if($vale->consumo_reportado_por && (int)$vale->consumo_reportado_por === $usuario,403,'No puede verificar su propia carga.');
            if (!$observado) {
                $faltantes=[];
                if(!trim((string)$vale->numero_factura))$faltantes[]='número de factura';
                if(!$vale->fecha_carga)$faltantes[]='fecha de carga';
                if(!($vale->cantidad_litros>0))$faltantes[]='litros mayores a cero';
                if(!($vale->precio_unitario>0))$faltantes[]='precio unitario mayor a cero';
                if(!$vale->consumo_enviado_en && $vale->estado!=='COMPLETADO')$faltantes[]='registro del envío (guarda la carga)';
                if($faltantes)throw ValidationException::withMessages(['carga'=>'No se puede verificar todavía. Completa: '.implode(', ',$faltantes).'. Guarda la carga y luego presiona Verificar.']);
                if(self::total((string) $vale->cantidad_litros, (string) $vale->precio_unitario) !== $vale->total)throw ValidationException::withMessages(['carga'=>'El total no coincide con los litros y el precio unitario. Revisa y guarda la carga para recalcularlo antes de verificar.']);
            }
            $vale->forceFill([
                'consumo_verificacion' => $observado ? 'OBSERVADO' : 'VERIFICADO',
                'consumo_observacion' => $motivo,
                'consumo_revisado_por' => $usuario,
                'consumo_revisado_en' => now(),
                'estado' => $observado ? 'EMITIDO' : 'COMPLETADO',
            ])->save();
            $this->auditar($vale, $observado ? 'OBSERVAR CONSUMO' : 'VERIFICAR CONSUMO', $usuario);
            return $vale;
        }, 3);
    }

    private function exigirEmisionGams(ValeCombustible $vale): void
    {
        $vale->exigirMunicipal();
        abort_unless(!$vale->entrega_policia_id && $vale->estado === 'EMITIDO', 409, 'El vale no admite registro de consumo.');
    }

    private function auditar(ValeCombustible $vale, string $accion, ?int $usuario = null, array $antes = [], ?string $motivo = null): void
    {
        $auditoria = Auditoria::create([
            'usuario_id' => $usuario, 'accion' => $accion, 'tabla' => 'vales_combustible',
            'registro_id' => $vale->id, 'ip' => request()->ip(),
            'datos_anteriores'=>$antes,
            'datos_nuevos' => $vale->only(['consumo_verificacion','numero_factura','fecha_carga','cantidad_litros','precio_unitario','total','total_factura','kilometraje','consumo_observacion','consumo_revisado_por','consumo_revisado_en']),
            'descripcion' => $accion.' sobre el vale original.'.($motivo?' Motivo: '.$motivo:''),
        ]);
        $avisos = app(AvisosSistema::class);
        if (in_array($accion, ['CORREGIR CARGA', 'OBSERVAR CONSUMO', 'VERIFICAR CONSUMO'], true)) {
            $avisos->leerCargaAtendida(auth()->user(), $vale);
        }
        if (in_array($accion, ['ENVIAR CONSUMO', 'OBSERVAR CONSUMO', 'VERIFICAR CONSUMO'], true)) {
            $avisos->consumo($vale, $accion, $auditoria->id);
        }
    }
}
