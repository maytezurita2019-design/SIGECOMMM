<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ValeEmision extends Model
{
    protected $table = 'vales_emision';

    public const CAMPOS = [
        'id', 'numero_vale', 'fecha', 'lote_vale_id', 'vehiculo_id',
        'apertura_programatica_id', 'usuario_id', 'kilometraje', 'observacion',
        'created_at', 'updated_at', 'estacion_servicio_id', 'periodo_id', 'estado',
        'motivo_anulacion', 'fecha_anulacion', 'anio',
        'entrega_policia_id', 'detalle_asignacion', 'qr_token',
        'codigo_verificacion', 'consumo_clave_hash', 'conductor_nombre',
        'conductor_ci', 'conductor_cargo', 'lugar_entrega',
    ];

    public function consumo(): HasOne
    {
        return $this->hasOne(ConsumoVale::class, 'vale_id');
    }
}
