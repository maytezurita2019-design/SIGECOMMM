<?php
namespace App\Services;

use App\Models\{Auditoria,ParteDiario,ValeCombustible,Vehiculo};
use App\Support\{ActoresSistema,ConsumoReporte};
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PartesMensuales
{
    public function filtros(Request $r): array
    {
        $f=$r->validate(['anio'=>'nullable|integer|between:2000,2100','mes'=>'nullable|integer|between:1,12','buscar'=>'nullable|string|max:100']);
        $f['anio']=(int)($f['anio']??now()->year);$f['mes']=(int)($f['mes']??now()->month);return $f;
    }

    public function vehiculos(array $f)
    {
        $r=Request::create('/','GET',['periodicidad'=>'mensual','anio'=>$f['anio'],'mes'=>$f['mes'],'ambito'=>'gams']);
        $confirmadas=ConsumoReporte::consulta($r)->reorder()->select('vales_proyectados.id');
        $cargas=ValeCombustible::whereNull('entrega_policia_id')->where(function($q)use($confirmadas,$r){
            $q->whereIn('id',$confirmadas)->orWhere(function($q)use($r){
                $q->where('estado','EMITIDO')->whereIn('consumo_verificacion',['PENDIENTE','OBSERVADO'])
                    ->whereNotNull('consumo_enviado_en')->whereNotNull('fecha_carga')->whereNotNull('numero_factura')->whereRaw("TRIM(numero_factura) <> ''")
                    ->where('cantidad_litros','>',0)->where('precio_unitario','>',0)->whereNotNull('total')
                    ->whereDate('fecha_carga','>=',$r->fecha_inicio)->whereDate('fecha_carga','<=',$r->fecha_fin);
            });
        })->select('vehiculo_id')->selectRaw('COUNT(*) as cargas_mes')->groupBy('vehiculo_id');
        return Vehiculo::query()->joinSub($cargas,'movimientos',fn($j)=>$j->on('movimientos.vehiculo_id','=','vehiculos.id'))
            ->when(!empty($f['buscar']),fn($q)=>$q->where(fn($q)=>$q->whereRaw('LOWER(vehiculos.codigo) LIKE ?', ['%'.mb_strtolower($f['buscar']).'%'])->orWhereRaw('LOWER(vehiculos.placa) LIKE ?', ['%'.mb_strtolower($f['buscar']).'%'])))
            ->select('vehiculos.*','movimientos.cargas_mes')->orderBy('vehiculos.codigo')->orderBy('vehiculos.id');
    }

    public static function estado($partes,int $vehiculo,string $periodo): string
    {
        $p=$partes->filter(fn($p)=>(int)$p->vehiculo_id===$vehiculo&&$p->fecha->format('Y-m')===$periodo)
            ->sortByDesc(fn($p)=>$p->fecha->format('Y-m-d').' '.$p->updated_at?->format('Y-m-d H:i:s').' '.str_pad((string)$p->id,20,'0',STR_PAD_LEFT))->first();
        return $p===null?'PENDIENTE':($p->presentado?'SÍ':($p->respuesta_mensual_registrada?'NO':'PENDIENTE'));
    }

    public static function respuestas($partes)
    {
        $registrados=Auditoria::where('tabla','partes_diarios')->where('accion','REGISTRAR PRESENTACION MENSUAL')->whereIn('registro_id',$partes->modelKeys())->pluck('registro_id')->flip();
        foreach($partes as $p)$p->setAttribute('respuesta_mensual_registrada',$registrados->has($p->id));
        return $partes;
    }

    public function partes(array $f,array $ids)
    {
        $inicio=Carbon::create((int)$f['anio'],(int)$f['mes'],1)->startOfDay();
        return self::respuestas(ParteDiario::whereIn('vehiculo_id',$ids)->whereDate('fecha','>=',$inicio->toDateString())->whereDate('fecha','<=',$inicio->copy()->endOfMonth()->toDateString())->get());
    }

    public function guardar(Request $r): void
    {
        ActoresSistema::exigirOperacion();
        $d = $r->validate([
            'anio' => 'required|integer|between:2000,2100',
            'mes' => 'required|integer|between:1,12',
            'presentaciones' => 'required|array|max:100',
            'presentaciones.*' => 'required|boolean',
            'estados_anteriores' => 'required|array|max:100',
            'estados_anteriores.*' => 'required|in:PENDIENTE,SÍ,NO',
            'confirmar_no' => 'sometimes|accepted',
        ]);
        $inicio=Carbon::create((int)$d['anio'],(int)$d['mes'],1)->startOfDay();
        abort_if($inicio->isFuture(),422,'No se puede registrar un período futuro.');
        $fecha=$inicio->copy()->endOfMonth()->min(now())->toDateString();
        $elecciones = $d['presentaciones'];
        $ids = array_keys($elecciones);
        foreach ($ids as $id) {
            abort_unless(ctype_digit((string)$id) && (string)(int)$id === (string)$id && (int)$id > 0, 422, 'Vehículo inválido.');
        }
        if (in_array(false, array_map('boolval', $elecciones), true) && !isset($d['confirmar_no'])) {
            throw ValidationException::withMessages(['presentaciones' => 'Confirma el registro de los cambios a NO.']);
        }
        $periodo = $inicio->format('Y-m');
        DB::transaction(function () use ($d, $elecciones, $ids, $fecha, $periodo) {
            Vehiculo::whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get();
            $permitidos=$this->vehiculos($d)->whereIn('vehiculos.id',$ids)->pluck('vehiculos.id')->all();
            abort_unless(count($permitidos)===count($ids),422,'Solo se admiten vehículos GAMS con cargas registradas en el período.');
            $partes=$this->partes($d,$ids);
            foreach ($elecciones as $id => $valor) {
                $anterior = self::estado($partes, (int)$id, $periodo);
                $nuevo = (bool)$valor ? 'SÍ' : 'NO';
                if (($d['estados_anteriores'][$id] ?? null) !== $anterior) {
                    throw ValidationException::withMessages(['presentaciones' => 'El estado de un vehículo cambió. Revisa el listado y vuelve a guardar.']);
                }
                if ($anterior === $nuevo) continue;

                $p=ParteDiario::firstOrNew(['vehiculo_id'=>$id,'fecha'=>$fecha]);$antes=$p->exists?$p->getAttributes():[];
                if ($nuevo === 'SÍ' && $p->realizo_actividad === false) {
                    throw ValidationException::withMessages(['presentaciones' => 'No se puede registrar SÍ en un parte marcado sin actividad.']);
                }
                // Solo se registra la respuesta. No se alteran kilometrajes ni observaciones históricas.
                $p->presentado=(bool)$valor;
                $p->save();
                Auditoria::create([
                    'usuario_id' => auth()->id(),
                    'accion' => 'REGISTRAR PRESENTACION MENSUAL',
                    'tabla' => 'partes_diarios',
                    'registro_id' => $p->id,
                    'datos_anteriores' => $antes + ['estado_mensual' => $anterior, 'periodo' => $periodo],
                    'datos_nuevos' => $p->getAttributes() + ['estado_mensual' => $nuevo, 'periodo' => $periodo],
                    'ip' => request()->ip(),
                    'descripcion' => 'Presentación de parte diario por vehículo y mes',
                ]);
            }
        },3);
    }
}
