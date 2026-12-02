<?php

use App\Models\Usuario;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

final class RecuperacionContrasenaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance('env', 'testing');
        config([
            'database.default' => 'recuperacion_memoria',
            'database.connections.recuperacion_memoria' => ['driver' => 'sqlite', 'database' => ':memory:'],
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);

        Schema::create('roles', function (Blueprint $tabla) {
            $tabla->id();
            $tabla->string('nombre');
            $tabla->boolean('estado');
        });
        Schema::create('usuarios', function (Blueprint $tabla) {
            $tabla->id();
            $tabla->string('nombre');
            $tabla->string('apellido')->nullable();
            $tabla->string('correo');
            $tabla->string('telefono')->nullable();
            $tabla->string('contrasena');
            $tabla->foreignId('rol_id');
            $tabla->boolean('estado');
            $tabla->boolean('debe_cambiar_password')->default(false);
            $tabla->bigInteger('version_credenciales')->default(0);
            $tabla->rememberToken();
            $tabla->timestamps();
        });
        Schema::create('auditorias', function (Blueprint $tabla) {
            $tabla->id();
            $tabla->foreignId('usuario_id');
            $tabla->string('accion', 50);
            $tabla->string('tabla');
            $tabla->unsignedBigInteger('registro_id');
            $tabla->string('ip')->nullable();
            $tabla->json('datos_anteriores')->nullable();
            $tabla->json('datos_nuevos')->nullable();
            $tabla->text('descripcion')->nullable();
            $tabla->timestamps();
        });
        Schema::create('conductores', function (Blueprint $tabla) {
            $tabla->id();
            $tabla->foreignId('usuario_id')->nullable();
        });
        $roles = ['ADMINISTRADOR', 'CONDUCTOR', 'TECNICO', 'DIRECTOR_ADMINISTRATIVO', 'TECNICO_I', 'TECNICO_II'];
        $hash = Hash::make('ClaveAnterior123');
        foreach ($roles as $indice => $rol) {
            $id = $indice + 1;
            DB::table('roles')->insert(['id' => $id, 'nombre' => $rol, 'estado' => true]);
            DB::table('usuarios')->insert([
                'id' => $id,
                'nombre' => $rol,
                'apellido' => 'Prueba',
                'correo' => "cuenta$id@example.test",
                'contrasena' => $hash,
                'rol_id' => $id,
                'estado' => true,
                'remember_token' => str_repeat('a', 60),
            ]);
        }
    }

    public function test_administrador_cambia_el_acceso_sin_modificar_la_ficha_ni_la_contrasena(): void
    {
        Schema::table('conductores', fn (Blueprint $tabla) => $tabla->boolean('estado')->default(true));
        Schema::create('conductor_vehiculo', function (Blueprint $tabla) {
            $tabla->id();
            $tabla->foreignId('conductor_id');
            $tabla->timestamp('desde');
            $tabla->timestamp('hasta')->nullable();
        });
        DB::table('conductores')->insert([
            ['id' => 1, 'usuario_id' => 2, 'estado' => false],
            ['id' => 2, 'usuario_id' => null, 'estado' => true],
        ]);
        $administrador = Usuario::findOrFail(1);
        $tecnico = Usuario::findOrFail(3);
        $cuenta = Usuario::findOrFail(2);
        $datosLogin = ['correo' => $cuenta->correo, 'contrasena' => 'ClaveAnterior123'];
        $ruta = route('usuarios.update', $cuenta);
        $claveSesion = Auth::guard()->getName();
        $datos = $this->datosEdicion();
        $datos['estado'] = '0';
        $autorizar = route('conductores.autorizar-acceso', 1);

        $this->actingAs($tecnico)->get('/conductores')->assertOk()
            ->assertSee('<td>Activo</td>', false)->assertSee('<td>Sin cuenta</td>', false);

        $this->actingAs($administrador)->get('/usuarios')->assertOk()
            ->assertSee(route('usuarios.show', $cuenta))->assertSee(route('usuarios.edit', $cuenta))
            ->assertDontSee('DESACTIVAR')->assertDontSee('INACTIVO');
        $formulario = $this->get(route('usuarios.edit', $cuenta))->assertOk();
        $this->assertMatchesRegularExpression('/<option\s+value="1"\s+selected>\s+ACTIVO/', $formulario->getContent());
        $this->putJson($ruta, $datos)->assertUnprocessable()->assertJsonValidationErrors('estado');
        $this->postJson($autorizar, ['estado' => '0'])->assertForbidden();
        $this->actingAs($tecnico)->post($autorizar, ['estado' => '0'])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('usuarios', ['id' => 2, 'estado' => true]);
        $this->actingAs($administrador);
        $this->post($ruta, $datos + ['_method' => 'PUT'])
            ->assertRedirect(route('usuarios.index'))->assertSessionHas('success');
        $this->get('/usuarios')->assertOk()->assertSee('INACTIVO')->assertDontSee('ACTIVAR');
        $formulario = $this->get(route('usuarios.edit', $cuenta))->assertOk();
        $this->assertMatchesRegularExpression('/<option\s+value="0"\s+selected>\s+INACTIVO/', $formulario->getContent());
        $this->assertDatabaseHas('conductores', ['id' => 1, 'usuario_id' => 2]);
        $this->assertDatabaseHas('usuarios', ['id' => 2, 'estado' => false, 'nombre' => $cuenta->nombre, 'version_credenciales' => 1, 'remember_token' => null]);
        $this->assertDatabaseHas('auditorias', ['usuario_id' => 1, 'registro_id' => 2, 'accion' => 'DESACTIVAR USUARIO']);
        $this->put($ruta, $datos)->assertRedirect(route('usuarios.index'));
        $this->assertSame(1, DB::table('auditorias')->where('accion', 'DESACTIVAR USUARIO')->count());
        $this->actingAs($tecnico)->get('/conductores')->assertOk()
            ->assertSee('<td>Inactivo</td>', false)->assertSee('<td>Sin cuenta</td>', false);

        Auth::forgetGuards();
        $this->withSession([$claveSesion => 2, 'version_credenciales' => 0])
            ->post(route('conductor.solicitar'))->assertRedirect(route('login'));
        $this->post('/login', $datosLogin)->assertSessionHasErrors('correo');
        $this->assertGuest();

        $datos['estado'] = '1';
        $this->actingAs($tecnico)->post($autorizar, ['estado' => '1'])->assertRedirect()->assertSessionHas('success');
        $this->actingAs($administrador)->post($ruta, $datos + ['_method' => 'PUT'])
            ->assertRedirect(route('usuarios.index'))->assertSessionHas('success');
        $this->get('/usuarios')->assertOk()->assertDontSee('INACTIVO');
        $this->assertDatabaseHas('usuarios', ['id' => 2, 'estado' => true]);
        $this->assertDatabaseHas('auditorias', ['usuario_id' => 1, 'registro_id' => 2, 'accion' => 'ACTIVAR USUARIO']);
        $this->assertSame($cuenta->contrasena, $cuenta->fresh()->contrasena);
        $this->assertDatabaseHas('conductores', ['id' => 1, 'usuario_id' => 2, 'estado' => false]);
        $this->actingAs($tecnico)->get('/conductores')->assertOk()->assertSee('<td>Activo</td>', false);

        Auth::forgetGuards();
        $this->withSession([$claveSesion => 2, 'version_credenciales' => 0])
            ->get('/mi-perfil')->assertRedirect(route('login'));
        $this->post('/login', $datosLogin)->assertRedirect(route('conductor.inicio'));
        $this->assertAuthenticatedAs($cuenta);
    }

    public function test_cambio_de_estado_exige_administrador_y_protege_su_propia_cuenta(): void
    {
        $this->putJson(route('usuarios.update', 2), ['estado' => '0'])->assertUnauthorized();
        $this->actingAs(Usuario::findOrFail(3))->putJson(route('usuarios.update', 2), ['estado' => '0'])->assertForbidden();
        $this->actingAs(Usuario::findOrFail(1))->putJson(route('usuarios.update', 1), ['estado' => '0'])
            ->assertUnprocessable()->assertJsonValidationErrors('estado');
        $this->putJson(route('usuarios.update', 2), ['estado' => 'inválido'] + $this->datosEdicion())
            ->assertUnprocessable()->assertJsonValidationErrors('estado');
        $this->patchJson('/usuarios/2/estado', ['estado' => '0'])->assertNotFound();
        $this->assertDatabaseHas('usuarios', ['id' => 1, 'estado' => true]);
        $this->assertDatabaseHas('usuarios', ['id' => 2, 'estado' => true]);
    }

    public function test_el_login_enlaza_la_recuperacion_publica_sin_solicitudes(): void
    {
        config(['auth.contacto_recuperacion_usuario_id' => 1]);
        DB::table('usuarios')->where('id', 1)->update([
            'nombre' => 'Responsable', 'apellido' => 'Institucional', 'telefono' => '70000000',
        ]);

        $this->get('/login')->assertOk()->assertSee(route('password.request'));
        $this->get('/olvide-contrasena')->assertOk()
            ->assertSee('Responsable Institucional')
            ->assertSee('70000000')
            ->assertSee('Volver al inicio de sesión')
            ->assertDontSee('cuenta1@example.test')
            ->assertDontSee('<form', false);

        DB::table('usuarios')->where('id', 1)->update(['telefono' => '70000001']);
        $this->get('/olvide-contrasena')->assertOk()->assertSee('70000001')->assertDontSee('70000000');
        $this->postJson('/olvide-contrasena')->assertMethodNotAllowed();
        $this->getJson('/solicitudes-contrasena')->assertNotFound();
    }

    public function test_restablecer_y_cambiar_revoca_las_credenciales_anteriores(): void
    {
        $anterior = Usuario::findOrFail(2);
        $cookie = Auth::guard()->getRecallerName();
        $recaller = '2|'.$anterior->getRememberToken().'|'.$anterior->getAuthPassword();
        $sesion = Auth::guard()->getName();

        $respuesta = $this->actingAs(Usuario::findOrFail(1))->put('/usuarios/2/restablecer-contrasena');
        $respuesta->assertOk()->assertSee('se muestra una sola vez');
        self::assertStringContainsString('no-store', $respuesta->headers->get('Cache-Control'));
        self::assertSame(1, preg_match('/<code class="text-break">([a-f0-9]{40})<\/code>/', $respuesta->getContent(), $coincidencias));
        $temporal = $coincidencias[1];
        $usuario = $anterior->fresh();
        self::assertTrue($usuario->debe_cambiar_password);
        self::assertTrue(Hash::check($temporal, $usuario->contrasena));
        self::assertNotSame($anterior->getRememberToken(), $usuario->getRememberToken());
        $this->get('/usuarios/2/restablecer-contrasena')->assertOk()->assertDontSee($temporal);
        $this->assertDatabaseHas('auditorias', [
            'usuario_id' => 1, 'registro_id' => 2, 'accion' => 'RESTABLECER CONTRASEÑA',
            'datos_anteriores' => null, 'datos_nuevos' => null,
        ]);

        Auth::forgetGuards();
        $this->withSession([$sesion => 2, 'version_credenciales' => 0])
            ->get('/mi-conductor')->assertRedirect(route('login'));

        Auth::forgetGuards();
        $this->withCookie($cookie, $recaller)->getJson('/mi-conductor')->assertUnauthorized();
        $this->defaultCookies = [];

        Auth::forgetGuards();
        $this->post('/login', ['correo' => $anterior->correo, 'contrasena' => $temporal])
            ->assertRedirect(route('conductor.inicio'));
        $this->get('/cambiar-contrasena')->assertOk()->assertSee('Contraseña actual');
        $this->getJson('/dashboard')->assertForbidden();

        $nueva = ' Nueva clave de prueba 123 ';
        $this->put('/cambiar-contrasena', [
            'current_password' => $temporal, 'password' => $nueva, 'password_confirmation' => 'distinta',
        ])->assertSessionHasErrors('password')->assertSessionMissing('_old_input.password');
        $this->put('/cambiar-contrasena', [
            'current_password' => $temporal, 'password' => $nueva, 'password_confirmation' => $nueva,
        ])->assertRedirect(route('conductor.inicio', ['vista' => 'perfil']));
        $usuario->refresh();
        self::assertFalse($usuario->debe_cambiar_password);
        self::assertSame(2, $usuario->version_credenciales);
        self::assertTrue(Hash::check($nueva, $usuario->contrasena));

        Auth::forgetGuards();
        $this->post('/login', ['correo' => $usuario->correo, 'contrasena' => $temporal])
            ->assertSessionHasErrors('contrasena');
        $this->post('/login', ['correo' => $usuario->correo, 'contrasena' => $nueva])
            ->assertRedirect(route('conductor.inicio'));
    }

    public function test_solo_administrador_puede_restablecer_y_editar_claves_con_confirmacion(): void
    {
        DB::table('conductores')->insert(['id' => 1, 'usuario_id' => 2]);
        $hash = Usuario::findOrFail(2)->contrasena;
        $this->putJson('/usuarios/2/restablecer-contrasena')->assertUnauthorized();
        foreach ([2, 3, 4, 5, 6] as $id) {
            $this->actingAs(Usuario::findOrFail($id))->putJson('/usuarios/1/restablecer-contrasena')->assertForbidden();
            $this->putJson('/usuarios/2', $this->datosEdicion())->assertForbidden();
        }

        $this->actingAs(Usuario::findOrFail(1));
        $this->get('/usuarios/2/edit')->assertOk()->assertSee('Confirmar nueva contraseña');
        $this->putJson('/usuarios/2', $this->datosEdicion() + ['contrasena' => 'otra clave'])
            ->assertUnprocessable()->assertJsonValidationErrors('contrasena');
        $this->put('/usuarios/2', $this->datosEdicion() + ['contrasena' => '', 'contrasena_confirmation' => ''])
            ->assertRedirect(route('usuarios.index'));
        self::assertSame($hash, Usuario::findOrFail(2)->contrasena);

        $anterior = Usuario::findOrFail(2);
        $temporal = ' Clave manual 123 ';
        $datos = $this->datosEdicion() + ['contrasena' => $temporal, 'contrasena_confirmation' => $temporal];
        $this->put('/usuarios/2', $datos)->assertRedirect(route('usuarios.index'));
        $usuario = $anterior->fresh();
        self::assertTrue(Hash::check($temporal, $usuario->contrasena));
        self::assertTrue($usuario->debe_cambiar_password);
        self::assertSame(1, $usuario->version_credenciales);
        self::assertNotSame($anterior->remember_token, $usuario->remember_token);
        $this->assertDatabaseHas('auditorias', [
            'usuario_id' => 1, 'registro_id' => 2, 'accion' => 'RESTABLECER CONTRASEÑA',
            'datos_anteriores' => null, 'datos_nuevos' => null,
        ]);

        Auth::forgetGuards();
        $this->post('/login', ['correo' => $usuario->correo, 'contrasena' => $temporal])
            ->assertRedirect(route('conductor.inicio'));
        $this->put('/cambiar-contrasena', [
            'current_password' => $temporal, 'password' => 'Nueva clave 234',
            'password_confirmation' => 'Nueva clave 234',
        ])->assertRedirect(route('conductor.inicio', ['vista' => 'perfil']));
    }

    public function test_edicion_del_perfil_sigue_disponible_antes_de_la_migracion(): void
    {
        Schema::table('usuarios', fn (Blueprint $tabla) => $tabla->dropColumn([
            'debe_cambiar_password', 'version_credenciales',
        ]));

        $ruta = route('usuarios.update', 4);
        $datos = [
            'nombre' => 'Director', 'apellido' => 'Prueba', 'correo' => 'cuenta4@example.test',
            'telefono' => '70000000', 'rol_id' => 4, 'estado' => '1',
        ];
        $this->actingAs(Usuario::findOrFail(1))->get(route('usuarios.edit', 4))
            ->assertOk()->assertSee('El cambio de contraseña requiere la migración de control de credenciales.');
        $this->putJson($ruta, $datos + [
            'contrasena' => 'Otra clave', 'contrasena_confirmation' => 'Otra clave',
        ])->assertUnprocessable()->assertJsonValidationErrors('contrasena');
        $this->assertDatabaseHas('usuarios', ['id' => 4, 'telefono' => null]);

        $this->put($ruta, $datos)->assertRedirect(route('usuarios.index'));
        $this->assertDatabaseHas('usuarios', ['id' => 4, 'telefono' => '70000000']);
    }

    public function test_auditoria_separa_los_modulos_y_los_datos_segun_el_rol(): void
    {
        $ruta = route('auditoria.index');
        $operaciones = [
            'solicitudes_vales' => 'APROBAR SOLICITUD',
            'vales_combustible' => 'ANULAR',
            'consumos_vale' => 'CORREGIR CARGA',
            'entregas_policia' => 'CREAR',
            'lotes_vales' => 'ACTUALIZAR',
            'series_correlativas' => 'CONFIGURAR GESTION',
        ];
        foreach ($operaciones as $tabla => $accion) {
            DB::table('auditorias')->insert([
                'usuario_id' => 5, 'accion' => $accion, 'tabla' => $tabla, 'registro_id' => 92,
                'descripcion' => 'Descripción privada de prueba', 'ip' => '192.0.2.45',
                'created_at' => '2026-11-20 09:15:00',
                'datos_nuevos' => json_encode([
                    'numero_vale' => '000092', 'ip' => '198.51.100.18',
                    'datos_conductor' => ['password' => 'secreto-historico'], 'qr_token' => 'qr-historico',
                ]),
            ]);
        }
        foreach (['usuarios' => 'RESTABLECER CONTRASEÑA', 'roles' => 'CAMBIAR PRIVILEGIOS', 'precios_combustible' => 'CAMBIAR PRECIO'] as $tabla => $accion) {
            DB::table('auditorias')->insert([
                'usuario_id' => 1, 'accion' => $accion, 'tabla' => $tabla, 'registro_id' => 91,
            ]);
        }

        $this->actingAs(Usuario::findOrFail(4))->get($ruta)->assertOk()
            ->assertViewHas('porPagina', 30)
            ->assertSee('Auditoría operativa')->assertSee('000092')->assertSee('#92')
            ->assertSee('Todos los módulos')->assertSee('Buscar módulo')
            ->assertSee('value="consumos_vale"', false)
            ->assertDontSee('RESTABLECER CONTRASEÑA')->assertDontSee('CAMBIAR PRIVILEGIOS')->assertDontSee('CAMBIAR PRECIO')
            ->assertDontSee('192.0.2.45')->assertDontSee('198.51.100.18')
            ->assertDontSee('secreto-historico')->assertDontSee('qr-historico')->assertDontSee('Descripción privada de prueba')
            ->assertDontSee('Información técnica')
            ->assertViewHas('tablas', fn ($tablas) => $tablas->sort()->values()->all() === collect(array_keys($operaciones))->sort()->values()->all())
            ->assertViewHas('usuarios', fn ($usuarios) => $usuarios->modelKeys() === [5]);
        $this->get(route('auditoria.index', [
            'tabla' => 'solicitudes_vales', 'usuario_id' => 5,
            'fecha_desde' => '2026-11-20', 'fecha_hasta' => '2026-11-20',
        ]))->assertOk()->assertViewHas('auditorias', fn ($eventos) => $eventos->total() === 1);
        foreach ([['tabla' => 'usuarios'], ['usuario_id' => 1], ['fecha_hasta' => '2026-11-19']] as $filtro) {
            $this->get(route('auditoria.index', $filtro))->assertOk()
                ->assertViewHas('auditorias', fn ($eventos) => $eventos->total() === 0);
        }

        $this->actingAs(Usuario::findOrFail(1))->get($ruta)->assertOk()
            ->assertViewHas('porPagina', 10)
            ->assertSee('Auditoría del sistema')->assertSee('RESTABLECER CONTRASEÑA')->assertSee('CAMBIAR PRIVILEGIOS')
            ->assertSee('192.0.2.45')->assertDontSee('secreto-historico')->assertDontSee('qr-historico')
            ->assertViewHas('auditorias', fn ($eventos) => $eventos->total() === 9);
        $this->get(route('auditoria.index', ['por_pagina' => 30]))->assertOk()
            ->assertViewHas('auditorias', fn ($eventos) => $eventos->perPage() === 30)
            ->assertSee('step="20" value="30" readonly', false);
        foreach ([20, 50, 100] as $cantidad) {
            $this->getJson(route('auditoria.index', ['por_pagina' => $cantidad]))
                ->assertUnprocessable()->assertJsonValidationErrors('por_pagina');
        }

        foreach ([2, 3, 5, 6] as $id) {
            $this->actingAs(Usuario::findOrFail($id))->getJson($ruta)->assertForbidden();
        }
        foreach ([1, 4] as $id) {
            $this->actingAs(Usuario::findOrFail($id))->patchJson($ruta)->assertMethodNotAllowed();
            $this->deleteJson($ruta)->assertMethodNotAllowed();
        }
        $this->assertDatabaseCount('auditorias', 9);

        $this->actingAs(Usuario::findOrFail(1));
        Schema::table('roles', fn (Blueprint $tabla) => $tabla->timestamps());
        \App\Models\Rol::findOrFail(6)->update(['estado' => false]);
        $this->assertDatabaseHas('auditorias', ['tabla' => 'roles', 'accion' => 'ACTUALIZAR', 'registro_id' => 6, 'usuario_id' => 1]);
        $evento = \App\Models\Auditoria::create([
            'usuario_id' => 1, 'tabla' => 'entregas_policia', 'accion' => 'CREAR', 'registro_id' => 10,
            'datos_nuevos' => ['solicitud_token' => 'no-guardar', 'cantidad' => 6],
        ]);
        self::assertSame(['solicitud_token' => '[PROTEGIDO]', 'cantidad' => 6], $evento->fresh()->datos_nuevos);
    }

    public function test_auditoria_presenta_altas_y_ediciones_sin_alterar_eventos_ni_fechas(): void
    {
        $ruta = route('auditoria.index');
        $this->actingAs(Usuario::findOrFail(1));
        foreach ([1 => [], 2 => ['cargo' => 'Cargo anterior'], 3 => null] as $id => $antes) {
            DB::table('auditorias')->insert([
                'usuario_id' => 5, 'tabla' => 'conductores', 'registro_id' => $id,
                'accion' => 'GUARDAR CONDUCTOR',
                'descripcion' => $id === 1 ? 'Descripción completa del primer movimiento' : 'GUARDAR CONDUCTOR',
                'datos_anteriores' => $antes === null ? null : json_encode($antes),
                'datos_nuevos' => json_encode(['cargo' => 'Cargo nuevo']),
                'created_at' => "2026-11-2$id ".($id === 2 ? '23:59:59' : '09:15:00'), 'ip' => '192.0.2.45',
            ]);
        }

        $respuesta = $this->get($ruta)->assertOk()
            ->assertSee('Conductor registrado')->assertSee('Conductor actualizado')->assertSee('Ficha del conductor guardada')
            ->assertSee('Cargo anterior')->assertSee('Cargo nuevo')->assertSee('192.0.2.45')
            ->assertDontSee('name="accion"', false)
            ->assertDontSee('name="buscar"', false)
            ->assertSee('Rango de fechas')
            ->assertSee('flatpickr@4.6.13/dist/flatpickr.min.js', false)
            ->assertSee('name="fecha_desde" value=""', false)->assertSee('name="fecha_hasta" value=""', false);

        $documento = new DOMDocument();
        $documento->loadHTML($respuesta->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($documento);
        $tabla = "//table[contains(@class, 'audit-table')]";
        $modulos = $xpath->query("//select[@name='tabla']/option");
        self::assertSame('Todos los módulos', trim($modulos->item(0)->textContent));
        self::assertSame(2, $modulos->length);
        self::assertSame('conductores', $modulos->item(1)->getAttribute('value'));
        self::assertSame(6, $xpath->query($tabla.'/thead/tr/th')->length);
        self::assertStringNotContainsString('192.0.2.45', $xpath->evaluate('string('.$tabla.')'));
        self::assertStringNotContainsString('Descripción completa del primer movimiento', $xpath->evaluate('string('.$tabla.')'));
        foreach ([3, 2, 1] as $posicion => $id) {
            $destino = $xpath->evaluate('string(('.$tabla.'/tbody/tr/button | '.$tabla.'/tbody/tr/td/button)['.($posicion + 1).']/@data-bs-target)');
            self::assertSame('#auditoriaDetalle'.$id, $destino);
            self::assertStringContainsString('#'.$id, $xpath->evaluate("string(//*[@id='auditoriaDetalle$id'])"));
        }
        $primerDetalle = $xpath->evaluate("string(//*[@id='auditoriaDetalle1'])");
        self::assertStringContainsString('Descripción completa del primer movimiento', $primerDetalle);
        self::assertStringContainsString('192.0.2.45', $primerDetalle);

        $filtros = ['usuario_id' => 5, 'tabla' => 'conductores'];
        $this->get(route('auditoria.index', $filtros + ['fecha_desde' => '2026-11-22', 'fecha_hasta' => '2026-11-22']))
            ->assertOk()->assertViewHas('auditorias', fn ($eventos) => $eventos->total() === 1)
            ->assertSee('name="fecha_desde" value="2026-11-22"', false)
            ->assertSee('23:59:59');
        $this->get(route('auditoria.index', $filtros + ['fecha_desde' => '2026-11-21', 'fecha_hasta' => '2026-11-22']))
            ->assertOk()->assertViewHas('auditorias', fn ($eventos) => $eventos->total() === 2);
        $this->get(route('auditoria.index', ['buscar' => 'criterio-obsoleto']))
            ->assertOk()->assertViewHas('auditorias', fn ($eventos) => $eventos->total() === 3);
        $this->get(route('auditoria.index', ['accion' => 'criterio-obsoleto']))
            ->assertOk()->assertViewHas('auditorias', fn ($eventos) => $eventos->total() === 3
                && !str_contains($eventos->url(2), 'accion='));
        $this->getJson(route('auditoria.index', ['fecha_desde' => '2026-11-23', 'fecha_hasta' => '2026-11-21']))
            ->assertUnprocessable()->assertJsonValidationErrors('fecha_hasta');
        $this->assertDatabaseCount('auditorias', 3);
        $this->assertDatabaseHas('auditorias', ['registro_id' => 2, 'accion' => 'GUARDAR CONDUCTOR', 'descripcion' => 'GUARDAR CONDUCTOR']);
        foreach ([4 => '2026-12-31 23:59:59', 5 => '2027-01-01 00:00:00'] as $id => $fecha) {
            DB::table('auditorias')->insert([
                'usuario_id' => 5, 'tabla' => 'conductores', 'registro_id' => $id,
                'accion' => 'GUARDAR CONDUCTOR', 'created_at' => $fecha,
            ]);
        }
        $this->get(route('auditoria.index', $filtros + ['fecha_desde' => '2026-01-01', 'fecha_hasta' => '2026-12-31']))
            ->assertOk()->assertViewHas('auditorias', fn ($eventos) => $eventos->pluck('registro_id')->all() === [4, 3, 2, 1]);
        $this->get(route('auditoria.index', $filtros + ['fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-12-31']))
            ->assertOk()->assertViewHas('auditorias', fn ($eventos) => $eventos->pluck('registro_id')->all() === [5]);
    }

    public function test_filtro_de_auditoria_lista_cuentas_activas_y_conserva_el_historial_de_inactivos(): void
    {
        DB::table('usuarios')->whereIn('id', [2, 3])->update(['nombre' => 'Ana', 'apellido' => 'Pérez']);
        DB::table('usuarios')->whereIn('id', [2, 4])->update(['estado' => false]);
        foreach (['2026-11-20', '2026-11-21'] as $fecha) {
            DB::table('auditorias')->insert([
                'usuario_id' => 2, 'tabla' => 'lotes_vales', 'accion' => 'CREAR',
                'registro_id' => 1, 'created_at' => $fecha.' 10:00:00',
            ]);
        }
        $this->actingAs(Usuario::findOrFail(1))->get(route('auditoria.index'))->assertOk()
            ->assertViewHas('usuarios', fn ($usuarios) => $usuarios->modelKeys() === [1, 3, 5, 6])
            ->assertViewHas('auditorias', fn ($eventos) => $eventos->total() === 2
                && $eventos->pluck('usuario.id')->all() === [2, 2])
            ->assertSee('Buscar por nombre');
        $this->get(route('auditoria.index', ['usuario_id' => 2]))->assertOk()
            ->assertViewHas('auditorias', fn ($eventos) => $eventos->total() === 2);
        $this->get(route('auditoria.index', [
            'usuario_id' => 2, 'tabla' => 'lotes_vales', 'fecha_desde' => '2026-11-21', 'fecha_hasta' => '2026-11-21',
        ]))->assertOk()->assertViewHas('auditorias', fn ($eventos) => $eventos->total() === 1);

        DB::table('usuarios')->where('id', 2)->update(['estado' => true]);
        $this->get(route('auditoria.index'))->assertOk()
            ->assertViewHas('usuarios', fn ($usuarios) => $usuarios->modelKeys() === [1, 2, 3, 5, 6])
            ->assertSee('Ana Pérez · #2')->assertSee('Ana Pérez · #3');
    }

    public function test_auditoria_conserva_la_cantidad_elegida_y_los_filtros_al_paginar(): void
    {
        DB::table('auditorias')->insert(array_fill(0, 11, [
            'usuario_id' => 1, 'tabla' => 'lotes_vales', 'accion' => 'CREAR', 'registro_id' => 1,
        ]));

        $this->actingAs(Usuario::findOrFail(1));
        $filtros = ['usuario_id' => 1, 'tabla' => 'lotes_vales', 'por_pagina' => 10];
        $respuesta = $this->get(route('auditoria.index', $filtros))->assertOk()
            ->assertViewHas('auditorias', fn ($eventos) => $eventos->count() === 10 && $eventos->total() === 11);

        $this->get($respuesta->viewData('auditorias')->nextPageUrl())->assertOk()
            ->assertViewHas('auditorias', fn ($eventos) => $eventos->currentPage() === 2
                && $eventos->perPage() === 10 && $eventos->count() === 1);

        $this->get(route('auditoria.index'))->assertOk()
            ->assertViewHas('auditorias', fn ($eventos) => $eventos->perPage() === 10);
    }

    public function test_menu_del_administrador_conserva_seguridad_sin_dashboard(): void
    {
        $this->actingAs(Usuario::findOrFail(1))->get(route('usuarios.index'))->assertOk()
            ->assertSee('SEGURIDAD Y CONFIGURACIÓN')
            ->assertSee(route('usuarios.index'))
            ->assertSee(route('roles.index'))
            ->assertSee(route('auditoria.index'))
            ->assertDontSee('href="'.route('dashboard').'"', false);
    }

    public function test_todos_los_roles_activos_pueden_cambiar_su_propia_contrasena(): void
    {
        Schema::table('conductores', fn (Blueprint $tabla) => $tabla->boolean('estado')->default(true));
        Schema::create('conductor_vehiculo', fn (Blueprint $tabla) => $tabla->foreignId('conductor_id'));
        DB::table('conductores')->insert(['usuario_id' => 2, 'estado' => true]);
        $this->get('/cambiar-contrasena')->assertRedirect(route('login'));
        $this->putJson('/cambiar-contrasena')->assertUnauthorized();

        foreach (range(1, 6) as $id) {
            $usuario = Usuario::findOrFail($id);
            DB::table('usuarios')->where('id', $id)->update(['debe_cambiar_password' => true]);
            $perfil = $id === 2 ? route('conductor.inicio', ['vista' => 'perfil']) : route('perfil.show');
            $inicio = route(match ($id) {
                1 => 'usuarios.index',
                2 => 'conductor.inicio',
                default => 'dashboard',
            });
            $anterior = $usuario->getAuthPassword();
            $token = $usuario->getRememberToken();
            $this->withSession(['url.intended' => route('password.cambio.mostrar')])
                ->post('/login', ['correo' => $usuario->correo, 'contrasena' => 'ClaveAnterior123'])
                ->assertRedirect($inicio)
                ->assertSessionMissing('url.intended');
            $this->get('/login')->assertRedirect($inicio);
            $this->get($perfil)->assertOk()->assertSee(route('password.cambio.mostrar'));
            $this->get('/cambiar-contrasena')->assertOk()
                ->assertSee('Contraseña actual')
                ->assertSee('Contraseña nueva')
                ->assertSee('Confirmar contraseña nueva')
                ->assertSee($perfil)
                ->assertDontSee($anterior);

            $datos = [
                'current_password' => 'ClaveAnterior123', 'password' => 'Nueva clave propia 123',
                'password_confirmation' => 'Nueva clave propia 123',
            ];
            if ($id === 1) {
                $this->putJson('/cambiar-contrasena', array_replace($datos, ['current_password' => 'Incorrecta']))
                    ->assertUnprocessable()->assertJsonValidationErrors('current_password');
                $this->putJson('/cambiar-contrasena', array_replace($datos, ['password_confirmation' => 'Distinta']))
                    ->assertUnprocessable()->assertJsonValidationErrors('password');
                $this->putJson('/cambiar-contrasena', array_replace($datos, [
                    'password' => 'ClaveAnterior123', 'password_confirmation' => 'ClaveAnterior123',
                ]))->assertUnprocessable()->assertJsonValidationErrors('password');
                self::assertSame($anterior, $usuario->fresh()->getAuthPassword());
            }

            $this->put('/cambiar-contrasena', $datos + ['usuario_id' => 999])
                ->assertRedirect($perfil)->assertSessionHas('password_success', 'Contraseña actualizada.')
                ->assertSessionHas('version_credenciales', 1);
            $this->get($perfil)->assertOk()->assertSee('Contraseña actualizada.');

            $usuario->refresh();
            self::assertTrue(Hash::check($datos['password'], $usuario->getAuthPassword()));
            self::assertFalse($usuario->debe_cambiar_password);
            self::assertNotSame($token, $usuario->getRememberToken());
            $this->assertDatabaseHas('auditorias', [
                'usuario_id' => $id, 'registro_id' => $id, 'accion' => 'CAMBIAR CONTRASEÑA TEMPORAL',
                'datos_anteriores' => null, 'datos_nuevos' => null,
            ]);
            $this->post('/logout')->assertRedirect(route('login'));
        }

        $sesion = Auth::guard()->getName();
        $recaller = Auth::guard()->getRecallerName();
        Auth::forgetGuards();
        $this->withSession([$sesion => $id, 'version_credenciales' => 0])
            ->get('/cambiar-contrasena')->assertRedirect(route('login'));
        Auth::forgetGuards();
        $this->withCookie($recaller, "$id|$token|$anterior")->getJson('/cambiar-contrasena')->assertUnauthorized();
    }

    public function test_todos_consultan_su_perfil_y_solo_el_administrador_puede_editarlo(): void
    {
        Schema::table('conductores', fn (Blueprint $tabla) => $tabla->boolean('estado')->default(true));
        Schema::create('conductor_vehiculo', fn (Blueprint $tabla) => $tabla->foreignId('conductor_id'));
        DB::table('conductores')->insert(['usuario_id' => 2, 'estado' => true]);
        DB::table('usuarios')->update(['telefono' => '70001234']);

        $this->get(route('perfil.show'))->assertRedirect(route('login'));
        foreach (range(1, 6) as $id) {
            $usuario = Usuario::with('rol')->findOrFail($id);
            $datosOriginales = $usuario->getAttributes();
            $this->actingAs($usuario);

            $perfil = $this->get(route('perfil.show'));
            if ($id === 2) {
                $urlConductor = route('conductor.inicio', ['vista' => 'perfil']);
                $perfil->assertRedirect($urlConductor);
                $perfil = $this->get($urlConductor);
            }
            $perfil->assertOk()
                ->assertSee($usuario->nombre)
                ->assertSee($usuario->apellido)
                ->assertSee($usuario->correo)
                ->assertSee($usuario->telefono)
                ->assertSee($usuario->rol->nombre_visible)
                ->assertSee('Activo')
                ->assertSee('Cambiar contraseña')
                ->assertSee(route('password.cambio.mostrar'));

            $documento = new DOMDocument();
            $documento->loadHTML('<?xml encoding="UTF-8">'.$perfil->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($documento);
            $enlaces = $xpath->query('//li[contains(concat(" ", normalize-space(@class), " "), " user-menu ")]/ul//a');
            self::assertSame(['Mi perfil', 'Cerrar sesión'], array_map(
                fn (DOMNode $enlace) => trim($enlace->textContent),
                iterator_to_array($enlaces),
            ));

            $datos = [
                'nombre' => 'Actualizado',
                'apellido' => 'Prueba',
                'correo' => "perfil$id@example.test",
                'telefono' => '71234567',
                'usuario_id' => 999,
                'rol_id' => 2,
                'permisos' => ['usuarios.update'],
                'estado' => false,
            ];
            if ($id === 1) {
                $perfil->assertSee('Editar mis datos')->assertSee(route('perfil.edit'));
                $this->get(route('perfil.edit'))->assertOk()
                    ->assertSee('Editar mis datos')
                    ->assertDontSee('name="rol_id"', false)
                    ->assertDontSee('name="estado"', false);
                $this->put(route('perfil.update'), $datos)->assertRedirect(route('perfil.show'));
                $datosOriginales = array_replace($datosOriginales, [
                    'nombre' => $datos['nombre'],
                    'correo' => $datos['correo'],
                    'telefono' => $datos['telefono'],
                    'updated_at' => $usuario->fresh()->getRawOriginal('updated_at'),
                ]);
            } else {
                $perfil->assertDontSee('Editar mis datos')->assertDontSee(route('perfil.edit'));
                $this->get('/mi-perfil/editar')->assertForbidden();
                $this->putJson('/mi-perfil', $datos)->assertForbidden();
                $this->post('/mi-perfil', $datos + ['_method' => 'PUT'])->assertForbidden();
                $this->putJson(route('usuarios.update', 1))->assertForbidden();
            }
            self::assertSame($datosOriginales, $usuario->fresh()->getAttributes());
            $this->post(route('logout'))->assertRedirect(route('login'));
            $this->assertGuest();
            $this->get(route('perfil.edit'))->assertRedirect(route('login'));
        }
    }

    private function datosEdicion(): array
    {
        return [
            'conductor_id' => 1, 'correo' => 'cuenta2@example.test',
            'rol_id' => 2, 'estado' => true,
        ];
    }
}
