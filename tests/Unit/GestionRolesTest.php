<?php

use App\Models\Auditoria;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Schema;

final class GestionRolesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance('env', 'testing');

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'session.driver' => 'array',
        ]);

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('nombre')->unique();
            $table->string('descripcion')->nullable();
            $table->boolean('estado');
            $table->timestamps();
        });
        Schema::create('usuarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rol_id')->constrained('roles');
            $table->boolean('estado');
            $table->timestamps();
        });
        Schema::create('auditorias', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->string('accion');
            $table->string('tabla');
            $table->unsignedBigInteger('registro_id');
            $table->json('datos_anteriores')->nullable();
            $table->json('datos_nuevos')->nullable();
            $table->string('ip')->nullable();
            $table->text('descripcion')->nullable();
            $table->timestamps();
        });
    }

    public function test_administrador_crea_consulta_edita_y_cambia_el_estado_de_un_rol_libre(): void
    {
        $admin = $this->rol('ADMINISTRADOR');
        $responsable = $this->usuario($admin);
        $this->actingAs($responsable);

        $this->get(route('roles.index'))->assertOk()->assertSee('Nuevo rol')->assertSee('Editar');
        $this->get(route('roles.create'))->assertOk();
        $this->get(route('roles.show', $admin))->assertOk()->assertSee('POST /roles');
        $this->post(route('roles.store'), [
            'nombre' => 'INVENTARIO',
            'descripcion' => 'Rol de catálogo',
            'estado' => '1',
        ])->assertRedirect(route('roles.index'));

        $rol = Rol::where('nombre', 'INVENTARIO')->firstOrFail();
        $this->get(route('roles.show', $rol))->assertOk()->assertSee('Este rol no tiene acceso');
        $this->get(route('roles.edit', $rol))->assertOk()->assertSee('Guardar cambios')->assertSee('readonly', false);
        $this->patchJson(route('roles.update', $rol), [
            'nombre' => 'ARCHIVO', 'descripcion' => 'Cambio rechazado',
        ])->assertUnprocessable()->assertJsonValidationErrors('nombre');
        self::assertSame('Rol de catálogo', $rol->fresh()->descripcion);
        $this->patch(route('roles.update', $rol), [
            'descripcion' => 'Descripción actualizada',
            'estado' => '0',
        ])->assertRedirect(route('roles.index'));
        self::assertSame('INVENTARIO', $rol->fresh()->nombre);
        self::assertSame('Descripción actualizada', $rol->fresh()->descripcion);
        self::assertFalse($rol->fresh()->estado);

        $this->patch(route('roles.update', $rol), [
            'descripcion' => 'Descripción actualizada', 'estado' => '0',
        ])->assertRedirect(route('roles.index'));
        $evento = Auditoria::where('tabla', 'roles')->where('registro_id', $rol->id)
            ->where('accion', 'ACTUALIZAR')->sole();
        self::assertEquals($responsable->id, $evento->usuario_id);
        self::assertSame('Rol de catálogo', $evento->datos_anteriores['descripcion']);
        self::assertSame('Descripción actualizada', $evento->datos_nuevos['descripcion']);
        self::assertTrue((bool) $evento->datos_anteriores['estado']);
        self::assertFalse((bool) $evento->datos_nuevos['estado']);
        self::assertNotNull($evento->created_at);

        $this->patch(route('roles.update', $rol), ['estado' => '1'])->assertRedirect(route('roles.index'));
        self::assertTrue($rol->fresh()->estado);
        $this->deleteJson(route('roles.show', $rol))->assertStatus(405);
    }

    public function test_otros_roles_y_administradores_inactivos_no_pueden_gestionar_roles(): void
    {
        $objetivo = $this->rol('ARCHIVO');
        foreach (['DIRECTOR_ADMINISTRATIVO', 'TECNICO', 'CONDUCTOR', 'ENCARGADO_POLICIA', 'ARCHIVO'] as $nombre) {
            $rol = $nombre === $objetivo->nombre ? $objetivo : $this->rol($nombre);
            $this->verificarGestionDenegada($this->usuario($rol), $objetivo);
        }

        $this->verificarGestionDenegada($this->usuario($this->rol('ADMINISTRADOR'), false), $objetivo);
        self::assertSame('ARCHIVO', $objetivo->fresh()->nombre);
        self::assertFalse(Rol::where('nombre', 'NUEVO')->exists());
    }

    public function test_protege_identidades_institucionales_y_roles_con_usuarios(): void
    {
        $admin = $this->rol('ADMINISTRADOR');
        $responsable = $this->usuario($admin);
        $this->actingAs($responsable);
        $this->patchJson(route('roles.update', $admin), ['descripcion' => 'Seguridad'])
            ->assertRedirect(route('roles.index'));

        foreach ([$admin, $this->rol('DIRECTOR_ADMINISTRATIVO'), $this->rol('TECNICO_I'),
            $this->rol('TECNICO_II'), $this->rol('CONDUCTOR')] as $protegido) {
            $this->patchJson(route('roles.update', $protegido), ['nombre' => 'OTRO'])
                ->assertUnprocessable()->assertJsonValidationErrors('nombre');
            $respuesta = $this->patchJson(route('roles.update', $protegido), ['estado' => false]);
            if ($protegido->is($admin)) {
                $respuesta->assertUnprocessable()->assertJsonValidationErrors([
                    'estado' => 'Debe conservar al menos un administrador activo.',
                ]);
            } else {
                $respuesta->assertRedirect(route('roles.index'));
            }
            self::assertSame($protegido->nombre, $protegido->fresh()->nombre);
            self::assertSame($protegido->is($admin), $protegido->fresh()->estado);
        }

        $conductor = Rol::where('nombre', 'CONDUCTOR')->firstOrFail();
        $this->get(route('roles.edit', $conductor))->assertOk()
            ->assertSee('ACTIVO')->assertSee('INACTIVO')->assertDontSee('El estado de este rol institucional está protegido.');
        $this->postJson(route('usuarios.store'), ['rol_id' => $conductor->id])
            ->assertUnprocessable()->assertJsonValidationErrors('rol_id');
        $this->patchJson(route('roles.update', $conductor), ['estado' => true])->assertRedirect(route('roles.index'));
        $usuarioConductor = $this->usuario($conductor);
        $this->patchJson(route('roles.update', $conductor), ['estado' => false])
            ->assertUnprocessable()->assertJsonValidationErrors([
                'estado' => 'No se puede desactivar este rol porque tiene usuarios activos.',
            ]);
        $usuarioConductor->update(['estado' => false]);
        $this->patchJson(route('roles.update', $conductor), ['estado' => false])->assertRedirect(route('roles.index'));
        $this->assertDatabaseHas('usuarios', ['id' => $usuarioConductor->id, 'rol_id' => $conductor->id, 'estado' => false]);
        $evento = Auditoria::where('tabla', 'roles')->where('registro_id', $conductor->id)->latest('id')->firstOrFail();
        self::assertEquals($responsable->id, $evento->usuario_id);
        self::assertTrue((bool) $evento->datos_anteriores['estado']);
        self::assertFalse((bool) $evento->datos_nuevos['estado']);
        self::assertNotNull($evento->created_at);

        $rol = $this->rol('ARCHIVO');
        $usuario = $this->usuario($rol);
        $this->patchJson(route('roles.update', $rol), ['estado' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('estado');

        $rol->update(['estado' => false]);
        $this->get(route('roles.edit', $rol))->assertOk()->assertSee('INACTIVO');
        $this->patchJson(route('roles.update', $rol), ['estado' => true])->assertRedirect(route('roles.index'));
        self::assertTrue($rol->fresh()->estado);

        $usuario->update(['estado' => false]);
        $this->patchJson(route('roles.update', $rol), ['nombre' => 'OTRO'])
            ->assertUnprocessable()->assertJsonValidationErrors('nombre');
        $this->patchJson(route('roles.update', $rol), ['estado' => false])->assertRedirect(route('roles.index'));

        $this->postJson(route('roles.store'), ['nombre' => 'tecnico', 'estado' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('nombre');
        $this->postJson(route('roles.store'), ['nombre' => ' archivo ', 'estado' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('nombre');
        $this->patchJson(route('roles.update', $rol), ['permisos' => ['administrador']])
            ->assertUnprocessable()->assertJsonValidationErrors('permisos');
    }

    private function verificarGestionDenegada(Usuario $usuario, Rol $objetivo): void
    {
        $this->actingAs($usuario);
        $this->getJson(route('roles.create'))->assertForbidden();
        $this->postJson(route('roles.store'), ['nombre' => 'NUEVO', 'estado' => true])->assertForbidden();
        $this->getJson(route('roles.edit', $objetivo))->assertForbidden();
        $this->patchJson(route('roles.update', $objetivo), ['nombre' => 'NUEVO'])->assertForbidden();
    }

    private function rol(string $nombre): Rol
    {
        return Rol::create(['nombre' => $nombre, 'estado' => true]);
    }

    private function usuario(Rol $rol, bool $estado = true): Usuario
    {
        return Usuario::create(['rol_id' => $rol->id, 'estado' => $estado]);
    }
}
