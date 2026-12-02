<?php

namespace App\Services;

use App\Models\Auditoria;
use App\Models\Usuario;
use App\Support\ActoresSistema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CredencialesUsuario
{
    public function disponible(): bool
    {
        return Schema::hasColumns('usuarios', ['debe_cambiar_password', 'version_credenciales']);
    }

    public function restablecer(Usuario $usuario, Usuario $actor, ?string $ip, ?string $temporal = null): string
    {
        abort_unless(ActoresSistema::permite($actor, ['ADMINISTRADOR']), 403);

        if (!$this->disponible()) {
            throw ValidationException::withMessages(['contrasena' => 'El restablecimiento requiere la migración de control de credenciales.']);
        }

        return DB::transaction(function () use ($usuario, $actor, $ip, $temporal) {
            $cuenta = Usuario::lockForUpdate()->findOrFail($usuario->id);
            $temporal ??= bin2hex(random_bytes(20));
            $this->guardar($cuenta, $temporal, true, 'RESTABLECER CONTRASEÑA', $actor->id, $ip);

            return $temporal;
        });
    }

    public function completarCambio(Usuario $usuario, string $actual, string $nueva, ?string $ip): Usuario
    {
        if (!$this->disponible()) {
            throw ValidationException::withMessages(['password' => 'El cambio de contraseña requiere la migración de control de credenciales.']);
        }

        return DB::transaction(function () use ($usuario, $actual, $nueva, $ip) {
            $cuenta = Usuario::with('rol')->lockForUpdate()->findOrFail($usuario->id);
            abort_unless(ActoresSistema::puedeAutenticarse($cuenta), 403);
            abort_unless($cuenta->version_credenciales === $usuario->version_credenciales, 403);

            if (!Hash::check($actual, $cuenta->contrasena)) {
                throw ValidationException::withMessages([
                    'current_password' => 'La contraseña actual no es válida.',
                ]);
            }
            if (Hash::check($nueva, $cuenta->contrasena)) {
                throw ValidationException::withMessages(['password' => 'La nueva contraseña debe ser distinta de la actual.']);
            }

            $accion = $cuenta->debe_cambiar_password ? 'CAMBIAR CONTRASEÑA TEMPORAL' : 'CAMBIAR CONTRASEÑA PROPIA';
            $this->guardar($cuenta, $nueva, false, $accion, $cuenta->id, $ip);

            return $cuenta;
        });
    }

    private function guardar(Usuario $cuenta, string $clave, bool $temporal, string $accion, int $actorId, ?string $ip): void
    {
        $cuenta->contrasena = Hash::make($clave);
        $cuenta->debe_cambiar_password = $temporal;
        $cuenta->version_credenciales = (int) $cuenta->version_credenciales + 1;
        $cuenta->setRememberToken(Str::random(60));
        // La auditoría explícita evita duplicar el evento genérico de Eloquent.
        $cuenta->saveQuietly();

        Auditoria::create([
            'usuario_id' => $actorId,
            'accion' => $accion,
            'tabla' => $cuenta->getTable(),
            'registro_id' => $cuenta->id,
            'ip' => $ip,
        ]);
    }
}
