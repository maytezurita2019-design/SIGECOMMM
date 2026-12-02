<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class IdentificarEntornoPruebas
{
    public function handle(Request $request, Closure $next)
    {
        $respuesta = $next($request);
        if (app()->environment('testing')) {
            $conexion = config('database.default');
            $base = config('database.connections.' . $conexion . '.database');
            if ($conexion === 'pgsql' && is_string($base) && preg_match('/\Asigecom_ci_[a-z0-9_]+\z/', $base)
                && $base === getenv('SIGECOM_TEST_DB')) {
                $respuesta->headers->set('X-SIGECOM-Test-Database', $base);
            }
        }
        return $respuesta;
    }
}
