<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class UsuarioActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $autenticado = $request->user();
        $usuario = $autenticado?->fresh(['rol']);
        $sesion = $request->session();
        if (Auth::viaRemember() && !$sesion->has('version_credenciales')) {
            $sesion->put('version_credenciales', (int) $autenticado->version_credenciales);
        }

        if (!$usuario || (int) $sesion->get('version_credenciales', 0) !== (int) $usuario->version_credenciales) {
            Auth::logoutCurrentDevice();
            $sesion->invalidate();
            $sesion->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'La sesión ya no está vigente.'], 401)
                : redirect()->route('login');
        }

        abort_unless(\App\Support\ActoresSistema::puedeAutenticarse($usuario), 403,
            'Su cuenta o su rol está inactivo. Comuníquese con el administrador.');

        // Rutas, Gates y servicios deben usar la misma identidad recién consultada.
        Auth::setUser($usuario);
        $request->setUserResolver(static fn () => $usuario);

        return $next($request);
    }
}
