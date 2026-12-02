<?php
require_once __DIR__.'/../../vendor/autoload.php';

use App\Models\ValeCombustible;
use PHPUnit\Framework\TestCase;

final class CargaPendienteTest extends TestCase
{
    protected function setUp(): void
    {
        $db=new Illuminate\Database\Capsule\Manager;
        $db->addConnection(['driver'=>'sqlite','database'=>':memory:']);
        $db->setAsGlobal();
        $db->bootEloquent();
    }
    public function test_cargas_actuales_e_historicas_sin_verificacion_admiten_gestion(): void
    {
        foreach(['EMITIDO','COMPLETADO'] as $estado){
            foreach([null,'PENDIENTE','OBSERVADO','VERIFICADO'] as $revision){
                $vale=new ValeCombustible;
                $vale->setRawAttributes(['estado'=>$estado,'consumo_verificacion'=>$revision]);
                self::assertTrue($vale->cargaPendienteDeVerificacion());
            }
        }
    }

    public function test_verificadas_y_anuladas_no_admiten_edicion(): void
    {
        $vale=new ValeCombustible;
        $vale->setRawAttributes(['estado'=>'COMPLETADO','consumo_verificacion'=>'VERIFICADO','consumo_revisado_por'=>8,'consumo_revisado_en'=>'2026-11-16 10:00:00']);
        self::assertFalse($vale->cargaPendienteDeVerificacion());
        foreach(['ANULADO','ASIGNADO','ENTREGADO'] as $estado){
            $vale->setRawAttributes(['estado'=>$estado]);
            self::assertFalse($vale->cargaPendienteDeVerificacion());
        }
    }
}
