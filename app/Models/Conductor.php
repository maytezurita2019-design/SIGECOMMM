<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Conductor extends Model
{
    protected $table = 'conductores';
    protected $fillable = ['nombre_completo', 'usuario_id', 'ci', 'cargo', 'telefono', 'categoria_licencia'];

    public const CATEGORIAS_LICENCIA = [
        'P' => 'P — Particular',
        'A' => 'A — Profesional',
        'B' => 'B — Profesional',
        'C' => 'C — Profesional',
        'M' => 'M — Motociclista',
        'T' => 'T — Maquinaria pesada',
    ];

    public function getTelefonoContactoAttribute(): ?string
    {
        // Un valor vacío indica que se retiró el teléfono heredado de la cuenta.
        $telefono = $this->attributes['telefono'] ?? $this->usuario?->telefono;

        return $telefono === null || $telefono === '' ? null : (string) $telefono;
    }
    public function getNombreVisibleAttribute(): string
    {
        return ($this->attributes['nombre_completo'] ?? null) ?: (trim(($this->usuario?->nombre ?? '').' '.($this->usuario?->apellido ?? '')) ?: 'Sin nombre registrado');
    }
    public static function registroIndependienteDisponible(): bool
    {
        $columns = collect(\Illuminate\Support\Facades\Schema::getColumns('conductores'));
        return $columns->contains('name', 'nombre_completo')
            && $columns->contains('name', 'categoria_licencia')
            && (bool) ($columns->firstWhere('name', 'usuario_id')['nullable'] ?? false);
    }
    protected $casts = ['estado'=>'boolean'];

    public function getEstadoCuentaAttribute(): ?bool
    {
        return $this->usuario?->estado;
    }

    public function getEstadoCuentaVisibleAttribute(): string
    {
        return match ($this->estado_cuenta) {
            true => 'Activo',
            false => 'Inactivo',
            null => 'Sin cuenta',
        };
    }
    public function scopeMunicipales($query)
    {
        return $query;
    }
    public function usuario() { return $this->belongsTo(Usuario::class); }
    public function autorizaciones() { return $this->hasMany(ConductorVehiculo::class); }
    public function asignacionActiva(): HasOne
    {
        return $this->hasOne(ConductorVehiculo::class)->activas();
    }
}
