<?php

use App\Http\Middleware\RolPermitido;
use App\Models\Rol;
use App\Models\Usuario;
use App\Support\ActoresSistema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\HttpException;
use PHPUnit\Framework\TestCase;

final class AdministradorAccesoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    }

    protected function tearDown(): void
    {
        restore_error_handler();
        restore_exception_handler();
        parent::tearDown();
    }

    public function test_administrador_conserva_seguridad_pero_no_consulta_operaciones(): void
    {
        $admin = $this->usuario('ADMINISTRADOR');

        self::assertTrue(ActoresSistema::permite($admin, ['ADMINISTRADOR']));
        self::assertFalse(ActoresSistema::permite($admin, ActoresSistema::CONSULTA));
        self::assertFalse(ActoresSistema::permite($admin, ActoresSistema::CONSULTA_GAMS));
        self::assertFalse(ActoresSistema::permite($admin, ActoresSistema::DASHBOARD));
        self::assertTrue(Gate::forUser($admin)->allows('administrador'));
        self::assertFalse(Gate::forUser($admin)->allows('dashboard-acceso'));
        self::assertFalse(Gate::forUser($admin)->allows('combustible-auditoria'));
        self::assertFalse(Gate::forUser($admin)->allows('combustible-consultar'));
        self::assertFalse(Gate::forUser($admin)->allows('vales-gams-consultar'));
        self::assertFalse(Gate::forUser($admin)->allows('combustible-operar'));
        self::assertFalse(Gate::forUser($admin)->allows('series-configurar'));

        $allowed = Request::create('/usuarios', 'GET');
        $allowed->setUserResolver(fn () => $admin);
        $response = (new RolPermitido())->handle($allowed, fn () => response('ok'), 'ADMINISTRADOR');
        self::assertSame(200, $response->getStatusCode());

        $denied = Request::create('/vales-combustible', 'GET');
        $denied->setUserResolver(fn () => $admin);
        try {
            (new RolPermitido())->handle($denied, fn () => response('no'), 'TECNICO', 'DIRECTOR_ADMINISTRATIVO');
            self::fail('El administrador no debe pasar el middleware operativo.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }
    }

    public function test_director_consulta_operaciones_pero_no_puede_operarlas(): void
    {
        $director = $this->usuario('DIRECTOR_ADMINISTRATIVO');
        self::assertTrue(ActoresSistema::permite($director, ActoresSistema::CONSULTA));
        self::assertTrue(Gate::forUser($director)->allows('dashboard-acceso'));
        self::assertTrue(Gate::forUser($director)->allows('combustible-auditoria'));
        self::assertTrue(ActoresSistema::permite($director, ActoresSistema::CONSULTA_GAMS));
        self::assertFalse(ActoresSistema::permite($director, ActoresSistema::OPERACION_GAMS));
        self::assertFalse(ActoresSistema::permite($director, ActoresSistema::GESTION_SERIES));
    }

    public function test_roles_tecnicos_heredados_conservan_permisos_de_tecnico(): void
    {
        foreach (['TECNICO_I', 'TECNICO_II'] as $nombre) {
            self::assertTrue(Gate::forUser($this->usuario($nombre))->allows('dashboard-acceso'));
            self::assertFalse(Gate::forUser($this->usuario($nombre))->allows('combustible-auditoria'));
            self::assertTrue(ActoresSistema::permite($this->usuario($nombre), ActoresSistema::OPERACION_GAMS));
            self::assertTrue(ActoresSistema::permite($this->usuario($nombre), ActoresSistema::GESTION_SERIES));
        }
    }

    public function test_rutas_de_roles_son_exclusivas_del_administrador(): void
    {
        $app = app();
        $routes = $app['router']->getRoutes();

        foreach (['index', 'show', 'create', 'store', 'edit', 'update'] as $accion) {
            $ruta = $routes->getByName("roles.{$accion}");
            self::assertSame('rol:ADMINISTRADOR', $this->roleMiddleware($ruta));
            self::assertContains('auth', $ruta->gatherMiddleware());
            self::assertContains(\App\Http\Middleware\UsuarioActivo::class, $ruta->gatherMiddleware());
        }
        self::assertNull($routes->getByName('roles.destroy'));
        self::assertNull($routes->getByName('usuarios.destroy'));

        self::assertSame('rol:ADMINISTRADOR', $this->roleMiddleware($routes->getByName('usuarios.index')));
        self::assertSame('rol:ADMINISTRADOR', $this->roleMiddleware($routes->getByName('roles.index')));
        self::assertSame('rol:ADMINISTRADOR,DIRECTOR_ADMINISTRATIVO', $this->roleMiddleware($routes->getByName('auditoria.index')));
        self::assertSame('rol:DIRECTOR_ADMINISTRATIVO,TECNICO', $this->roleMiddleware($routes->getByName('vales-combustible.index')));
        self::assertSame('rol:TECNICO', $this->roleMiddleware($routes->getByName('vales-combustible.anular')));
        self::assertSame('rol:TECNICO', $this->roleMiddleware($routes->getByName('series-correlativas.update')));
        self::assertContains('rol:ADMINISTRADOR,TECNICO,DIRECTOR_ADMINISTRATIVO', $routes->getByName('dashboard')->gatherMiddleware());

        foreach ($routes as $route) {
            $name = (string) $route->getName();
            $role = $this->roleMiddleware($route);
            if ($role !== null && str_contains($role, 'ADMINISTRADOR')) {
                self::assertTrue(
                    $name === 'dashboard'
                    || $name === 'auditoria.index'
                    || in_array($name, ['perfil.edit', 'perfil.update'], true)
                    || str_starts_with($name, 'roles.')
                    || str_starts_with($name, 'usuarios.'),
                    "Administrador incluido en ruta fuera de seguridad: {$name}"
                );
            }

            if ($role !== null && str_contains($role, 'DIRECTOR_ADMINISTRATIVO')
                && array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE'])
                && !str_starts_with($name, 'notificaciones.')) {
                self::fail("Director tiene una ruta operativa de escritura: {$name}");
            }
        }
    }

    private function usuario(string $nombreRol): Usuario
    {
        $rol = new Rol();
        $rol->forceFill(['nombre' => $nombreRol, 'estado' => true]);

        $usuario = new Usuario();
        $usuario->forceFill(['estado' => true]);
        $usuario->setRelation('rol', $rol);

        return $usuario;
    }

    private function roleMiddleware(?Illuminate\Routing\Route $route): ?string
    {
        self::assertNotNull($route);

        foreach ($route->gatherMiddleware() as $middleware) {
            if (str_starts_with($middleware, 'rol:')) {
                return $middleware;
            }
        }

        return null;
    }
}
