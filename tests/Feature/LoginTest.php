<?php

use App\Models\Usuario;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

final class LoginTest extends TestCase
{
    private const CLAVE = 'ClaveDePrueba123';

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('roles', function (Blueprint $tabla) {
            $tabla->id();
            $tabla->string('nombre');
            $tabla->boolean('estado');
        });
        Schema::create('usuarios', function (Blueprint $tabla) {
            $tabla->id();
            $tabla->string('nombre');
            $tabla->string('correo');
            $tabla->string('contrasena');
            $tabla->foreignId('rol_id')->constrained('roles');
            $tabla->boolean('estado');
            $tabla->unsignedBigInteger('version_credenciales');
            $tabla->rememberToken();
            $tabla->timestamps();
        });
    }

    private function cuenta(string $rol = 'TECNICO_I', bool $activo = true, bool $rolActivo = true): Usuario
    {
        $rolId = DB::table('roles')->insertGetId(['nombre' => $rol, 'estado' => $rolActivo]);
        $id = DB::table('usuarios')->insertGetId([
            'nombre' => 'Cuenta de prueba',
            'correo' => "cuenta{$rolId}@example.test",
            'contrasena' => Hash::make(self::CLAVE),
            'rol_id' => $rolId,
            'estado' => $activo,
            'version_credenciales' => 3,
        ]);

        return Usuario::findOrFail($id);
    }

    public function test_formulario_publico_solicita_correo_y_contrasena(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertViewIs('auth.login')
            ->assertSee('name="correo"', false)
            ->assertSee('name="contrasena"', false);
        $this->assertGuest();
    }

    public function test_credenciales_validas_abren_el_panel_y_cierran_la_sesion(): void
    {
        $usuario = $this->cuenta();
        $this->post(route('login.procesar'), [
            'correo' => strtoupper($usuario->correo),
            'contrasena' => self::CLAVE,
        ])->assertRedirectToRoute('dashboard')->assertSessionHas('version_credenciales', 3);
        $this->assertAuthenticatedAs($usuario);

        $this->post(route('logout'))->assertRedirectToRoute('login')
            ->assertSessionMissing('version_credenciales');
        $this->assertGuest();
    }

    public function test_administrador_ingresa_a_usuarios_y_el_enlace_anterior_redirige_al_listado(): void
    {
        $usuario = $this->cuenta('ADMINISTRADOR');
        $this->withSession(['url.intended' => route('dashboard')])
            ->post(route('login.procesar'), ['correo' => $usuario->correo, 'contrasena' => self::CLAVE])
            ->assertRedirectToRoute('usuarios.index')
            ->assertSessionMissing('url.intended');
        $this->assertAuthenticatedAs($usuario);
        $this->get(route('login'))->assertRedirectToRoute('usuarios.index');
        $this->get(route('dashboard'))->assertRedirectToRoute('usuarios.index');
    }

    public function test_conductor_activo_es_dirigido_a_su_bandeja(): void
    {
        $usuario = $this->cuenta('CONDUCTOR');
        $this->post(route('login.procesar'), [
            'correo' => $usuario->correo,
            'contrasena' => self::CLAVE,
        ])->assertRedirectToRoute('conductor.inicio');
        $this->assertAuthenticatedAs($usuario);
    }

    public function test_valida_campos_obligatorios_y_formato_del_correo(): void
    {
        $this->from(route('login'))->post(route('login.procesar'))
            ->assertRedirectToRoute('login')->assertSessionHasErrors(['correo', 'contrasena']);
        $this->from(route('login'))->post(route('login.procesar'), [
            'correo' => 'correo-invalido',
            'contrasena' => self::CLAVE,
        ])->assertRedirectToRoute('login')->assertSessionHasErrors('correo');
        $this->assertGuest();
    }

    public function test_rechaza_correo_desconocido_y_contrasena_incorrecta(): void
    {
        $usuario = $this->cuenta();
        $this->from(route('login'))->post(route('login.procesar'), [
            'correo' => 'desconocido@example.test',
            'contrasena' => self::CLAVE,
        ])->assertRedirectToRoute('login')->assertSessionHasErrors('correo');
        $this->assertGuest();

        $this->from(route('login'))->post(route('login.procesar'), [
            'correo' => $usuario->correo,
            'contrasena' => 'ClaveIncorrecta',
        ])->assertRedirectToRoute('login')->assertSessionHasErrors('contrasena');
        $this->assertGuest();
    }

    public function test_rechaza_cuentas_inactivas_y_roles_inactivos(): void
    {
        foreach ([$this->cuenta(activo: false), $this->cuenta(rolActivo: false)] as $usuario) {
            $this->from(route('login'))->post(route('login.procesar'), [
                'correo' => $usuario->correo,
                'contrasena' => self::CLAVE,
            ])->assertRedirectToRoute('login')->assertSessionHasErrors('correo');
            $this->assertGuest();
        }
    }

    public function test_bloquea_temporalmente_tras_cinco_intentos_fallidos(): void
    {
        $usuario = $this->cuenta();
        $datos = ['correo' => $usuario->correo, 'contrasena' => 'ClaveIncorrecta'];

        $this->freezeTime();
        for ($intento = 0; $intento < 5; $intento++) {
            $this->from(route('login'))->post(route('login.procesar'), $datos)
                ->assertRedirectToRoute('login')->assertSessionHasErrors('contrasena');
        }
        $datos['contrasena'] = self::CLAVE;
        $this->from(route('login'))->post(route('login.procesar'), $datos)
            ->assertRedirectToRoute('login')
            ->assertSessionHasErrors(['correo' => 'Demasiados intentos. Vuelve a intentar en 60 segundos.']);
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post(route('login.procesar'), $datos)->assertRedirectToRoute('dashboard');
        $this->assertAuthenticatedAs($usuario);
    }
}
