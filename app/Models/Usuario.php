<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class Usuario extends Authenticatable
{
    public const AUTORIZACION_ESTADO_CONDUCTOR = 'AUTORIZAR CAMBIO DE ACCESO CONDUCTOR';

    public function autorizacionEstadoConductor(): ?Auditoria
    {
        $evento = Auditoria::where('tabla', 'usuarios')->where('registro_id', $this->id)
            ->whereIn('accion', [self::AUTORIZACION_ESTADO_CONDUCTOR, 'ACTIVAR USUARIO', 'DESACTIVAR USUARIO'])
            ->latest('id')->first();

        return $evento?->accion === self::AUTORIZACION_ESTADO_CONDUCTOR
            && ($evento->datos_anteriores['estado'] ?? null) === $this->estado
            ? $evento : null;
    }

    public function invalidarSesiones(): void
    {
        $this->version_credenciales = (int) $this->version_credenciales + 1;
        $this->setRememberToken(null);
    }

    use HasFactory, Notifiable;

    protected $table = 'usuarios';

    protected $fillable = [
        'nombre',
        'apellido',
        'telefono',
        'correo',
        'contrasena',
        'rol_id',
        'estado',
    ];

    protected $hidden = [
        'contrasena',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'estado' => 'boolean',
            'contrasena' => 'hashed',
            'debe_cambiar_password' => 'boolean',
            'version_credenciales' => 'integer',
        ];
    }

    public function getAuthPasswordName(): string
    {
        return 'contrasena';
    }

    public function getAuthPassword(): string
    {
        return $this->contrasena;
    }

    public function rol()
    {
        return $this->belongsTo(Rol::class, 'rol_id');
    }

    public function conductor() { return $this->hasOne(Conductor::class); }
    public function esPolicia(): bool {
        return mb_strtoupper(trim((string) $this->rol?->nombre)) === 'ENCARGADO_POLICIA';
    }
    public function esConductor(): bool { return mb_strtoupper(trim((string)$this->rol?->nombre))==='CONDUCTOR'; }

    public function valesCombustible()
    {
        return $this->hasMany(ValeCombustible::class, 'usuario_id');
    }

    public function getNameAttribute(): string
{
    $nombreCompleto = trim(
        (string) $this->nombre . ' ' .
        (string) $this->apellido
    );

    return $nombreCompleto !== ''
        ? $nombreCompleto
        : (string) $this->correo;
}


public function adminlte_desc(): string
{
    return $this->rol?->nombre_visible ?? 'USUARIO';
}
}
