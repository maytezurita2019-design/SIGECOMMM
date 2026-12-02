<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use App\Support\ActoresSistema;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        app()->setLocale('es');
        $dashboardUrl = config('adminlte.dashboard_url');
        \Illuminate\Support\Facades\View::composer('adminlte::page', function () use ($dashboardUrl) {
            $usuario = auth()->user();
            $ruta = $usuario ? ActoresSistema::rutaInicio($usuario) : null;
            config(['adminlte.dashboard_url' => match ($ruta) {
                'usuarios.index' => route('usuarios.index'),
                'conductor.inicio' => 'mi-conductor',
                default => $dashboardUrl,
            }]);
        });

        /*
        |--------------------------------------------------------------------------
        | PERMISOS DE INTERFAZ
        |--------------------------------------------------------------------------
        |
        | Se utilizan para controlar qué opciones muestra AdminLTE.
        | No modifican las rutas, controladores ni la base de datos.
        |
        */

        $consulta = fn ($u) => \App\Support\ActoresSistema::permite($u, \App\Support\ActoresSistema::CONSULTA);
        $operacion = fn ($u) => \App\Support\ActoresSistema::permite($u, ['TECNICO']);
        Gate::define('administrador', fn ($u) => \App\Support\ActoresSistema::permite($u, ['ADMINISTRADOR']));
        Gate::define('conductores-gestionar', fn ($u) => \App\Support\ActoresSistema::permite($u, ['TECNICO']));
        Gate::define('es-conductor', fn ($u) => \App\Support\ActoresSistema::permite($u, ['CONDUCTOR']));
        Gate::define('dashboard-acceso', fn ($u) => \App\Support\ActoresSistema::permite($u, \App\Support\ActoresSistema::DASHBOARD));
        foreach (['acceso-administrativo', 'combustible-consultar-vehiculos', 'combustible-consultar'] as $permiso) Gate::define($permiso, $consulta);
        Gate::define('combustible-auditoria', fn ($u) => \App\Support\ActoresSistema::permite($u, ['DIRECTOR_ADMINISTRATIVO']));
        foreach (['puede-operar', 'combustible-operar', 'combustible-lotes', 'combustible-configurar'] as $permiso) Gate::define($permiso, $operacion);
        foreach (['vales-gams-consultar', 'combustible-reportes'] as $permiso) {
            Gate::define($permiso, fn ($u) => \App\Support\ActoresSistema::permite($u, \App\Support\ActoresSistema::CONSULTA_GAMS));
        }
        Gate::define('vales-gams-operar', fn ($u) => \App\Support\ActoresSistema::permite($u, \App\Support\ActoresSistema::OPERACION_GAMS));
        Gate::define('series-configurar', fn ($u) => \App\Support\ActoresSistema::permite($u, \App\Support\ActoresSistema::GESTION_SERIES));

        /*
        |--------------------------------------------------------------------------
        | AUDITORÍA
        |--------------------------------------------------------------------------
        */

        $modelosAuditados = [

            \App\Models\Vehiculo::class,
            \App\Models\Unidad::class,
            \App\Models\Periodo::class,
            \App\Models\TipoCombustible::class,
            \App\Models\EstacionServicio::class,
            \App\Models\FuenteFinanciamiento::class,
            \App\Models\OrganismoFinanciador::class,
            \App\Models\AperturaProgramatica::class,
            \App\Models\LoteVale::class,
            \App\Models\ParteDiario::class,
            \App\Models\PrecioCombustible::class,
            \App\Models\EntregaPolicia::class,
            // ValeCombustible se audita en su propio modelo para evitar duplicados.
            \App\Models\Usuario::class,
            \App\Models\Rol::class,

        ];

        $limpiar = static function (array $datos): array {

            foreach (
                [
                    'contrasena',
                    'password',
                    'remember_token'
                ] as $sensible
            ) {

                if (array_key_exists($sensible, $datos)) {

                    $datos[$sensible] = '[PROTEGIDO]';

                }

            }

            return $datos;
        };

        foreach ($modelosAuditados as $modelo) {

            /*
            |--------------------------------------------------------------------------
            | CREAR
            |--------------------------------------------------------------------------
            */

            $modelo::created(function ($m) use ($limpiar) {

                if (
                    !\Illuminate\Support\Facades\Schema::hasTable(
                        'auditorias'
                    )
                ) {
                    return;
                }

                \App\Models\Auditoria::create([

                    'usuario_id' => auth()->id(),

                    'accion' => 'CREAR',

                    'tabla' => $m->getTable(),

                    'registro_id' => $m->getKey(),

                    'datos_nuevos' => $limpiar(
                        $m->getAttributes()
                    ),

                    'ip' => request()?->ip(),

                    'descripcion' => 'Registro creado',

                ]);

            });

            /*
            |--------------------------------------------------------------------------
            | ACTUALIZAR
            |--------------------------------------------------------------------------
            */

            $modelo::updated(function ($m) use ($limpiar) {

                if (
                    !\Illuminate\Support\Facades\Schema::hasTable(
                        'auditorias'
                    )
                ) {
                    return;
                }

                $cambios = $m->getChanges();
                unset($cambios['updated_at']);

                if (!$cambios) {
                    return;
                }

                $anteriores = [];

                foreach (array_keys($cambios) as $k) {

                    $anteriores[$k] =
                        $m->getOriginal($k);

                }

                \App\Models\Auditoria::create([

                    'usuario_id' => auth()->id(),

                    'accion' => 'ACTUALIZAR',

                    'tabla' => $m->getTable(),

                    'registro_id' => $m->getKey(),

                    'datos_anteriores' => $limpiar(
                        $anteriores
                    ),

                    'datos_nuevos' => $limpiar(
                        $cambios
                    ),

                    'ip' => request()?->ip(),

                    'descripcion' => 'Registro actualizado',

                ]);

            });

            /*
            |--------------------------------------------------------------------------
            | ELIMINAR
            |--------------------------------------------------------------------------
            */

            $modelo::deleted(function ($m) use ($limpiar) {

                if (
                    !\Illuminate\Support\Facades\Schema::hasTable(
                        'auditorias'
                    )
                ) {
                    return;
                }

                \App\Models\Auditoria::create([

                    'usuario_id' => auth()->id(),

                    'accion' => 'ELIMINAR',

                    'tabla' => $m->getTable(),

                    'registro_id' => $m->getKey(),

                    'datos_anteriores' => $limpiar(
                        $m->getOriginal()
                    ),

                    'ip' => request()?->ip(),

                    'descripcion' => 'Registro eliminado',

                ]);

            });

        }
    }
}


