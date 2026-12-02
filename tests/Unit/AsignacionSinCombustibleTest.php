<?php
require_once __DIR__.'/../../vendor/autoload.php';

use App\Models\{Conductor,ConductorVehiculo,Vehiculo};
use App\Services\AsignarConductorVehiculo;
use Illuminate\Database\Capsule\Manager;
use PHPUnit\Framework\TestCase;

final class AsignacionSinCombustibleTest extends TestCase
{
    protected function setUp(): void
    {
        $db=new Manager;
        $db->addConnection(['driver'=>'sqlite','database'=>':memory:']);
        $db->setAsGlobal();
        $db->bootEloquent();
        $db->schema()->create('conductor_vehiculo',function($t){$t->id();$t->integer('conductor_id');$t->integer('vehiculo_id');$t->boolean('habitual')->default(false);$t->timestamp('desde');$t->timestamp('hasta')->nullable();$t->timestamps();});
    }

    public function test_asignar_no_exige_combustible_y_conserva_vinculo(): void
    {
        $conductor=new Conductor(['estado'=>true]);
        $conductor->id=1;
        $vehiculo=new Vehiculo(['estado'=>true]);
        $vehiculo->id=2;
        (new AsignarConductorVehiculo)->validar($conductor,$vehiculo);
        $asignacion=ConductorVehiculo::create(['conductor_id'=>1,'vehiculo_id'=>2,'desde'=>'2026-11-16 10:00:00']);
        self::assertSame(2,$asignacion->fresh()->vehiculo_id);
        self::assertFalse(Manager::schema()->hasColumn('conductor_vehiculo','tipo_combustible_id'));
        (new AsignarConductorVehiculo)->validar($conductor,$vehiculo);
        self::assertSame(1,ConductorVehiculo::count());
    }

    public function test_conductor_activo_en_otro_vehiculo_puede_trasladarse(): void
    {
        $conductor=new Conductor(['estado'=>true]);$conductor->id=1;
        $vehiculo=new Vehiculo(['estado'=>true]);$vehiculo->id=3;
        ConductorVehiculo::create(['conductor_id'=>1,'vehiculo_id'=>2,'desde'=>'2026-11-16 10:00:00']);
        // La asignación anterior se cierra en guardar(); validar solo confirma que ambos estén habilitados.
        $container=Illuminate\Container\Container::getInstance();
        $translator=new Illuminate\Translation\Translator(new Illuminate\Translation\ArrayLoader,'es');
        $container->instance('validator',new Illuminate\Validation\Factory($translator,$container));
        Illuminate\Support\Facades\Facade::setFacadeApplication($container);
        (new AsignarConductorVehiculo)->validar($conductor,$vehiculo);
        self::assertSame(1,ConductorVehiculo::whereNull('hasta')->count());
    }

    public function test_catalogo_y_autorizacion_funcionan_sin_institucion(): void
    {
        Manager::schema()->create('vehiculos',function($t){$t->id();$t->string('codigo');$t->boolean('estado');});
        Manager::schema()->create('conductores',function($t){$t->id();$t->boolean('estado');});
        Manager::table('conductores')->insert(['id'=>1,'estado'=>true]);
        Manager::table('vehiculos')->insert([
            ['codigo'=>'V-1','estado'=>true],['codigo'=>'V-2','estado'=>true],['codigo'=>'V-3','estado'=>false],
        ]);
        self::assertSame(3,Vehiculo::count());
        self::assertSame(2,Vehiculo::autorizablesPara(Conductor::findOrFail(1))->where('estado',true)->count());
        self::assertFalse(Manager::schema()->hasColumn('vehiculos','institucion'));
    }
}
