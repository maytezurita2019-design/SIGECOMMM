<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands([
        __DIR__.'/../app/Console/Commands',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trimStrings(except: ['contrasena', 'contrasena_confirmation']);
        $middleware->alias(['rol' => \App\Http\Middleware\RolPermitido::class]);
        $middleware->append(\App\Http\Middleware\IdentificarEntornoPruebas::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $exception, \Illuminate\Http\Request $request) {
            if ($exception->getPrevious() instanceof \Illuminate\Session\TokenMismatchException
                && $request->routeIs('login.procesar')
                && ! $request->expectsJson()) {
                return redirect()->to(route('login', [], false), 303)
                    ->with('sesion_caducada', 'La sesión del formulario venció. Vuelve a ingresar tus credenciales.');
            }
        });

        $exceptions->render(function (\Illuminate\Database\QueryException $exception, \Illuminate\Http\Request $request) {
            if ($request->routeIs('consumo-qr.*')) {
                return response('No se pudo procesar la solicitud. Intente nuevamente más tarde.', 503)
                    ->header('Cache-Control', 'no-store');
            }
        });
        $exceptions->dontFlash(['clave_consumo', 'contrasena', 'contrasena_confirmation', 'password', 'password_confirmation', 'current_password']);
    })->create();
