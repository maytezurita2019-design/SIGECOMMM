<?php

use App\Http\Controllers\AperturaProgramaticaController;
use App\Models\AperturaProgramatica;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\TestCase;

final class AperturaProgramaticaUnicidadTest extends TestCase
{
    private AperturaProgramaticaController $controller;

    protected function setUp(): void
    {
        parent::setUp();

        $app = require __DIR__.'/../../bootstrap/app.php';
        try {
            $app->make(Kernel::class)->bootstrap();
        } finally {
            restore_error_handler();
            restore_exception_handler();
        }
        $app->instance('request', Request::create('http://localhost'));
        $app['redirect']->setSession(new Store('prueba', new ArraySessionHandler(120)));
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        foreach (['fuentes_financiamiento', 'organismos_financiadores'] as $tabla) {
            Schema::create($tabla, function (Blueprint $table): void {
                $table->id();
                $table->boolean('estado');
            });
            DB::table($tabla)->insert([
                ['id' => 1, 'estado' => true],
                ['id' => 2, 'estado' => true],
                ['id' => 3, 'estado' => false],
            ]);
        }

        Schema::create('aperturas_programaticas', function (Blueprint $table): void {
            $table->id();
            $table->string('codigo', 50);
            $table->foreignId('fuente_financiamiento_id');
            $table->foreignId('organismo_financiador_id');
            $table->boolean('estado');
            $table->timestamps();
        });

        $this->controller = new AperturaProgramaticaController();
    }

    public function test_permite_repetir_codigo_si_cambia_la_fuente_o_el_organismo(): void
    {
        $this->controller->store($this->solicitud("  ap - 001\t"));
        $this->controller->store($this->solicitud('AP-001', fuente: 2));
        $this->controller->store($this->solicitud('AP-001', organismo: 2));

        self::assertSame(['AP-001', 'AP-001', 'AP-001'], AperturaProgramatica::orderBy('id')->pluck('codigo')->all());
    }

    public function test_rechaza_duplicado_de_un_codigo_historico_con_espacios_y_minusculas(): void
    {
        AperturaProgramatica::create($this->solicitud(" aP\t-001 ")->all());

        $this->comprobarDuplicado(fn () => $this->controller->store($this->solicitud('AP-001')));

        self::assertSame(1, AperturaProgramatica::count());
    }

    public function test_edicion_excluye_el_registro_actual_y_conserva_sus_relaciones_inactivas(): void
    {
        $apertura = AperturaProgramatica::create($this->solicitud(' AP-001 ', fuente: 3, organismo: 3)->all());

        $this->controller->update($this->solicitud(' ap-001 ', fuente: 3, organismo: 3, metodo: 'PUT'), $apertura);

        self::assertSame('AP-001', $apertura->refresh()->codigo);
    }

    public function test_edicion_rechaza_la_combinacion_de_otro_registro(): void
    {
        $this->controller->store($this->solicitud('AP-001'));
        $apertura = AperturaProgramatica::create($this->solicitud('AP-001', fuente: 2)->all());

        $this->comprobarDuplicado(fn () => $this->controller->update($this->solicitud('ap -001', metodo: 'PUT'), $apertura));

        self::assertSame(2, $apertura->refresh()->fuente_financiamiento_id);
    }

    private function solicitud(string $codigo, int $fuente = 1, int $organismo = 1, string $metodo = 'POST'): Request
    {
        return Request::create('/', $metodo, [
            'codigo' => $codigo,
            'fuente_financiamiento_id' => $fuente,
            'organismo_financiador_id' => $organismo,
            'estado' => true,
        ]);
    }

    private function comprobarDuplicado(Closure $guardar): void
    {
        try {
            $guardar();
            self::fail('Se aceptó una combinación duplicada');
        } catch (ValidationException $e) {
            self::assertSame([
                'codigo' => ['Ya existe una apertura programática con el mismo código, fuente de financiamiento y organismo financiador'],
            ], $e->errors());
        }
    }
}
