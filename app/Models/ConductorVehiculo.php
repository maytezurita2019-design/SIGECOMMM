<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class ConductorVehiculo extends Model
{
    protected $table = 'conductor_vehiculo';
    protected $guarded = ['id'];
    protected $casts = ['habitual'=>'boolean', 'desde'=>'datetime', 'hasta'=>'datetime'];
    protected static function booted(): void
    {
        static::saving(function (self $asignacion): void {
            if ($asignacion->desde && $asignacion->hasta && $asignacion->hasta->lt($asignacion->desde)) {
                throw ValidationException::withMessages(['hasta' => 'La fecha de finalización no puede ser anterior a la fecha de inicio.']);
            }
        });
    }
    public function scopeActivas($query) { return $query->whereNull('hasta'); }
    public function conductor() { return $this->belongsTo(Conductor::class); }
    public function vehiculo() { return $this->belongsTo(Vehiculo::class); }
}
