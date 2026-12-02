<?php

namespace App\Support;

use App\Models\Usuario;

final class ActoresSistema
{
    public const ROLES = ['ADMINISTRADOR', 'DIRECTOR_ADMINISTRATIVO', 'TECNICO', 'CONDUCTOR'];
    public const ALIASES_TECNICOS = ['TECNICO', 'TECNICO_I', 'TECNICO_II'];
    public const CONSULTA = ['DIRECTOR_ADMINISTRATIVO', 'TECNICO'];
    public const DASHBOARD = self::CONSULTA;
    public const CONSULTA_GAMS = self::CONSULTA;
    public const OPERACION_GAMS = ['TECNICO'];
    public const CARGAS_GAMS = [...self::CONSULTA_GAMS, 'CONDUCTOR'];
    public const GESTION_SERIES = ['TECNICO'];

    public static function normalizarRol(?string $nombre): string
    {
        $nombre = mb_strtoupper(trim((string) $nombre));
        return in_array($nombre, self::ALIASES_TECNICOS, true) ? 'TECNICO' : $nombre;
    }

    public static function nombre(?Usuario $usuario): string
    {
        return self::normalizarRol($usuario?->rol?->nombre);
    }

    public static function rutaInicio(Usuario $usuario): string
    {
        if ($usuario->esConductor()) {
            return 'conductor.inicio';
        }

        return self::nombre($usuario) === 'ADMINISTRADOR' ? 'usuarios.index' : 'dashboard';
    }

    public static function permite(?Usuario $usuario, array $roles): bool
    {
        return self::puedeAutenticarse($usuario)
            && in_array(self::nombre($usuario), $roles, true);
    }

    public static function puedeAutenticarse(?Usuario $usuario): bool
    {
        return self::identidadActiva($usuario)
            && in_array(self::nombre($usuario), self::ROLES, true);
    }

    private static function identidadActiva(?Usuario $usuario): bool
    {
        return $usuario && !($usuario->esConductor() && $usuario->esPolicia())
            && $usuario->estado && $usuario->rol?->estado;
    }

    public static function exigirOperacion(): void
    {
        abort_unless(self::permite(auth()->user(), ['TECNICO']), 403, 'Esta operación corresponde al Técnico de Combustible.');
    }
}
