<?php

namespace App\Models;

use App\Support\DatosAuditoria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Auditoria extends Model
{
    protected $table = 'auditorias';

    protected $fillable = [
        'usuario_id',
        'accion',
        'tabla',
        'registro_id',
        'datos_anteriores',
        'datos_nuevos',
        'ip',
        'descripcion',
    ];

    protected $casts = [
        'datos_anteriores' => 'array',
        'datos_nuevos' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $auditoria): void {
            foreach (['datos_anteriores', 'datos_nuevos'] as $campo) {
                if (is_array($auditoria->$campo)) {
                    $auditoria->$campo = DatosAuditoria::ocultarSecretos($auditoria->$campo);
                }
            }
        });
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
