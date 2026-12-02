<?php

use App\Http\Controllers\ConductorController;
use App\Http\Controllers\UsuarioController;
use App\Models\Auditoria;
use App\Models\Conductor;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\CredencialesUsuario;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\TestCase;

final class ConductorTelefonoTest extends TestCase
{
    private Usuario $actor;
    private Rol $rol;

    protected function setUp(): void
    {
        parent::setUp();
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        view()->share('errors', new Illuminate\Support\ViewErrorBag());

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre');
            $table->string('descripcion')->nullable();
            $table->boolean('estado')->default(true);
            $table->timestamps();
        });
        Schema::create('usuarios', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre')->nullable();
            $table->string('apellido')->nullable();
            $table->string('correo')->unique();
            $table->string('contrasena');
            $table->foreignId('rol_id');
            $table->boolean('estado')->default(true);
            $table->string('telefono', 20)->nullable();
            $table->string('remember_token')->nullable();
            $table->boolean('debe_cambiar_password')->default(false);
            $table->unsignedBigInteger('version_credenciales')->default(0);
            $table->timestamps();
        });
        Schema::create('vehiculos', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo');
            $table->boolean('estado');
        });
        Schema::create('conductor_vehiculo', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conductor_id');
            $table->foreignId('vehiculo_id');
            $table->timestamp('hasta')->nullable();
        });
        Schema::create('conductores', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->unique();
            $table->string('ci', 20)->unique();
            $table->string('cargo', 150);
            $table->boolean('estado')->default(true);
            $table->string('nombre_completo', 200)->nullable();
            $table->string('categoria_licencia', 10)->nullable();
            $table->string('telefono', 8)->nullable();
            $table->timestamps();
        });
        Schema::create('auditorias', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('usuario_id')->nullable();
            $table->string('accion', 50);
            $table->string('tabla', 100);
            $table->unsignedBigInteger('registro_id');
            $table->json('datos_anteriores')->nullable();
            $table->json('datos_nuevos')->nullable();
            $table->string('ip', 45)->nullable();
            $table->text('descripcion')->nullable();
            $table->timestamps();
        });

        $rolId = DB::table('roles')->insertGetId(['nombre' => 'TECNICO', 'estado' => true]);
        $userId = DB::table('usuarios')->insertGetId([
            'nombre' => 'Técnico', 'apellido' => 'Prueba', 'correo' => 'tecnico@example.test',
            'contrasena' => 'hash', 'rol_id' => $rolId, 'estado' => true,
        ]);

        $this->rol = (new Rol())->forceFill(['id' => $rolId, 'nombre' => 'TECNICO', 'estado' => true]);
        $this->actor = (new Usuario())->forceFill(['id' => $userId, 'estado' => true, 'rol_id' => $rolId]);
        $this->actor->setRelation('rol', $this->rol);
        Auth::guard()->setUser($this->actor);
    }

    protected function tearDown(): void
    {
        Auth::guard()->logout();
        DB::purge('sqlite');
        restore_error_handler();
        restore_exception_handler();
        parent::tearDown();
    }

    public function test_phone_is_saved_updated_and_displayed_as_text(): void
    {
        $controller = new ConductorController();
        self::assertStringContainsString('name="telefono"', $controller->create()->render());
        $create = Illuminate\Http\Request::create('/conductores', 'POST', [
            'nombre_completo' => 'Ana Conductora', 'ci' => '0123456', 'cargo' => 'Operadora',
            'telefono' => '01234567', 'categoria_licencia' => ' b ', 'estado' => '1',
        ]);
        $create->setUserResolver(fn () => $this->actor);
        $controller->store($create);

        $conductor = Conductor::firstOrFail();
        self::assertSame('01234567', $conductor->telefono);
        self::assertIsString($conductor->telefono);
        self::assertSame('B', $conductor->categoria_licencia);

        $update = Illuminate\Http\Request::create('/conductores/'.$conductor->id, 'PUT', [
            'nombre_completo' => 'Ana Conductora', 'ci' => '0123456', 'cargo' => 'Operadora',
            'telefono' => '76543210', 'categoria_licencia' => 'C', 'estado' => '1',
        ]);
        $update->setUserResolver(fn () => $this->actor);
        $controller->update($update, $conductor);

        $conductor = Conductor::with('usuario')->findOrFail($conductor->id);
        self::assertSame('76543210', $conductor->telefono_contacto);
        self::assertSame('C', $conductor->categoria_licencia);

        $editView = $controller->edit($conductor);
        self::assertStringContainsString('value="76543210"', $editView->render());
        self::assertStringContainsString('value="C" selected', $editView->render());

        $conductor->setRelation('asignacionActiva', null);
        $conductor->setRelation('autorizaciones', collect());
        $html = view('conductores.show', ['conductor' => $conductor, 'vehiculos' => collect()])->render();
        self::assertStringContainsString('76543210', $html);
        self::assertStringContainsString('<dt>Categoría de licencia</dt><dd>C</dd>', $html);
    }

    public function test_existing_user_phone_is_used_without_copying_to_conductor(): void
    {
        $userId = DB::table('usuarios')->insertGetId([
            'nombre' => 'Luis', 'apellido' => 'Chofer', 'correo' => 'luis@example.test',
            'contrasena' => 'hash', 'rol_id' => $this->rol->id, 'estado' => true, 'telefono' => '70001122',
        ]);
        $id = DB::table('conductores')->insertGetId([
            'usuario_id' => $userId, 'ci' => '7654321', 'cargo' => 'Conductor', 'estado' => true,
            'nombre_completo' => 'Luis Chofer', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $conductor = Conductor::with('usuario')->findOrFail($id);
        self::assertSame('70001122', $conductor->telefono_contacto);
        self::assertNull($conductor->telefono);
    }

    public function test_linked_conductor_contact_can_change_without_editing_the_account(): void
    {
        $userId = DB::table('usuarios')->insertGetId([
            'nombre' => 'Marta', 'apellido' => 'Chofer', 'correo' => 'marta@example.test',
            'contrasena' => 'hash', 'rol_id' => $this->rol->id, 'estado' => true, 'telefono' => '70001122',
        ]);
        $conductorId = DB::table('conductores')->insertGetId([
            'usuario_id' => $userId, 'ci' => '7654322', 'cargo' => 'Conductora', 'estado' => true,
            'nombre_completo' => 'Marta Chofer', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $conductor = Conductor::findOrFail($conductorId);
        $request = Illuminate\Http\Request::create('/conductores/'.$conductorId, 'PUT', [
            'nombre_completo' => 'Marta Chofer', 'ci' => '7654322', 'cargo' => 'Conductora',
            'telefono' => '76543210', 'estado' => '0',
        ]);
        $request->setUserResolver(fn () => $this->actor);
        (new ConductorController())->update($request, $conductor);

        self::assertSame('70001122', DB::table('usuarios')->where('id', $userId)->value('telefono'));
        self::assertTrue(Usuario::findOrFail($userId)->estado);
        self::assertTrue($conductor->fresh()->estado);
        self::assertSame('76543210', DB::table('conductores')->where('id', $conductorId)->value('telefono'));
        self::assertSame('76543210', Conductor::with('usuario')->findOrFail($conductorId)->telefono_contacto);
    }

    public function test_usuarios_conserva_el_telefono_en_la_ficha_al_crear_y_editar(): void
    {
        $conductorId = DB::table('conductores')->insertGetId([
            'ci' => '7654323', 'cargo' => 'Conductor', 'telefono' => '01234567', 'estado' => true,
            'nombre_completo' => 'Mario Conductor', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $rolConductorId = DB::table('roles')->insertGetId(['nombre' => 'CONDUCTOR', 'estado' => true]);
        $rolAdminId = DB::table('roles')->insertGetId(['nombre' => 'ADMINISTRADOR', 'estado' => true]);
        $adminId = DB::table('usuarios')->insertGetId([
            'nombre' => 'Admin', 'apellido' => 'Prueba', 'correo' => 'admin@example.test',
            'contrasena' => 'hash', 'rol_id' => $rolAdminId, 'estado' => true,
        ]);
        $admin = Usuario::with('rol')->findOrFail($adminId);
        Auth::guard()->setUser($admin);

        $controller = new UsuarioController();
        $html = $controller->create()->render();
        self::assertStringContainsString('data-telefono="01234567"', $html);
        self::assertStringContainsString('data-dato-conductor="telefono" readonly', $html);

        $request = Illuminate\Http\Request::create('/usuarios', 'POST', [
            'conductor_id' => $conductorId, 'rol_id' => $rolConductorId,
            'nombre' => 'valor ignorado', 'apellido' => '', 'correo' => 'mario@example.test',
            'contrasena' => 'ClaveSegura123', 'contrasena_confirmation' => 'ClaveSegura123', 'telefono' => '99999999',
        ]);
        $request->setUserResolver(fn () => $admin);
        $controller->store($request);

        $linked = Conductor::with('usuario')->findOrFail($conductorId);
        self::assertSame('Mario', $linked->usuario->nombre);
        self::assertSame('Conductor', $linked->usuario->apellido);
        self::assertNull($linked->usuario->telefono);
        self::assertSame('01234567', $linked->telefono);
        self::assertSame('01234567', $linked->telefono_contacto);
        self::assertTrue($linked->estado);
        self::assertSame('Inactivo', $linked->estado_cuenta_visible);
        self::assertStringNotContainsString('data-telefono="01234567"', $controller->create()->render());

        $credenciales = new CredencialesUsuario();
        $html = $controller->edit($linked->usuario, $credenciales)->render();
        self::assertStringContainsString('data-telefono="01234567"', $html);
        self::assertStringContainsString('id="ficha-nombre" value="Mario"', $html);

        $update = Illuminate\Http\Request::create('/usuarios/'.$linked->usuario_id, 'PUT', [
            'conductor_id' => $conductorId, 'rol_id' => $rolConductorId, 'estado' => '1',
            'correo' => 'mario.nuevo@example.test', 'nombre' => 'Cambio inválido', 'telefono' => '99999999',
        ]);
        $update->setUserResolver(fn () => $admin);
        try {
            $controller->update($update, $linked->usuario, $credenciales);
            self::fail('La activación necesita autorización técnica.');
        } catch (Illuminate\Validation\ValidationException $exception) {
            self::assertArrayHasKey('estado', $exception->errors());
        }

        $autorizar = Illuminate\Http\Request::create('/conductores/'.$linked->id.'/autorizar-acceso', 'POST', ['estado' => '1']);
        $autorizar->setUserResolver(fn () => $this->actor);
        Auth::guard()->setUser($this->actor);
        (new ConductorController())->autorizarAcceso($autorizar, $linked);
        self::assertFalse($linked->usuario->fresh()->estado);
        self::assertSame($this->actor->id, $linked->usuario->autorizacionEstadoConductor()->usuario_id);

        Auth::guard()->setUser($admin);
        $controller->update($update, $linked->usuario, $credenciales);

        $cuenta = $linked->usuario->fresh();
        self::assertSame('mario.nuevo@example.test', $cuenta->correo);
        self::assertSame('Mario', $cuenta->nombre);
        self::assertNull($cuenta->telefono);
        self::assertSame('01234567', $linked->fresh()->telefono);
        self::assertTrue($cuenta->estado);
        self::assertSame('Activo', $linked->fresh()->estado_cuenta_visible);
        self::assertNull($cuenta->autorizacionEstadoConductor());

        $autorizar->merge(['estado' => '0']);
        Auth::guard()->setUser($this->actor);
        (new ConductorController())->autorizarAcceso($autorizar, $linked);
        self::assertTrue($cuenta->fresh()->estado);

        Auth::guard()->setUser($admin);
        $update->merge(['estado' => '0']);
        $controller->update($update, $cuenta, $credenciales);
        self::assertFalse($cuenta->fresh()->estado);
        self::assertSame('Inactivo', $linked->fresh()->estado_cuenta_visible);
        self::assertSame(1, $cuenta->fresh()->version_credenciales);
        $cambios = Auditoria::where('tabla', 'usuarios')->where('registro_id', $cuenta->id)
            ->whereIn('accion', ['ACTIVAR USUARIO', 'DESACTIVAR USUARIO'])->orderBy('id')->get();
        self::assertSame(['ACTIVAR USUARIO', 'DESACTIVAR USUARIO'], $cambios->pluck('accion')->all());
        foreach ($cambios as $cambio) {
            self::assertSame($admin->id, $cambio->usuario_id);
            self::assertNotNull($cambio->created_at);
        }

        $request->merge(['correo' => 'segunda@example.test']);
        try {
            $controller->store($request);
            self::fail('La misma ficha no debe generar una segunda cuenta.');
        } catch (Illuminate\Validation\ValidationException $exception) {
            self::assertArrayHasKey('conductor_id', $exception->errors());
        }
        self::assertFalse(Usuario::where('correo', 'segunda@example.test')->exists());

        $otra = Conductor::create(['ci' => '7654324', 'cargo' => 'Conductora', 'nombre_completo' => 'Ana Conductora', 'estado' => true]);
        self::assertSame('Sin cuenta', $otra->estado_cuenta_visible);
        $update->merge(['conductor_id' => $otra->id]);
        try {
            $controller->update($update, $cuenta, $credenciales);
            self::fail('La cuenta no debe vincularse a una segunda ficha.');
        } catch (Illuminate\Validation\ValidationException $exception) {
            self::assertArrayHasKey('conductor_id', $exception->errors());
        }
        self::assertNull($otra->fresh()->usuario_id);
        self::assertSame($cuenta->id, $linked->fresh()->usuario_id);

        $normal = Illuminate\Http\Request::create('/usuarios', 'POST', [
            'rol_id' => $this->rol->id, 'nombre' => 'Inicial', 'apellido' => 'Técnico',
            'telefono' => '+591 76543210', 'correo' => 'normal@example.test', 'estado' => '1',
            'contrasena' => 'ClaveSegura123', 'contrasena_confirmation' => 'ClaveSegura123',
        ]);
        $controller->store($normal);
        $cuentaNormal = Usuario::where('correo', 'normal@example.test')->firstOrFail();
        self::assertSame('+591 76543210', $cuentaNormal->telefono);
        self::assertNull($cuentaNormal->conductor);

        $conversion = Illuminate\Http\Request::create('/usuarios/'.$cuentaNormal->id, 'PUT', [
            'rol_id' => $rolConductorId, 'conductor_id' => $otra->id,
            'correo' => 'normal@example.test', 'estado' => '1',
        ]);
        $conversion->setUserResolver(fn () => $admin);
        $controller->update($conversion, $cuentaNormal, $credenciales);
        self::assertSame($cuentaNormal->id, $otra->fresh()->usuario_id);
        self::assertSame('Ana', $cuentaNormal->fresh()->nombre);
        self::assertNull($cuentaNormal->fresh()->telefono);
    }

    public function test_phone_is_optional_and_rejects_values_that_are_not_eight_digits(): void
    {
        $controller = new ConductorController();
        $request = Illuminate\Http\Request::create('/conductores', 'POST', [
            'nombre_completo' => 'Conductor Sin Teléfono', 'ci' => '1234567',
            'cargo' => 'Operador', 'estado' => '1',
        ]);
        $request->setUserResolver(fn () => $this->actor);
        $controller->store($request);
        self::assertNull(Conductor::firstOrFail()->telefono);
        self::assertNull(Conductor::firstOrFail()->categoria_licencia);

        $invalid = Illuminate\Http\Request::create('/conductores', 'POST', [
            'nombre_completo' => 'Conductor Teléfono Inválido', 'ci' => '1234568',
            'cargo' => 'Operador', 'telefono' => '1234567', 'estado' => '1',
        ]);
        $invalid->setUserResolver(fn () => $this->actor);

        try {
            $controller->store($invalid);
            self::fail('El teléfono debe contener ocho dígitos.');
        } catch (Illuminate\Validation\ValidationException $exception) {
            self::assertArrayHasKey('telefono', $exception->errors());
        }
    }

    public function test_categoria_fuera_del_catalogo_se_rechaza_al_crear_y_editar(): void
    {
        $controller = new ConductorController();
        $conductor = Conductor::create([
            'nombre_completo' => 'Ana Conductora', 'ci' => '0123456',
            'cargo' => 'Operadora', 'categoria_licencia' => 'A', 'estado' => true,
        ]);
        $datos = ['nombre_completo' => 'Ana Conductora', 'cargo' => 'Operadora', 'categoria_licencia' => 'X', 'estado' => '1'];

        $alta = Illuminate\Http\Request::create('/conductores', 'POST', $datos + ['ci' => '1234567']);
        $edicion = Illuminate\Http\Request::create('/conductores/'.$conductor->id, 'PUT', $datos + ['ci' => $conductor->ci]);
        foreach ([fn () => $controller->store($alta), fn () => $controller->update($edicion, $conductor)] as $guardar) {
            try {
                $guardar();
                self::fail('Se aceptó una categoría fuera del catálogo.');
            } catch (Illuminate\Validation\ValidationException $exception) {
                self::assertArrayHasKey('categoria_licencia', $exception->errors());
            }
        }
        self::assertSame('A', $conductor->fresh()->categoria_licencia);
        self::assertSame(1, Conductor::count());
    }
}
