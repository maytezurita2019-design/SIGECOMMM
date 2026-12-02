<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConsumoVale extends Model
{
    protected $table = 'consumos_vale';

    protected $primaryKey = 'vale_id';

    public $incrementing = false;

    public $timestamps = false;

    public const CAMPOS = [
        'numero_factura', 'cantidad_litros', 'precio_unitario', 'fecha_carga',
        'total_factura', 'consumo_verificacion', 'consumo_enviado_en',
        'consumo_observacion', 'consumo_revisado_por', 'consumo_revisado_en',
        'consumo_reportado_por', 'comprobante_consumo', 'uso_registrado_por',
        'uso_registrado_en',
    ];

    public function emision(): BelongsTo
    {
        return $this->belongsTo(ValeEmision::class, 'vale_id');
    }
}
