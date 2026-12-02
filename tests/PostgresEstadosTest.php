<?php

use App\Models\Usuario;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

final class PostgresEstadosTest extends TestCase
{
    private const CONEXION = 'pgsql://sigecom_test@127.0.0.1:55479/sigecom_estados_test';

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('SIGECOM_ESTADOS_TEST_URL') !== self::CONEXION) {
            self::markTestSkipped('Requiere PostgreSQL aislado para las pruebas de estado.');
        }

        config([
            'database.default' => 'estados_test',
            'database.connections.estados_test' => ['driver' => 'pgsql', 'url' => self::CONEXION],
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        $this->assertSame('sigecom_estados_test', DB::selectOne('select current_database() as nombre')->nombre);
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->app && config('database.default') === 'estados_test') {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_controles_existentes_guardan_ambos_estados_y_respetan_los_roles(): void
    {
        $actores = [];
        foreach (['ADMINISTRADOR', 'TECNICO', 'DIRECTOR_ADMINISTRATIVO', 'CONDUCTOR'] as $nombre) {
            $rol = $this->registro('roles', ['nombre' => $nombre, 'estado' => true]);
            $actores[$nombre] = Usuario::findOrFail($this->registro('usuarios', [
                'nombre' => $nombre, 'correo' => strtolower($nombre).'@example.test',
                'contrasena' => Hash::make('Prueba.Estado.123'), 'rol_id' => $rol, 'estado' => true,
            ]));
        }

        $fuente = ['codigo' => 'F01', 'nombre' => 'FUENTE PRUEBA'];
        $fuenteId = $this->registro('fuentes_financiamiento', $fuente + ['estado' => false]);
        $organismo = ['codigo' => 'O01', 'nombre' => 'ORGANISMO PRUEBA'];
        $organismoId = $this->registro('organismos_financiadores', $organismo + ['estado' => false]);
        $apertura = ['codigo' => 'A01', 'fuente_financiamiento_id' => $fuenteId, 'organismo_financiador_id' => $organismoId];
        $aperturaId = $this->registro('aperturas_programaticas', $apertura + ['estado' => false]);
        $unidad = ['nombre' => 'UNIDAD PRUEBA', 'sigla' => 'UP', 'tipo' => 'OPERATIVA'];
        $unidadId = $this->registro('unidades', $unidad + ['estado' => false]);
        $vehiculo = ['codigo' => '1234', 'placa' => '1234ABC', 'capacidad_tanque_litros' => '50', 'unidad_id' => $unidadId, 'apertura_programatica_id' => $aperturaId];
        $vehiculoId = $this->registro('vehiculos', $vehiculo + ['estado' => false]);
        $estacion = ['nombre' => 'ESTACION PRUEBA', 'direccion' => 'Dirección de prueba'];
        $estacionId = $this->registro('estaciones_servicio', $estacion + ['estado' => false]);
        $periodo = ['mes' => 1, 'anio' => 2026, 'fecha_inicio' => '2026-01-01', 'fecha_fin' => '2026-01-31'];
        $periodoId = $this->registro('periodos', $periodo + ['estado' => false]);
        $combustible = ['nombre' => 'GASOLINA PRUEBA', 'unidad_medida' => 'LITROS'];
        $combustibleId = $this->registro('tipos_combustible', $combustible + ['estado' => false]);
        $precio = ['tipo_combustible_id' => $combustibleId, 'fecha_inicio' => '2026-01-01', 'precio_unitario' => '3.7400', 'usuario_id' => $actores['TECNICO']->id];
        $precioId = $this->registro('precios_combustible', $precio + ['estado' => 'INACTIVO']);
        $rol = ['nombre' => 'ROL PRUEBA'];
        $rolId = $this->registro('roles', $rol + ['estado' => false]);
        $usuario = ['nombre' => 'Cuenta', 'apellido' => 'Prueba', 'telefono' => '70000000', 'correo' => 'cuenta@example.test', 'rol_id' => $actores['CONDUCTOR']->rol_id];
        $usuarioId = $this->registro('usuarios', $usuario + ['estado' => false, 'contrasena' => Hash::make('Prueba.Estado.123')]);
        $conductor = ['nombre_completo' => 'Conductor Prueba', 'ci' => '1234567', 'cargo' => 'Conductor'];
        $conductorId = $this->registro('conductores', $conductor + ['usuario_id' => $usuarioId, 'estado' => false]);

        $casos = [
            ['fuentes-financiamiento', $fuenteId, $fuente],
            ['organismos-financiadores', $organismoId, $organismo],
            ['aperturas-programaticas', $aperturaId, $apertura],
            ['estaciones-servicio', $estacionId, $estacion],
            ['periodos', $periodoId, $periodo],
            ['unidades', $unidadId, $unidad],
            ['vehiculos', $vehiculoId, $vehiculo],
            ['tipos-combustible', $combustibleId, $combustible],
            ['conductores', $conductorId, $conductor],
            ['roles', $rolId, $rol, 'ADMINISTRADOR'],
            ['usuarios', $usuarioId, $usuario, 'ADMINISTRADOR'],
        ];

        foreach ($casos as [$modulo, $id, $datos]) {
            $permitido = in_array($modulo, ['roles', 'usuarios'], true) ? 'ADMINISTRADOR' : 'TECNICO';
            $ruta = route("$modulo.update", $id);
            $tabla = str_replace('-', '_', $modulo);
            foreach ($actores as $rolActor => $actor) {
                if ($rolActor !== $permitido) {
                    $this->actingAs($actor)->put($ruta, $datos + ['estado' => '1'])->assertForbidden();
                }
            }
            $this->actingAs($actores[$permitido]);
            foreach ([1, 0] as $estado) {
                $this->post($ruta, $datos + ['estado' => (string) $estado, '_method' => 'PUT'])
                    ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('success');
                $this->assertSame((bool) $estado, DB::table($tabla)->where('id', $id)->value('estado'), $modulo);
                $this->get(route("$modulo.edit", $id))->assertOk()->assertSee('data-estado-actual="'.$estado.'"', false);
            }
        }

        $this->actingAs($actores['TECNICO']);
        foreach (['unidades' => [$unidadId, $unidad], 'tipos-combustible' => [$combustibleId, $combustible]] as $modulo => [$id, $datos]) {
            $this->put(route("$modulo.update", $id), $datos + ['estado' => '1'])->assertSessionHasNoErrors();
            $this->get(route("$modulo.index"))->assertOk()->assertSee(route("$modulo.destroy", $id), false);
            $this->post(route("$modulo.destroy", $id), ['_method' => 'DELETE'])->assertSessionHas('success');
            $this->assertSame(false, DB::table(str_replace('-', '_', $modulo))->where('id', $id)->value('estado'));
            $this->get(route("$modulo.index"))->assertOk()->assertSee($datos['nombre'])->assertSee('Inactivo');
        }
        $this->put(route('tipos-combustible.update', $combustibleId), $combustible + ['estado' => '1'])->assertSessionHasNoErrors();

        $rutaPrecio = route('precios-combustible.estado', $precioId);
        foreach ($actores as $rolActor => $actor) {
            $this->actingAs($actor);
            if ($rolActor !== 'TECNICO') {
                $this->patch($rutaPrecio, ['estado' => 'ACTIVO'])->assertForbidden();
            }
        }

        $this->actingAs($actores['TECNICO']);
        foreach (['ACTIVO', 'INACTIVO', 'INACTIVO'] as $estado) {
            $this->post($rutaPrecio, ['_method' => 'PATCH', 'estado' => $estado])->assertSessionHasNoErrors()->assertSessionHas('success');
            $this->assertSame($estado, DB::table('precios_combustible')->where('id', $precioId)->value('estado'));
            $this->get(route('precios-combustible.index'))->assertOk()->assertSee($estado === 'ACTIVO' ? 'Desactivar' : 'Activar');
        }

        $admin = $actores['ADMINISTRADOR'];
        $this->actingAs($admin);
        $this->putJson(route('usuarios.update', $admin), ['estado' => 0])->assertUnprocessable()->assertJsonValidationErrors('estado');
        $rutaUsuario = route('usuarios.update', $usuarioId);
        $versionAnterior = Usuario::findOrFail($usuarioId)->version_credenciales;
        foreach ([1, 0] as $estado) {
            $this->put($rutaUsuario, $usuario + ['estado' => (string) $estado])
                ->assertRedirect(route('usuarios.index'))->assertSessionHasNoErrors()->assertSessionHas('success');
            $this->assertSame((bool) $estado, Usuario::findOrFail($usuarioId)->estado);
            $this->get(route('usuarios.index'))->assertOk()
                ->assertSee($estado ? 'ACTIVO' : 'INACTIVO')
                ->assertSee(route('usuarios.show', $usuarioId), false)
                ->assertSee(route('usuarios.edit', $usuarioId), false)
                ->assertDontSee('Desactivar usuario')->assertDontSee('Activar usuario');
        }
        $this->assertSame($versionAnterior + 1, Usuario::findOrFail($usuarioId)->version_credenciales);
        $this->actingAs(Usuario::findOrFail($usuarioId))->withSession(['version_credenciales' => $versionAnterior]);
        $this->getJson(route('perfil.show'))->assertUnauthorized();
        $this->post(route('login.procesar'), ['correo' => $usuario['correo'], 'contrasena' => 'Prueba.Estado.123']);
        $this->assertGuest();

        $this->assertDatabaseHas('conductores', ['id' => $conductorId, 'usuario_id' => $usuarioId]);
        $this->assertDatabaseHas('vehiculos', ['id' => $vehiculoId, 'unidad_id' => $unidadId, 'apertura_programatica_id' => $aperturaId]);
        $this->assertDatabaseHas('aperturas_programaticas', ['id' => $aperturaId, 'fuente_financiamiento_id' => $fuenteId, 'organismo_financiador_id' => $organismoId]);
        $this->assertDatabaseHas('precios_combustible', ['id' => $precioId] + $precio);
    }

    public function test_administrador_registra_usuario_y_regresa_al_listado(): void
    {
        $rolAdmin = $this->registro('roles', ['nombre' => 'ADMINISTRADOR', 'estado' => true]);
        $rolTecnico = $this->registro('roles', ['nombre' => 'TECNICO', 'estado' => true]);
        $admin = Usuario::findOrFail($this->registro('usuarios', [
            'nombre' => 'Admin',
            'correo' => 'admin.registro@example.test',
            'contrasena' => Hash::make('Prueba.Estado.123'),
            'rol_id' => $rolAdmin,
            'estado' => true,
        ]));
        $datos = [
            'nombre' => 'Cuenta nueva',
            'apellido' => 'Prueba',
            'correo' => 'registro@example.test',
            'telefono' => '71234567',
            'contrasena' => 'Prueba.Registro.123',
            'contrasena_confirmation' => 'Prueba.Registro.123',
            'rol_id' => $rolTecnico,
            'estado' => '1',
        ];

        $this->actingAs($admin)->get('/usuarios')->assertOk();
        $this->get('/usuarios/create')->assertOk()->assertSee('data-skip-submit-processing="true"', false);
        $this->post('/usuarios', $datos)
            ->assertRedirect('/usuarios')->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->get('/usuarios')->assertOk()->assertSee($datos['correo']);
        $nuevo = Usuario::where('correo', $datos['correo'])->sole();
        self::assertTrue($nuevo->estado);
        self::assertTrue(Hash::check($datos['contrasena'], $nuevo->contrasena));

        $this->from('/usuarios/create')->post('/usuarios', $datos)
            ->assertRedirect('/usuarios/create')->assertSessionHasErrors('correo');
        $this->get('/usuarios/create')->assertOk()->assertSee('type="submit"', false);
        $this->actingAs($nuevo)->post('/usuarios', $datos)->assertForbidden();
    }

    public function test_inicio_de_sesion_con_contrasena_personal_o_asignada_para_cada_rol(): void
    {
        $roles = [
            'ADMINISTRADOR' => 'usuarios.index',
            'DIRECTOR_ADMINISTRATIVO' => 'dashboard',
            'TECNICO' => 'dashboard',
            'CONDUCTOR' => 'conductor.inicio',
        ];
        $clavePersonal = 'Clave.Personal.Prueba.123';
        $claveNueva = 'Clave.Nueva.Prueba.123';
        $hash = Hash::make($clavePersonal);

        foreach ($roles as $rol => $inicio) {
            $rolId = DB::table('roles')->where('nombre', $rol)->where('estado', true)->value('id')
                ?? $this->registro('roles', ['nombre' => $rol, 'estado' => true]);
            $correo = strtolower($rol).'@auth.example.test';
            $id = $this->registro('usuarios', [
                'nombre' => $rol, 'correo' => $correo, 'contrasena' => $hash,
                'rol_id' => $rolId, 'estado' => true,
            ]);
            $cuenta = Usuario::findOrFail($id);
            if ($rol === 'ADMINISTRADOR') {
                $admin = $cuenta;
            }
            if ($rol === 'CONDUCTOR') {
                $this->registro('conductores', [
                    'usuario_id' => $id, 'nombre_completo' => 'Conductor de prueba',
                    'ci' => '8321456', 'cargo' => 'Conductor', 'estado' => true,
                ]);
            }

            $this->post('/login', ['correo' => $correo, 'contrasena' => $clavePersonal])
                ->assertRedirect(route($inicio));
            $this->get(route($inicio))->assertOk();
            $this->post('/logout')->assertRedirect(route('login'));

            $temporal = app(\App\Services\CredencialesUsuario::class)->restablecer($cuenta, $admin, '127.0.0.1');
            $this->post('/login', ['correo' => $correo, 'contrasena' => $temporal])
                ->assertRedirect(route($inicio));
            $this->get(route($inicio))->assertOk();
            $perfil = $rol === 'CONDUCTOR' ? route('conductor.inicio', ['vista' => 'perfil']) : route('perfil.show');
            $this->put('/cambiar-contrasena', [
                'current_password' => $temporal, 'password' => $claveNueva,
                'password_confirmation' => $claveNueva,
            ])->assertRedirect($perfil)->assertSessionHasNoErrors();
            self::assertFalse($cuenta->fresh()->debe_cambiar_password);
            $this->get(route($inicio))->assertOk();
            $this->get('/login')->assertRedirect(route($inicio));
            $this->post('/logout')->assertRedirect(route('login'));
            $this->post('/login', ['correo' => $correo, 'contrasena' => $temporal])->assertSessionHasErrors('contrasena');
            $this->post('/login', ['correo' => $correo, 'contrasena' => $claveNueva])->assertRedirect(route($inicio));
            $this->post('/logout')->assertRedirect(route('login'));

            DB::table('usuarios')->where('id', $id)->update(['estado' => false]);
            $this->post('/login', ['correo' => $correo, 'contrasena' => $claveNueva])->assertSessionHasErrors('correo');
            $this->assertGuest();
            DB::table('usuarios')->where('id', $id)->update(['estado' => true]);
        }
    }

    private function registro(string $tabla, array $datos): int
    {
        return DB::table($tabla)->insertGetId($datos);
    }
}
