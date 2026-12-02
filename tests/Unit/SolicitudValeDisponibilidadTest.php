<?php
require_once __DIR__.'/../../vendor/autoload.php';

use App\Services\SolicitudValeService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Capsule\Manager;
use PHPUnit\Framework\TestCase;

final class SolicitudValeDisponibilidadTest extends TestCase
{
    public function test_reglas_y_limites_de_bolivia(): void
    {
        $container=new Illuminate\Container\Container;
        Illuminate\Container\Container::setInstance($container);
        $container->instance('config',new Illuminate\Config\Repository([
            'app'=>['timezone'=>'UTC'],
            'solicitudes_vales'=>['restringir_dias'=>true],
        ]));
        $db=new Manager($container);
        $db->addConnection(['driver'=>'sqlite','database'=>':memory:']);
        $db->setAsGlobal();
        $db->bootEloquent();
        $db->schema()->create('conductor_vehiculo', function ($t) {
            $t->id();
            $t->integer('conductor_id');
        });
        $db->schema()->create('solicitudes_vales', function ($t) {
            $t->id();
            $t->integer('autorizacion_id');
            $t->integer('vale_id')->nullable();
            $t->string('estado');
        });
        $db->schema()->create('vales_proyectados', function ($t) {
            $t->id();
            $t->string('estado');
            $t->string('consumo_verificacion')->nullable();
            $t->integer('consumo_revisado_por')->nullable();
            $t->timestamp('consumo_revisado_en')->nullable();
        });
        $service = new SolicitudValeService;
        try {
            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-17 03:59:59', 'UTC'));
            $lunes = $service->disponibilidadSolicitud(1);
            self::assertTrue($lunes['permitida']);
            self::assertSame('2026-11-16', $lunes['fecha']);
            self::assertSame('2026-11-19', $lunes['proxima_fecha']);
            self::assertSame('jueves', $lunes['proximo_dia']);

            CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-17 04:00:00', 'UTC'));
            $martes = $service->disponibilidadSolicitud(1);
            self::assertFalse($martes['permitida']);
            self::assertSame('2026-11-17', $martes['fecha']);
            self::assertSame('2026-11-19', $martes['proxima_fecha']);
            self::assertStringStartsWith(SolicitudValeService::MENSAJE_DIAS, $martes['mensaje']);
        } finally {
            CarbonImmutable::setTestNow();
        }
    }
}
