<?php

require_once __DIR__.'/../../vendor/autoload.php';

use App\Models\EntregaPolicia;
use App\Models\LoteVale;
use Illuminate\Database\Eloquent\Relations\HasOne;
use PHPUnit\Framework\TestCase;

final class EntregaPoliciaNormalizacionTest extends TestCase
{
    public function test_la_cantidad_de_la_entrega_se_calcula_desde_el_lote(): void
    {
        $lote = new LoteVale;
        $lote->setRawAttributes(['numero_inicial' => 501, 'numero_final' => 891], true);

        $entrega = new EntregaPolicia;
        $entrega->setRelation('loteVale', $lote);

        self::assertSame(391, $entrega->cantidad);
    }

    public function test_un_lote_tiene_una_relacion_de_entrega(): void
    {
        $metodo = new ReflectionMethod(LoteVale::class, 'entregasPolicia');

        self::assertSame(HasOne::class, (string) $metodo->getReturnType());
    }
}
