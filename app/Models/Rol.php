<?php

namespace App\Models;

use App\Support\ActoresSistema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rol extends Model
{
    public function esPrincipal(): bool
    {
        $nombre = ActoresSistema::normalizarRol($this->nombre);

        return in_array($nombre, [...ActoresSistema::ROLES, 'TÉCNICO'], true);
    }

    public function nombreProtegido(): bool
    {
        return $this->esPrincipal() || ActoresSistema::normalizarRol($this->nombre) === 'ENCARGADO_POLICIA';
    }

    public function tieneUsuariosActivos(): bool
    {
        return $this->usuarios()->where('estado', true)->exists();
    }

    protected $table = 'roles';

    protected $fillable = [
        'nombre',
        'descripcion',
        'estado',
    ];

    protected $casts = [
        'estado' => 'boolean',
    ];

    public function getNombreVisibleAttribute(): string
    {
        return \App\Support\ActoresSistema::normalizarRol($this->nombre) === 'TECNICO'
            ? 'TÉCNICO' : (string) $this->nombre;
    }

    public static function seleccionables(): \Illuminate\Support\Collection
    {
        // El ID heredado de Técnico II nunca se ofrece para nuevas asignaciones.
        // Antes del renombrado se utiliza Técnico I; después, el mismo ID es TECNICO.
        return static::where('estado', true)
            ->whereIn('nombre', [...\App\Support\ActoresSistema::ROLES, 'TECNICO_I'])
            ->orderByRaw("CASE WHEN nombre = 'TECNICO' THEN 0 ELSE 1 END")
            ->orderBy('nombre')->get()
            ->unique(fn ($rol) => \App\Support\ActoresSistema::normalizarRol($rol->nombre))
            ->values();
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(Usuario::class, 'rol_id');
    }
}
