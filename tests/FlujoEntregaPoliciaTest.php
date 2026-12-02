<?php

require_once __DIR__.'/../vendor/autoload.php';

use App\Http\Controllers\EntregaPoliciaController;
use App\Models\EntregaPolicia;
use App\Models\Usuario;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\TestCase;

final class FlujoEntregaPoliciaTest extends TestCase
{
    private $app;

    protected function setUp(): void
    {
        $this->app = require __DIR__.'/../bootstrap/app.php';
        $this->app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        config([
            'database.default' => 'entregas_memoria',
            'database.connections.entregas_memoria' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'session.driver' => 'array',
            'cache.default' => 'array',
        ]);
        DB::purge('entregas_memoria');
        $this->app->make('session')->start();
        Carbon\Carbon::setTestNow(Carbon\Carbon::parse('2026-11-18 12:00', 'America/La_Paz'));

        Schema::connection('entregas_memoria')->create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->boolean('estado')->default(true);
        });
        Schema::connection('entregas_memoria')->create('usuarios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('apellido')->nullable();
            $table->string('correo')->nullable();
            $table->string('contrasena')->nullable();
            $table->foreignId('rol_id');
            $table->boolean('estado')->default(true);
            $table->string('remember_token')->nullable();
            $table->timestamps();
        });
        Schema::connection('entregas_memoria')->create('periodos', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('mes');
            $table->unsignedSmallInteger('anio');
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->boolean('estado')->default(true);
            $table->timestamps();
        });
        Schema::connection('entregas_memoria')->create('series_correlativas', function (Blueprint $table) {
            $table->id();
            $table->string('codigo_serie');
            $table->unsignedSmallInteger('anio');
            $table->unsignedBigInteger('numero_inicial')->default(1);
            $table->unsignedBigInteger('ultimo_numero')->default(0);
            $table->unsignedTinyInteger('relleno')->default(6);
            $table->string('estado')->default('ACTIVA');
            $table->timestamps();
        });
        Schema::connection('entregas_memoria')->create('lotes_vales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('serie_correlativa_id');
            $table->unsignedBigInteger('numero_inicial');
            $table->unsignedBigInteger('numero_final');
            $table->date('fecha_recepcion')->nullable();
            $table->foreignId('periodo_id');
            $table->boolean('estado')->default(true);
            $table->foreignId('usuario_id');
            $table->timestamps();
        });
        Schema::connection('entregas_memoria')->create('entregas_policia', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lote_vale_id')->unique();
            $table->string('contrato', 150);
            $table->string('dependencia', 150);
            $table->string('recibido_por', 150);
            $table->date('fecha_entrega');
            $table->uuid('solicitud_token')->unique();
            $table->foreignId('usuario_id');
            $table->text('observaciones')->nullable();
            $table->timestamps();
        });
        Schema::connection('entregas_memoria')->create('aperturas_programaticas', function (Blueprint $table) {
            $table->id();
            $table->string('codigo');
            $table->boolean('estado')->default(true);
            $table->timestamps();
        });
        Schema::connection('entregas_memoria')->create('tipos_combustible', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->boolean('estado')->default(true);
            $table->timestamps();
        });
        Schema::connection('entregas_memoria')->create('vales_proyectados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('serie_correlativa_id')->nullable();
            $table->unsignedBigInteger('numero_vale');
            $table->date('fecha');
            $table->smallInteger('anio');
            $table->foreignId('vehiculo_id')->nullable();
            $table->foreignId('entrega_policia_id')->nullable();
            $table->foreignId('lote_vale_id')->nullable();
            $table->foreignId('usuario_id');
            $table->foreignId('apertura_programatica_id')->nullable();
            $table->foreignId('tipo_combustible_id')->nullable();
            $table->string('estado');
            $table->timestamps();
        });

        DB::table('roles')->insert(['id' => 1, 'nombre' => 'TECNICO', 'estado' => true]);
        DB::table('usuarios')->insert(['id' => 1, 'nombre' => 'Técnico', 'apellido' => 'Prueba', 'rol_id' => 1, 'estado' => true]);
        DB::table('periodos')->insert(['id' => 1, 'mes' => 11, 'anio' => 2026, 'fecha_inicio' => '2026-11-01', 'fecha_fin' => '2026-11-30', 'estado' => true]);
        DB::table('series_correlativas')->insert(['id' => 1, 'codigo_serie' => 'POL-GAS', 'anio' => 2026, 'numero_inicial' => 1, 'ultimo_numero' => 3, 'relleno' => 6, 'estado' => 'ACTIVA']);
        DB::table('lotes_vales')->insert(['id' => 1, 'serie_correlativa_id' => 1, 'numero_inicial' => 1, 'numero_final' => 3, 'periodo_id' => 1, 'estado' => true, 'usuario_id' => 1]);
        DB::table('aperturas_programaticas')->insert(['id' => 1, 'codigo' => '001', 'estado' => true]);
        DB::table('tipos_combustible')->insert([['id' => 1, 'nombre' => 'GASOLINA', 'estado' => true], ['id' => 2, 'nombre' => 'DIESEL', 'estado' => true]]);
    }

    protected function tearDown(): void
    {
        Carbon\Carbon::setTestNow();
        DB::disconnect('entregas_memoria');
        restore_error_handler();
        restore_exception_handler();
    }

    public function test_registra_todos_los_vales_del_lote_y_rechaza_una_segunda_entrega(): void
    {
        $request = $this->request();
        $formulario = app(EntregaPoliciaController::class)->create();
        self::assertSame([1], $formulario->getData()['lotes']->modelKeys());
        $htmlFormulario = $formulario->with('errors', new \Illuminate\Support\ViewErrorBag())->render();
        foreach (['lote_vale_id', 'recibido_por', 'contrato'] as $campo) {
            self::assertStringContainsString('name="'.$campo.'"', $htmlFormulario);
        }
        foreach (['apertura_programatica_id', 'fuente_financiamiento_id', 'organismo_financiador_id', 'dependencia', 'fecha_entrega', 'usuario_id', 'cantidad_gasolina', 'cantidad_diesel'] as $campo) {
            self::assertStringNotContainsString('name="'.$campo.'"', $htmlFormulario);
        }

        $respuesta = app(EntregaPoliciaController::class)->store($request);

        self::assertSame(1, DB::table('entregas_policia')->count());
        self::assertSame(3, DB::table('vales_proyectados')->count());
        self::assertSame(['2026-11-18'], DB::table('vales_proyectados')->distinct()->pluck('fecha')->all());
        self::assertSame([null], DB::table('vales_proyectados')->distinct()->pluck('apertura_programatica_id')->all());
        self::assertSame([2026], DB::table('vales_proyectados')->distinct()->pluck('anio')->all());
        self::assertSame(3, DB::table('vales_proyectados')->whereNull('vehiculo_id')->count());
        $entrega = EntregaPolicia::with(['loteVale.periodo'])->firstOrFail();
        self::assertSame('2026-11-18', $entrega->fecha_entrega->toDateString());
        self::assertSame(1, (int) $entrega->usuario_id);
        self::assertSame('POLICIA', $entrega->dependencia);
        self::assertSame(3, $entrega->cantidad);
        self::assertSame(route('entregas-policia.index'), $respuesta->getTargetUrl());
        self::assertSame('Lote entregado correctamente a Policía', $respuesta->getSession()->get('success'));

        $listado = app(EntregaPoliciaController::class)->index(Request::create($respuesta->getTargetUrl()));
        self::assertSame([$entrega->id], $listado->getData()['entregas']->getCollection()->modelKeys());
        $htmlLista = $listado->with('errors', new \Illuminate\Support\ViewErrorBag())->render();
        self::assertStringContainsString('Lote entregado correctamente a Policía', $htmlLista);
        self::assertStringContainsString('PRUEBA', $htmlLista);
        self::assertStringContainsString('000001', $htmlLista);
        self::assertStringNotContainsString('class="numero-fila"', $htmlLista);
        self::assertStringNotContainsString('Recibió:', $htmlLista);
        self::assertStringNotContainsString('Año / Rango', $htmlLista);
        self::assertStringContainsString('data-cantidad-entrega="1">3', $htmlLista);
        self::assertStringNotContainsString('name="estado"', $htmlLista);
        self::assertStringNotContainsString('for="anio"', $htmlLista);
        self::assertStringNotContainsString('Aumentar año', $htmlLista);
        self::assertStringNotContainsString('data-mes=""', $htmlLista);
        self::assertStringContainsString('data-mes="todo"', $htmlLista);
        foreach (['mes', 'anio', 'por_pagina'] as $filtro) {
            self::assertStringContainsString('name="'.$filtro.'"', $htmlLista);
        }
        $urlDetalle = route('entregas-policia.show', $entrega);
        $urlImprimir = route('entregas-policia.imprimir', $entrega);
        self::assertStringContainsString($urlDetalle, $htmlLista);
        self::assertStringContainsString($urlImprimir, $htmlLista);
        self::assertStringContainsString('title="Ver" aria-label="Ver"', $htmlLista);
        self::assertStringContainsString('title="Imprimir" aria-label="Imprimir"', $htmlLista);
        $rutaDetalle = $this->app['router']->getRoutes()->match(Request::create($urlDetalle));
        self::assertContains('rol:TECNICO,DIRECTOR_ADMINISTRATIVO', $rutaDetalle->gatherMiddleware());

        $controller = app(EntregaPoliciaController::class);
        $htmlDetalle = $controller->show(Request::create($urlDetalle, 'GET', ['mes' => 11, 'page' => 2]), $entrega)
            ->with('errors', new \Illuminate\Support\ViewErrorBag())->render();
        foreach (['18/11/2026', 'PRUEBA', '2026', '000001', '000003', $entrega->recibido_por, $urlImprimir] as $dato) {
            self::assertStringContainsString($dato, $htmlDetalle);
        }
        self::assertStringContainsString(e(route('entregas-policia.index', ['mes' => 11, 'page' => 2])), $htmlDetalle);
        self::assertSame('entregas-policia.imprimir', $this->app['router']->getRoutes()->match(Request::create($urlImprimir))->getName());
        $impresion = $controller->imprimir($entrega);
        self::assertSame(200, $impresion->getStatusCode());
        self::assertStringContainsString('Entrega física · Contrato PRUEBA', $impresion->getContent());
        self::assertStringContainsString('POL-GAS-2026-000003', $impresion->getContent());

        $filtros = ['mes' => 11, 'anio' => 2026, 'por_pagina' => 10, 'estado' => 'filtro-retirado'];
        $filtradas = $controller->index(Request::create($respuesta->getTargetUrl(), 'GET', $filtros))
            ->getData()['entregas'];
        self::assertSame([$entrega->id], $filtradas->getCollection()->modelKeys());
        self::assertSame(10, $filtradas->perPage());
        self::assertStringContainsString('mes=11&anio=2026&por_pagina=10', $filtradas->url(2));
        self::assertStringNotContainsString('estado=', $filtradas->url(2));

        foreach (['mes' => 10, 'anio' => 2027] as $filtro => $valor) {
            $sinCoincidencias = $controller->index(Request::create(
                $respuesta->getTargetUrl(), 'GET', array_replace($filtros, [$filtro => $valor])
            ));
            self::assertSame(0, $sinCoincidencias->getData()['entregas']->total());
        }

        $actualizacion = $controller->index(Request::create($respuesta->getTargetUrl(), 'GET', [], [], [], [
            'HTTP_ACCEPT' => 'application/json',
        ]))->getData(true);
        self::assertStringContainsString($urlDetalle, $actualizacion['tabla']);
        self::assertStringContainsString($urlImprimir, $actualizacion['tabla']);

        $noviembre = $controller->index(Request::create($respuesta->getTargetUrl(), 'GET', [
            'mes' => 11, 'anio' => 2026, 'por_pagina' => 30,
        ]));
        self::assertSame(30, $noviembre->getData()['entregas']->perPage());
        self::assertSame([$entrega->id], $noviembre->getData()['entregas']->modelKeys());
        $htmlNoviembre = $noviembre->with('errors', new \Illuminate\Support\ViewErrorBag())->render();
        self::assertStringContainsString('Noviembre 2026', $htmlNoviembre);
        self::assertStringContainsString('30 registros', $htmlNoviembre);

        DB::table('entregas_policia')->where('id', $entrega->id)->update(['fecha_entrega' => '2025-11-18']);
        $sinCoincidencias = $controller->index(Request::create($respuesta->getTargetUrl(), 'GET', [
            'mes' => 11, 'anio' => 2026, 'por_pagina' => 30,
        ]));
        self::assertSame(0, $sinCoincidencias->getData()['entregas']->total());
        self::assertStringContainsString('No se encontraron registros', $sinCoincidencias
            ->with('errors', new \Illuminate\Support\ViewErrorBag())->render());
        DB::table('entregas_policia')->where('id', $entrega->id)->update(['fecha_entrega' => '2026-11-18']);

        self::assertCount(0, app(EntregaPoliciaController::class)->create()->getData()['lotes']);

        try {
            app(EntregaPoliciaController::class)->store($this->request('11111111-1111-4111-8111-111111111112'));
            self::fail('No debía aceptar una segunda entrega del mismo lote.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('lote_vale_id', $exception->errors());
        }

        self::assertSame(1, DB::table('entregas_policia')->count());
        self::assertSame(3, DB::table('vales_proyectados')->count());
    }

    public function test_el_enlace_de_detalle_del_lote_abre_la_ficha_y_permite_volver(): void
    {
        $this->request();
        DB::table('lotes_vales')->where('id', 1)->update(['fecha_recepcion' => '2026-11-18']);
        $lote = \App\Models\LoteVale::findOrFail(1);
        $listado = app(\App\Http\Controllers\LoteValeController::class)->index(Request::create('/lotes-vales'))
            ->with('errors', new \Illuminate\Support\ViewErrorBag())->render();

        $url = route('lotes-vales.show', $lote);
        self::assertMatchesRegularExpression(
            '~<a\s+href="'.preg_quote($url, '~').'"\s+class="btn gestion-icon gestion-view gestion-lote-detalle"\s+title="Ver lote"\s+aria-label="Ver lote"\s*>\s*<i class="bi bi-eye" aria-hidden="true"></i>\s*</a>~',
            $listado
        );

        $ruta = $this->app['router']->getRoutes()->match(Request::create($url));
        self::assertSame('lotes-vales.show', $ruta->getName());
        $detalle = app(\App\Http\Controllers\LoteValeController::class)->show($lote)
            ->with('errors', new \Illuminate\Support\ViewErrorBag())->render();
        self::assertStringContainsString('Detalle del lote', $detalle);
        self::assertStringContainsString('18/11/2026', $detalle);
        self::assertStringContainsString('href="'.route('lotes-vales.index').'"', $detalle);
    }

    public function test_el_filtro_de_lotes_exige_un_rango_completo_y_conserva_el_solapamiento(): void
    {
        $this->request();
        $controller = app(\App\Http\Controllers\LoteValeController::class);

        foreach (['000003 - 000020' => [1], '000003-000003' => [1], '000004-000020' => []] as $rango => $lotes) {
            $listado = $controller->index(Request::create('/lotes-vales', 'GET', [
                'numero_vale' => $rango,
                'periodo_id' => 1,
                'estado_lote' => 'disponible',
            ]));

            self::assertSame($lotes, $listado->getData()['lotes']->modelKeys());
        }

        foreach ([
            '000001' => 'Ingrese un rango de vales completo, por ejemplo 000001-000020.',
            '000020-000001' => 'El inicio del rango no puede ser mayor que el final.',
        ] as $rango => $mensaje) {
            try {
                $controller->index(Request::create('/lotes-vales', 'GET', ['numero_vale' => $rango]));
                self::fail('El filtro debía rechazar el valor '.$rango);
            } catch (ValidationException $exception) {
                self::assertSame([$mensaje], $exception->errors()['numero_vale']);
            }
        }
    }

    public function test_el_anio_limita_los_periodos_y_los_lotes_e_ignora_un_periodo_de_otro_anio(): void
    {
        $this->request();
        DB::table('lotes_vales')->where('id', 1)->update(['fecha_recepcion' => '2026-11-18']);
        DB::table('periodos')->insert([
            'id' => 2, 'mes' => 1, 'anio' => 2027, 'fecha_inicio' => '2027-01-01', 'fecha_fin' => '2027-01-31',
        ]);
        DB::table('lotes_vales')->insert([
            'id' => 2, 'serie_correlativa_id' => 1, 'numero_inicial' => 4, 'numero_final' => 6,
            'periodo_id' => 2, 'estado' => true, 'usuario_id' => 1, 'fecha_recepcion' => '2027-01-01',
        ]);
        $controller = app(\App\Http\Controllers\LoteValeController::class);

        $listado = $controller->index(Request::create('/lotes-vales', 'GET', [
            'anio' => '2027', 'periodo_id' => '1', 'estado_lote' => 'disponible', 'numero_vale' => '000001-000005',
        ]))->getData();
        self::assertSame([2, 1], $listado['periodos']->modelKeys());
        self::assertSame([2], $listado['periodosVisibles']->modelKeys());
        self::assertSame([2], $listado['lotes']->modelKeys());
        self::assertNull($listado['periodoSeleccionado']);

        $listado = $controller->index(Request::create('/lotes-vales', 'GET', [
            'anio' => '2026', 'periodo_id' => '1',
        ]))->getData();
        self::assertSame([1], $listado['periodosVisibles']->modelKeys());
        self::assertSame([1], $listado['lotes']->modelKeys());
        self::assertSame(1, $listado['periodoSeleccionado']);

        foreach ([2026 => 1, 2027 => 2] as $anio => $loteId) {
            $gestion = $controller->index(Request::create('/lotes-vales', 'GET', [
                'anio' => $anio, 'mes' => 'todo', 'estado_lote' => 'disponible', 'numero_vale' => '000001-000006',
            ]));
            self::assertSame([$loteId], $gestion->getData()['lotes']->modelKeys());
        }
        $enero2027 = $controller->index(Request::create('/lotes-vales', 'GET', ['anio' => 2027, 'mes' => 1]));
        self::assertSame([2], $enero2027->getData()['lotes']->modelKeys());
        $html = $enero2027->with('errors', new \Illuminate\Support\ViewErrorBag())->render();
        self::assertStringContainsString('Enero 2027', $html);
        self::assertStringContainsString('id="ep-mes-etiqueta" class="form-label d-block">Período</span>', $html);
        self::assertStringNotContainsString('<select name="anio"', $html);
        self::assertStringContainsString('data-mes="todo"', $html);
        self::assertStringNotContainsString('data-mes=""', $html);
        $enero2026 = $controller->index(Request::create('/lotes-vales', 'GET', ['anio' => 2026, 'mes' => 1]));
        self::assertTrue($enero2026->getData()['lotes']->isEmpty());

        $limpio = $controller->index(Request::create('/lotes-vales'));
        self::assertSame([1], $limpio->getData()['lotes']->modelKeys());
        $htmlLimpio = $limpio->with('errors', new \Illuminate\Support\ViewErrorBag())->render();
        self::assertStringContainsString('Todo el año 2026', $htmlLimpio);
        self::assertStringContainsString('href="'.route('lotes-vales.index').'" class="btn gestion-clear"', $html);
        $anioSinPeriodo = $controller->index(Request::create('/lotes-vales', 'GET', ['anio' => 2027]));
        self::assertSame([1], $anioSinPeriodo->getData()['lotes']->modelKeys());

        $vacio = $controller->index(Request::create('/lotes-vales', 'GET', ['mes' => 'todo', 'anio' => '2028']));
        self::assertTrue($vacio->getData()['lotes']->isEmpty());
        self::assertMatchesRegularExpression(
            '~<p id="periodos-sin-registros" class="form-text mb-0" role="status"\s*>\s*No hay períodos registrados~u',
            $vacio->with('errors', new \Illuminate\Support\ViewErrorBag())->render()
        );
    }

    public function test_paginacion_de_entregas_conserva_los_filtros_y_el_orden(): void
    {
        $this->request();
        DB::table('periodos')->insert([
            'id' => 2, 'mes' => 11, 'anio' => 2025, 'fecha_inicio' => '2025-11-01', 'fecha_fin' => '2025-11-30',
        ]);
        $lotes = [];
        $entregas = [];
        foreach (range(1, 28) as $id) {
            $lotes[] = [
                'id' => $id + 1, 'serie_correlativa_id' => 1, 'periodo_id' => $id === 28 ? 2 : 1, 'usuario_id' => 1,
                'numero_inicial' => $id + 3, 'numero_final' => $id + 3,
            ];
            $entregas[] = [
                'id' => $id, 'lote_vale_id' => $id + 1, 'usuario_id' => 1, 'contrato' => 'PRUEBA-'.$id,
                'dependencia' => 'POLICIA', 'recibido_por' => 'Receptor de prueba',
                'fecha_entrega' => match (true) {
                    $id <= 25 => '2026-11-18',
                    $id === 28 => '2025-11-18',
                    default => '2026-10-18',
                },
                'solicitud_token' => (string) \Illuminate\Support\Str::uuid(),
            ];
        }
        DB::table('lotes_vales')->insert($lotes);
        DB::table('entregas_policia')->insert($entregas);

        $controller = app(EntregaPoliciaController::class);
        $consultar = function (array $filtros, array $servidor = []) use ($controller) {
            $peticion = Request::create(route('entregas-policia.index'), 'GET', $filtros, [], [], $servidor);
            $this->app->instance('request', $peticion);

            return $controller->index($peticion);
        };
        $filtros = ['mes' => 11, 'anio' => 2026, 'por_pagina' => 10];
        $ids = [];
        foreach ([1 => 10, 2 => 10, 3 => 5] as $pagina => $cantidad) {
            $listado = $consultar($filtros + ['page' => $pagina])->getData()['entregas'];
            self::assertSame($pagina, $listado->currentPage());
            self::assertSame(3, $listado->lastPage());
            self::assertCount($cantidad, $listado);
            $ids = array_merge($ids, $listado->modelKeys());
        }
        self::assertSame(range(25, 1), $ids);

        $html = $consultar($filtros)->with('errors', new \Illuminate\Support\ViewErrorBag())->render();
        self::assertStringNotContainsString('data-live-results', $html);
        self::assertStringNotContainsString('Actualización automática cada', $html);
        self::assertStringContainsString('Anterior', $html);
        self::assertStringContainsString('Siguiente', $html);
        self::assertStringContainsString('mes=11&amp;anio=2026&amp;por_pagina=10&amp;page=3', $html);

        $json = $consultar($filtros + ['page' => 2], ['HTTP_ACCEPT' => 'application/json'])->getData(true);
        self::assertStringContainsString('aria-current="page">2', $json['paginacion']);
        self::assertStringContainsString('mes=11&amp;anio=2026&amp;por_pagina=10&amp;page=1', $json['paginacion']);

        $todas = $consultar(['anio' => 2025, 'por_pagina' => 10])->getData();
        self::assertSame(28, $todas['entregas']->total());
        self::assertStringNotContainsString('anio=', $todas['entregas']->url(2));
        self::assertArrayNotHasKey('anio', $todas['filtros']);
        $noviembre2025 = $consultar(['mes' => 11, 'anio' => 2025])->getData()['entregas'];
        self::assertSame([28], $noviembre2025->modelKeys());
        $gestion2025 = $consultar(['mes' => 'todo', 'anio' => 2025])->getData()['entregas'];
        self::assertSame([28], $gestion2025->modelKeys());
        $gestion2026 = $consultar(['mes' => 'todo', 'anio' => 2026, 'por_pagina' => 10]);
        self::assertSame(27, $gestion2026->getData()['entregas']->total());
        $htmlGestion = $gestion2026->with('errors', new \Illuminate\Support\ViewErrorBag())->render();
        self::assertStringContainsString('Todo el año 2026', $htmlGestion);
        self::assertStringContainsString('mes=todo&amp;anio=2026&amp;por_pagina=10&amp;page=2', $htmlGestion);

        foreach ([['mes' => 10, 'por_pagina' => 10, 'total' => 2], ['mes' => 11, 'por_pagina' => 30, 'total' => 25]] as $caso) {
            $vista = $consultar(array_replace($filtros, ['mes' => $caso['mes'], 'por_pagina' => $caso['por_pagina']]));
            self::assertSame($caso['total'], $vista->getData()['entregas']->count());
            self::assertStringNotContainsString('Páginas de entregas', $vista
                ->with('errors', new \Illuminate\Support\ViewErrorBag())->render());
        }
    }

    private function request(string $token = '11111111-1111-4111-8111-111111111111'): Request
    {
        Auth::setUser(Usuario::findOrFail(1));
        $request = Request::create('/entregas-policia', 'POST', [
            'lote_vale_id' => 1,
            'contrato' => 'PRUEBA',
            'recibido_por' => 'Agente prueba',
            'solicitud_token' => $token,
        ], [], [], ['HTTP_REFERER' => 'http://localhost/entregas-policia/create']);
        $request->setUserResolver(fn () => Auth::user());
        $request->setLaravelSession($this->app->make('session')->driver());
        $this->app->instance('request', $request);
        Illuminate\Support\Facades\Facade::clearResolvedInstance('request');

        return $request;
    }
}
