<?php
require_once __DIR__.'/../../vendor/autoload.php';

use Illuminate\Database\Capsule\Manager;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

final class SolicitudKilometrajeTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_conserva_solicitudes_sin_lectura_y_guarda_kilometraje_nuevo(): void
    {
        $container=new Illuminate\Container\Container;
        Illuminate\Container\Container::setInstance($container);
        $db=new Manager($container);
        $db->addConnection(['driver'=>'sqlite','database'=>':memory:']);
        $db->setAsGlobal();$db->bootEloquent();
        $container->instance('db',$db->getDatabaseManager());
        $container->bind('db.schema',fn()=>$db->schema());
        Facade::clearResolvedInstances();Facade::setFacadeApplication($container);
        $db->schema()->create('solicitudes_vales',function($t){
            $t->id();
            $t->string('motivo');
            $t->string('kilometraje',50)->nullable();
            $t->timestamps();
        });
        Manager::table('solicitudes_vales')->insert(['id'=>1,'motivo'=>'Histórica']);
        self::assertNull(Manager::table('solicitudes_vales')->where('id',1)->value('kilometraje'));
        self::assertSame('Histórica',Manager::table('solicitudes_vales')->where('id',1)->value('motivo'));
        $nueva=App\Models\SolicitudVale::create(['motivo'=>'Nueva','kilometraje'=>'45230.5']);
        self::assertSame('45230.5',$nueva->fresh()->kilometraje);
        self::assertSame(2,Manager::table('solicitudes_vales')->count());
    }
}
