<?php
require_once __DIR__.'/../../vendor/autoload.php';

use App\Http\Controllers\{SolicitudValeController,ValeCombustibleController,CargaConductorController,ConductorController,UnidadController,VehiculoController};
use App\Models\{Usuario,SolicitudVale,ValeCombustible,NumeracionVale,Conductor,Unidad,Vehiculo};
use App\Services\{SolicitudValeService,RevisionConsumoVale};
use App\Services\AsignarConductorVehiculo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB,Schema};
use PHPUnit\Framework\TestCase;

/** Controladores y servicios reales; base efímera, sin migraciones ni escrituras en PostgreSQL. */
final class FlujoSolicitudesGamsTest extends TestCase
{
    private $app;

    protected function setUp(): void
    {
        $this->app=require __DIR__.'/../../bootstrap/app.php';
        $this->app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        $base = $this->name() === 'test_envios_solapados' ? 'file:sigecom-solicitudes?mode=memory&cache=shared' : ':memory:';
        config(['database.default'=>'flujo_memoria','database.connections.flujo_memoria'=>['driver'=>'sqlite','database'=>$base,'prefix'=>''],'session.driver'=>'array','cache.default'=>'array']);
        $this->app->make('session')->start();
        Carbon\Carbon::setTestNow(Carbon\Carbon::parse('2026-11-16 12:00','America/La_Paz'));
        Carbon\CarbonImmutable::setTestNow(Carbon\CarbonImmutable::parse('2026-11-16 12:00','America/La_Paz'));
        $tablas=[
            'roles'=>'nombre estado',
            'usuarios'=>'nombre apellido correo telefono contrasena rol_id estado remember_token',
            'conductores'=>'nombre_completo usuario_id ci cargo estado telefono categoria_licencia',
            'unidades'=>'nombre',
            'fuentes_financiamiento'=>'codigo nombre estado',
            'organismos_financiadores'=>'codigo nombre estado',
            'aperturas_programaticas'=>'codigo nombre estado fuente_financiamiento_id organismo_financiador_id',
            'vehiculos'=>'codigo placa tipo marca estado unidad_id apertura_programatica_id detalle_asignacion_predeterminado capacidad_tanque_litros',
            'tipos_combustible'=>'nombre estado',
            'precios_combustible'=>'tipo_combustible_id precio_unitario fecha_inicio fecha_fin estado usuario_id',
            'estaciones_servicio'=>'nombre estado',
            'periodos'=>'nombre',
            'partes_diarios'=>'vehiculo_id fecha presentado',
            'entregas_policia'=>'estado',
            'series_correlativas'=>'codigo_serie institucion combustible anio ultimo_numero relleno estado bloqueada_en',
            'lotes_vales'=>'serie_correlativa_id numero_final',
            'conductor_vehiculo'=>'conductor_id vehiculo_id desde hasta habitual autorizado_por',
            'solicitudes_vales'=>'autorizacion_id tipo_combustible_id conductor_nombre_snapshot conductor_ci_snapshot conductor_cargo_snapshot unidad_id_snapshot unidad_nombre_snapshot operacion_id operacion_huella motivo observaciones kilometraje estado revisado_por revisado_en motivo_revision vale_id',
            'vales_proyectados'=>'serie_correlativa_id entrega_policia_id lote_vale_id numero_vale anio fecha tipo_combustible_id estacion_servicio_id lugar_entrega vehiculo_id apertura_programatica_id kilometraje observacion detalle_asignacion usuario_id estado conductor_nombre conductor_ci conductor_cargo periodo_id cantidad_litros precio_unitario total numero_factura fecha_carga consumo_reportado_por consumo_verificacion consumo_enviado_en consumo_revisado_por consumo_revisado_en consumo_observacion total_factura comprobante_consumo motivo_anulacion fecha_anulacion',
            'auditorias'=>'usuario_id accion tabla registro_id datos_anteriores datos_nuevos ip descripcion',
        ];
        foreach($tablas as $tabla=>$campos)Schema::create($tabla,function($t)use($campos){
            $t->id();foreach(explode(' ',$campos) as $campo){
                if(str_ends_with($campo,'_id') || in_array($campo,['anio','ultimo_numero','relleno','numero_vale','numero_final','revisado_por','consumo_revisado_por','consumo_reportado_por']))$t->integer($campo)->nullable();
                else $t->text($campo)->nullable();
            }$t->timestamps();
        });
        DB::table('roles')->insert([['id'=>1,'nombre'=>'TECNICO_I','estado'=>1],['id'=>2,'nombre'=>'CONDUCTOR','estado'=>1]]);
        DB::table('usuarios')->insert([['id'=>1,'nombre'=>'Técnico','apellido'=>'I','rol_id'=>1,'estado'=>1],['id'=>2,'nombre'=>'Conductor','apellido'=>'Uno','rol_id'=>2,'estado'=>1],['id'=>3,'nombre'=>'Conductor','apellido'=>'Dos','rol_id'=>2,'estado'=>1]]);
        DB::table('unidades')->insert(['id'=>1,'nombre'=>'Unidad']);
        DB::table('conductores')->insert([['id'=>1,'usuario_id'=>2,'ci'=>'1234567','cargo'=>'Chofer','estado'=>1],['id'=>2,'usuario_id'=>3,'ci'=>'7654321','cargo'=>'Chofer','estado'=>1]]);
        DB::table('aperturas_programaticas')->insert(['id'=>1,'codigo'=>'001','estado'=>1]);
        DB::table('vehiculos')->insert([['id'=>1,'codigo'=>'V-1','placa'=>'111AAA','unidad_id'=>1,'apertura_programatica_id'=>1,'estado'=>1],['id'=>2,'codigo'=>'V-2','placa'=>'222BBB','unidad_id'=>1,'apertura_programatica_id'=>1,'estado'=>1]]);
        DB::table('conductor_vehiculo')->insert(['id'=>1,'conductor_id'=>1,'vehiculo_id'=>1,'desde'=>'2026-11-01','hasta'=>null]);
        DB::table('tipos_combustible')->insert([['id'=>1,'nombre'=>'GASOLINA','estado'=>1],['id'=>2,'nombre'=>'DIESEL','estado'=>1]]);
        foreach([1,2] as $tipo)DB::table('precios_combustible')->insert(['tipo_combustible_id'=>$tipo,'precio_unitario'=>'7.00','fecha_inicio'=>'2026-01-01','estado'=>'ACTIVO']);
        DB::table('estaciones_servicio')->insert(['id'=>1,'nombre'=>'Estación','estado'=>1]);
        foreach(['GAMS-GAS','GAMS-DIE','POL-GAS'] as $i=>$serie)DB::table('series_correlativas')->insert(['id'=>$i+1,'codigo_serie'=>$serie,'anio'=>2026,'ultimo_numero'=>0,'relleno'=>6,'estado'=>'ACTIVA']);
    }

    protected function tearDown(): void
    {
        Carbon\Carbon::setTestNow();Carbon\CarbonImmutable::setTestNow();
        DB::disconnect('flujo_memoria');
        restore_error_handler();restore_exception_handler();
    }

    private function request(string $url,array $datos=[],int $usuario=1,string $metodo='POST'): Request
    {
        Auth::setUser(Usuario::findOrFail($usuario));
        $r=Request::create($url,$metodo,$datos,[],[],['HTTP_REFERER'=>'http://localhost/solicitudes-vales']);
        $r->setUserResolver(fn()=>Auth::user());$r->setLaravelSession($this->app->make('session')->driver());
        $this->app->instance('request',$r);Illuminate\Support\Facades\Facade::clearResolvedInstance('request');
        return $r;
    }

    private function bloqueado(callable $accion): void
    {
        try{$accion();self::fail('La operación debía ser rechazada.');}
        catch(Illuminate\Validation\ValidationException $e){self::assertNotEmpty($e->errors());}
        catch(Symfony\Component\HttpKernel\Exception\HttpException $e){self::assertContains($e->getStatusCode(),[403,404,409,422]);}
    }

    private function crearTablaDeAvisos(): void
    {
        Schema::create('notifications', function ($table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function test_avisos_se_publican_al_confirmar_y_solo_el_destinatario_puede_leerlos(): void
    {
        $this->crearTablaDeAvisos();
        DB::table('roles')->insert(['id' => 3, 'nombre' => 'DIRECTOR_ADMINISTRATIVO', 'estado' => 1]);
        DB::table('usuarios')->insert([
            ['id' => 4, 'nombre' => 'Director', 'rol_id' => 3, 'estado' => 1],
            ['id' => 5, 'nombre' => 'Técnico inactivo', 'rol_id' => 1, 'estado' => 0],
        ]);
        $service = new SolicitudValeService;
        $avisos = app(\App\Services\AvisosSistema::class);
        $entrada = ['autorizacion_id' => 1, 'tipo_combustible_id' => 1, 'kilometraje' => '12345', 'operacion_id' => 'solicitud-prueba'];
        $this->request('/mis-solicitudes', $entrada, 2);
        DB::beginTransaction();
        $service->solicitar(1, $entrada);
        self::assertSame(0, DB::table('notifications')->count());
        DB::rollBack();
        self::assertSame(0, DB::table('notifications')->count());

        DB::beginTransaction();
        $solicitud = $service->solicitar(1, $entrada);
        self::assertSame(0, DB::table('notifications')->count());
        DB::commit();
        self::assertSame($solicitud->id, $service->solicitar(1, $entrada)->id);
        self::assertSame(1, DB::table('notifications')->count());
        self::assertSame(1, (int) DB::table('notifications')->value('notifiable_id'));

        $this->request('/solicitudes-vales/'.$solicitud->id);
        $service->revisar($solicitud->id, false, 'Sin justificación');
        self::assertSame(0, $avisos->bandeja(Usuario::findOrFail(1))['no_leidas']);
        self::assertTrue($avisos->bandeja(Usuario::findOrFail(1), true)['historial'][0]['leida']);
        self::assertNull($solicitud->fresh()->vale_id);
        $conductor = Usuario::findOrFail(2);
        $bandeja = $avisos->bandeja($conductor);
        [$rechazo] = $bandeja['avisos'];
        self::assertSame('Tu solicitud de vale fue rechazada', $rechazo['titulo']);
        self::assertStringNotContainsString('GAMS-', $rechazo['mensaje']);
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $portal = (new ConductorController)->portal($this->request('/conductor', [], 2, 'GET'))->render();
        self::assertStringContainsString('driver-status-rechazada">Rechazada</span>', $portal);
        self::assertStringContainsString('<span class="driver-row-action driver-vale-no-asignado text-muted">No asignado</span>', $portal);
        $historial = (new SolicitudValeController)->index($this->request('/mis-solicitudes', [], 2, 'GET'))
            ->render();
        self::assertStringContainsString('driver-status-rechazada">Rechazada</span>', $historial);
        $controller = new \App\Http\Controllers\NotificacionController;
        $json = $this->request('/notificaciones', [], 2, 'GET');
        $json->headers->set('Accept', 'application/json');
        self::assertSame([$rechazo['id']], $controller->index($json)->getData(true)['avisos_sonoros']);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        try {
            $controller->leer($this->request('/notificaciones', [], 3), $rechazo['id']);
        } finally {
            $controller->leer($this->request('/notificaciones', [], 2), $rechazo['id']);
            self::assertSame(0, $avisos->bandeja($conductor)['no_leidas']);
            $leidas = $avisos->bandeja($conductor, true);
            self::assertSame(0, $leidas['no_leidas']);
            self::assertTrue($leidas['historial'][0]['leida']);
        }
    }

    public function test_alerta_kilometraje_solo_compara_lecturas_numericas_del_mismo_vehiculo(): void
    {
        $this->crearTablaDeAvisos();
        DB::table('vales_proyectados')->insert([
            ['vehiculo_id' => 1, 'kilometraje' => '25000', 'created_at' => '2026-11-14 12:00:00'],
            ['vehiculo_id' => 1, 'kilometraje' => '1,500', 'created_at' => '2026-11-15 10:00:00'],
            ['vehiculo_id' => 1, 'kilometraje' => 'No funciona', 'created_at' => '2026-11-15 12:00:00'],
            ['vehiculo_id' => 2, 'kilometraje' => '90000', 'created_at' => '2026-11-15 12:00:00'],
        ]);
        $service = new SolicitudValeService;
        $avisos = app(\App\Services\AvisosSistema::class);
        $tecnico = Usuario::findOrFail(1);
        foreach (['12.500', '12,500', '12500.5', '-100'] as $invalido) {
            $entrada = ['autorizacion_id' => 1, 'tipo_combustible_id' => 1, 'kilometraje' => $invalido];
            try {
                (new SolicitudValeController)->store($this->request('/mis-solicitudes', $entrada, 2), $service);
                self::fail('La solicitud debe rechazar un kilometraje inválido.');
            } catch (Illuminate\Validation\ValidationException $error) {
                self::assertSame(Vehiculo::MENSAJE_KILOMETRAJE, $error->errors()['kilometraje'][0]);
            }
        }
        self::assertFalse(SolicitudVale::exists());
        foreach (['25000', 'No funciona', '24500'] as $indice => $kilometraje) {
            $fecha = Carbon\CarbonImmutable::parse('2026-11-16 12:00', 'America/La_Paz')->addDays([0, 3, 7][$indice]);
            Carbon\Carbon::setTestNow($fecha);
            Carbon\CarbonImmutable::setTestNow($fecha);
            $entrada = ['autorizacion_id'=>1, 'tipo_combustible_id'=>1, 'kilometraje'=>$kilometraje, 'operacion_id'=>'km-'.$indice];
            $this->request('/mis-solicitudes', $entrada, 2);
            $solicitud = $service->solicitar(1, $entrada);
            self::assertSame('PENDIENTE', $solicitud->estado);
            self::assertSame($kilometraje, $solicitud->fresh()->kilometraje);
            self::assertSame($solicitud->id, $service->solicitar(1, $entrada)->id);
            if ($indice < 2) {
                DB::table('solicitudes_vales')->where('id', $solicitud->id)->update(['estado' => 'RECHAZADA']);
            }
        }
        $alertas = collect($avisos->bandeja($tecnico, true)['historial']);
        self::assertCount(1, $alertas->where('categoria', 'pendiente'));
        $alerta = $alertas->where('categoria', 'kilometraje')->sole();
        self::assertStringContainsString('111AAA', $alerta['mensaje']);
        self::assertStringContainsString('Anterior: 25000 km', $alerta['mensaje']);
        self::assertStringContainsString('Nuevo: 24500 km', $alerta['mensaje']);
        self::assertStringContainsString('solicitud_id=', $alerta['destino']);
        $solicitudAlerta = (int) explode(':', $alerta['clave'])[1];
        $this->request('/solicitudes-vales/'.$solicitudAlerta);
        $service->revisar($solicitudAlerta, true, null);
        self::assertNull($tecnico->notifications()->findOrFail($alerta['id'])->read_at);
        (new \App\Http\Controllers\NotificacionController)->abrir($this->request('/notificaciones', [], 1), $alerta['id']);
        self::assertNotNull($tecnico->notifications()->findOrFail($alerta['id'])->read_at);
        self::assertSame(0, $avisos->bandeja($tecnico)['no_leidas']);
    }

    public function test_emision_busca_la_ultima_lectura_numerica_elegible_del_vehiculo(): void
    {
        foreach ([
            [1, '2026-11-10', '25000', 'EMITIDO'],
            [1, '2026-11-11', '1.500', 'EMITIDO'],
            [1, '2026-11-12', 'No funciona', 'EMITIDO'],
            [1, '2026-11-13', '90000', 'ANULADO'],
            [2, '2026-11-14', '80000', 'EMITIDO'],
        ] as [$vehiculo, $fecha, $lectura, $estado]) {
            DB::table('vales_proyectados')->insert([
                'vehiculo_id' => $vehiculo, 'fecha' => $fecha, 'kilometraje' => $lectura, 'estado' => $estado,
            ]);
        }

        $controlador = new ValeCombustibleController;
        $validar = new ReflectionMethod($controlador, 'validarKilometrajeAnterior');
        try {
            $validar->invoke($controlador, 1, '24500');
            self::fail('Una lectura inferior debe bloquear la emisión.');
        } catch (Illuminate\Validation\ValidationException $error) {
            self::assertStringContainsString('24.500 km', $error->errors()['kilometraje'][0]);
            self::assertStringContainsString('25.000 km', $error->errors()['kilometraje'][0]);
        }
        self::assertNull($validar->invoke($controlador, 1, '25000'));
    }

    public function test_capacidad_alerta_solo_cuando_hay_exceso_o_falta_referencia(): void
    {
        $servicio = new RevisionConsumoVale;
        $vale = new ValeCombustible;
        $vehiculo = new \App\Models\Vehiculo(['capacidad_tanque_litros' => '60']);
        $vale->setRelation('vehiculo', $vehiculo);
        foreach (['50', '60'] as $litros) {
            $vale->cantidad_litros = $litros;
            self::assertNull($servicio->advertenciaCapacidad($vale));
        }
        $vale->cantidad_litros = '75';
        self::assertSame('Advertencia: los 75 litros reportados superan la capacidad registrada del tanque (60 litros). Verifique la cantidad ingresada.', $servicio->advertenciaCapacidad($vale));
        $vehiculo->capacidad_tanque_litros = null;
        self::assertSame('No hay una capacidad del tanque registrada para este vehículo.', $servicio->advertenciaCapacidad($vale));
    }

    public function test_numero_visible_no_altera_numero_oficial(): void
    {
        foreach ([
            ['GAMS-GAS', 4, 6, 'GAMS_GAS-000004'],
            ['GAMS-DIE', 1, 7, 'GAMS_DIE-0000001'],
            ['POL-GAS', 1, 6, 'POL_GAS-000001'],
        ] as [$codigo, $correlativo, $digitos, $visible]) {
            $vale = new ValeCombustible;
            $vale->forceFill(['id' => 42, 'anio' => 2026, 'numero_vale' => $correlativo]);
            $serie = new \App\Models\SerieCorrelativa;
            $serie->forceFill(['codigo_serie' => $codigo, 'relleno' => $digitos]);
            $vale->setRelation('serieCorrelativa', $serie);

            self::assertSame($visible, $vale->numero_vale_visible);
            self::assertSame($codigo.'-2026-'.str_pad((string) $correlativo, $digitos, '0', STR_PAD_LEFT), $vale->numero_vale_completo);
            self::assertSame(route('vales-combustible.show', 42), route('vales-combustible.show', $vale));
        }
    }

    public function test_opciones_del_reporte_individual_usan_la_fecha_de_carga_y_el_combustible(): void
    {
        foreach ([
            [1, 1, '2026-11-01', '2026-10-31', 'COMPLETADO', 'VERIFICADO'],
            [2, 1, '2026-10-31', '2026-11-01', 'COMPLETADO', 'VERIFICADO'],
            [3, 1, '2026-11-01', '2026-11-30', 'COMPLETADO', 'VERIFICADO'],
            [4, 2, '2026-11-01', '2026-12-01', 'COMPLETADO', 'VERIFICADO'],
            [5, 2, '2026-11-01', '2026-11-01', 'ANULADO', 'PENDIENTE'],
            [6, 2, '2026-11-01', '2026-11-01', 'EMITIDO', 'PENDIENTE'],
            [7, 2, '2026-11-01', null, 'COMPLETADO', 'VERIFICADO'],
        ] as [$numero, $vehiculo, $emision, $carga, $estado, $revision]) {
            DB::table('vales_proyectados')->insert([
                'numero_vale' => $numero, 'vehiculo_id' => $vehiculo, 'tipo_combustible_id' => $vehiculo,
                'serie_correlativa_id' => $vehiculo,
                'fecha' => $emision, 'fecha_carga' => $carga, 'estado' => $estado,
                'cantidad_litros' => '5', 'consumo_verificacion' => $revision,
                'consumo_revisado_por' => $revision === 'VERIFICADO' ? 1 : null,
                'consumo_revisado_en' => $revision === 'VERIFICADO' ? '2026-12-02 12:00:00' : null,
            ]);
        }
        $controlador = new \App\Http\Controllers\ReporteController;
        $url = route('reportes.vehiculo-individual.opciones');
        $noviembre = ['periodicidad' => 'mensual', 'anio' => 2026, 'mes' => 11];
        $opciones = fn ($filtros) => $controlador->opcionesVehiculoIndividual($this->request($url, $filtros, 1, 'GET'))->getData(true);

        self::assertSame([['id' => 1, 'codigo' => 'V-1', 'placa' => '111AAA']], $opciones($noviembre));
        self::assertSame([2], array_column($opciones(['mes' => 12] + $noviembre), 'id'));
        self::assertSame([1, 2], array_column($opciones(['periodicidad' => 'anual', 'anio' => 2026]), 'id'));
        self::assertSame([2], array_column($opciones(['periodicidad' => 'anual', 'anio' => 2026, 'tipo_combustible_id' => 2]), 'id'));
        self::assertSame([], $opciones($noviembre + ['tipo_combustible_id' => 2]));
        self::assertSame([], $opciones(['mes' => 1] + $noviembre));
        self::assertSame([1], array_column($opciones($noviembre + ['verificacion' => 'PENDIENTE', 'unidad_id' => 999]), 'id'));
        $peticion = $this->request('/reportes/vehiculos', $noviembre + ['ambito' => 'gams'], 1, 'GET');
        $vales = App\Support\ConsumoReporte::consulta($peticion, usarFechaReal: true)
            ->with(['vehiculo.unidad', 'tipoCombustible'])->get();
        $fila = App\Support\ConsolidacionVehiculos::preparar($vales, $peticion)->sole();
        self::assertSame(['V-1', '111AAA', 'Unidad', 'GASOLINA', 2, '10.0000000000000'], [
            $fila->codigo, $fila->placa, $fila->unidad, $fila->combustible, $fila->cantidad_cargas, $fila->litros,
        ]);
        $this->bloqueado(fn () => $controlador->index($this->request('/reportes', $noviembre + [
            'tipo_reporte' => 'individual', 'formato' => 'html',
        ], 1, 'GET')));
    }

    public function test_reportes_conservan_resultados_por_periodo_y_rutas_de_salida(): void
    {
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        foreach ([
            [1, '2026-02-03', 'COMPLETADO', null, '5', 'VERIFICADO'],
            [2, '2026-02-04', 'UTILIZADO', 1, '9', null],
            [3, '2026-03-01', 'COMPLETADO', null, '12', 'VERIFICADO'],
            [4, '2026-02-04', 'EMITIDO', null, '30', 'PENDIENTE'],
        ] as [$numero, $fecha, $estado, $entrega, $litros, $revision]) {
            DB::table('vales_proyectados')->insert([
                'serie_correlativa_id' => $entrega ? 3 : 1, 'numero_vale' => $numero,
                'anio' => 2026, 'fecha' => $numero === 1 ? '2026-01-31' : $fecha,
                'estado' => $estado, 'entrega_policia_id' => $entrega,
                'vehiculo_id' => 1, 'tipo_combustible_id' => 1, 'apertura_programatica_id' => 1,
                'cantidad_litros' => $litros, 'precio_unitario' => '7', 'total' => (string) (7 * (int) $litros),
                'fecha_carga' => $fecha, 'consumo_verificacion' => $revision,
                'consumo_revisado_por' => $revision === 'VERIFICADO' ? 1 : null,
                'consumo_revisado_en' => $revision === 'VERIFICADO' ? $fecha.' 12:00:00' : null,
            ]);
        }
        $controller = new \App\Http\Controllers\ReporteController;
        DB::table('solicitudes_vales')->insert(['vale_id' => 1, 'unidad_id_snapshot' => 1, 'estado' => 'ATENDIDA']);
        DB::table('unidades')->insert(['id' => 2, 'nombre' => 'Otra unidad']);
        $base = ['tipo_reporte' => 'general', 'formato' => 'html'];
        $pantalla = $controller->index($this->request('/reportes', ['seleccionar' => 'general'], 1, 'GET'))->render();
        self::assertStringContainsString('Filtros generales', $pantalla);
        self::assertStringContainsString('Filtros específicos del reporte', $pantalla);
        self::assertStringContainsString('Fecha específica', $pantalla);
        self::assertStringNotContainsString('Todas las instituciones', $pantalla);
        self::assertStringNotContainsString('name="ambito"', $pantalla);
        self::assertStringContainsString('data-consulta-manual', $pantalla);
        self::assertStringNotContainsString('data-filtros-automaticos', $pantalla);
        self::assertStringContainsString('name="unidad_id"', $pantalla);
        self::assertStringContainsString('Todas las unidades', $pantalla);
        self::assertStringNotContainsString('name="verificacion"', $pantalla);
        self::assertStringNotContainsString('name="observaciones"', $pantalla);
        foreach ([
            [['periodicidad' => 'mensual', 'mes' => 2, 'anio' => 2026], '2026-02-01', '2026-02-28', 2, '14'],
            [['periodicidad' => 'anual', 'anio' => 2026], '2026-01-01', '2026-12-31', 3, '26'],
            [['periodicidad' => 'diario', 'fecha_inicio' => '2026-02-03'], '2026-02-03', '2026-02-03', 1, '5'],
            [['periodicidad' => 'personalizado', 'fecha_inicio' => '2026-02-03', 'fecha_fin' => '2026-02-04'], '2026-02-03', '2026-02-04', 2, '14'],
            [['periodicidad' => 'mensual', 'mes' => 2, 'anio' => 2026, 'ambito' => 'gams'], '2026-02-01', '2026-02-28', 2, '14'],
            [['periodicidad' => 'mensual', 'mes' => 2, 'anio' => 2026, 'ambito' => 'policia', 'unidad_id' => 2], '2026-02-01', '2026-02-28', 0, '0'],
            [['periodicidad' => 'mensual', 'mes' => 2, 'anio' => 2026, 'unidad_id' => 1, 'vehiculo_id' => 999, 'verificacion' => 'OBSERVADO'], '2026-02-01', '2026-02-28', 1, '5'],
            [['periodicidad' => 'mensual', 'mes' => 3, 'anio' => 2026, 'unidad_id' => 1], '2026-03-01', '2026-03-31', 1, '12'],
        ] as [$filtros, $inicio, $fin, $cantidad, $litros]) {
            $request = $this->request('/reportes', $filtros + $base, 1, 'GET');
            $vista = $controller->index($request);
            $resultado = $vista->getData()['dashboard'];
            self::assertSame($inicio, $request->input('fecha_inicio'));
            self::assertSame($fin, $request->input('fecha_fin'));
            self::assertNull($request->input('ambito'));
            self::assertSame($cantidad, $resultado['totalVales']);
            self::assertSame($litros, (string) \Brick\Math\BigDecimal::of($resultado['totalLitros'])->stripTrailingZeros());
        }
        $filtrosGenerales = ['ambito' => 'policia', 'periodicidad' => 'mensual', 'mes' => 2, 'anio' => 2026, 'unidad_id' => 1];
        $datosPdf = [];
        view()->composer('reportes.pdf.consumo', static function ($vista) use (&$datosPdf) {
            $datosPdf = $vista->getData();
        });
        $pdf = $controller->consumoPdf($this->request('/reportes/consumo/pdf', $filtrosGenerales, 1, 'GET'));
        self::assertStringStartsWith('%PDF-', $pdf->getContent());
        self::assertEquals(5, $datosPdf['totalLitros']);
        self::assertEquals(35, $datosPdf['totalMonto']);
        $archivo = $controller->consumoExcel($this->request('/reportes/consumo/excel', $filtrosGenerales, 1, 'GET'))->getFile()->getPathname();
        try {
            $libro = \PhpOffice\PhpSpreadsheet\IOFactory::load($archivo);
            self::assertEquals(5, $libro->getSheet(0)->getCell('C5')->getValue());
            self::assertEquals(35, $libro->getSheet(0)->getCell('D5')->getValue());
            $libro->disconnectWorksheets();
        } finally {
            unlink($archivo);
        }
        $impresion = $controller->consumo($this->request('/reportes/consumo', $filtrosGenerales + ['imprimir' => '1'], 1, 'GET'));
        self::assertEquals(5, $impresion->getData()['totalLitros']);
        self::assertStringContainsString('window.print()', $impresion->render());

        foreach (['diario' => [], 'personalizado' => ['fecha_inicio' => '2026-02-04', 'fecha_fin' => '2026-02-03']] as $periodo => $filtros) {
            $request = $this->request('/reportes', ['periodicidad' => $periodo] + $filtros + $base, 1, 'GET');
            $this->bloqueado(fn () => $controller->index($request));
        }
        $dia = ['periodicidad' => 'diario', 'fecha_inicio' => '2026-02-03'];
        foreach (['general' => 'consumo', 'vehiculo' => 'vehiculos', 'individual' => 'vehiculo-individual', 'apertura' => 'aperturas'] as $tipo => $ruta) {
            $filtros = ['tipo_reporte' => $tipo] + $dia + match ($tipo) {
                'general' => ['ambito' => 'gams', 'unidad_id' => 1, 'tipo_combustible_id' => 1],
                'vehiculo' => ['vehiculo_id' => 999, 'unidad_id' => 999],
                'individual' => ['vehiculo_id' => 1, 'unidad_id' => 999, 'verificacion' => 'OBSERVADO'],
                'apertura' => ['apertura_programatica_id' => 1, 'unidad_id' => 999],
            };
            // Los reportes con apertura histórica ejecutan SQL propio de PostgreSQL.
            // ReporteConsumoPostgresFixture.php verifica HTML, PDF, Excel e impresión.
            if ($tipo === 'general') {
                $request = $this->request('/reportes', $filtros + $base, 1, 'GET');
                $request->headers->set('X-Requested-With', 'XMLHttpRequest');
                $resultadoHtml = $controller->index($request)->getData(true)['reportHtml'];
                self::assertStringContainsString('report-result-fragment', $resultadoHtml);
                self::assertStringContainsString('5,00 L', $resultadoHtml);
            }
            foreach (['pdf', 'excel', 'imprimir'] as $formato) {
                $request = $this->request('/reportes', ['formato' => $formato] + $filtros + $base, 1, 'GET');
                $redireccion = $controller->index($request);
                self::assertInstanceOf(\Illuminate\Http\RedirectResponse::class, $redireccion);
                $url = $redireccion->getTargetUrl();
                $coincidencia = app('router')->getRoutes()->match(Request::create($url));
                self::assertSame('reportes.' . $ruta . ($formato === 'imprimir' ? '' : '.' . $formato), $coincidencia->getName());
                parse_str(parse_url($url, PHP_URL_QUERY), $parametros);
                self::assertSame('2026-02-03', $parametros['fecha_inicio']);
                self::assertSame('2026-02-03', $parametros['fecha_fin']);
                if ($tipo !== 'general') {
                    self::assertArrayNotHasKey('unidad_id', $parametros);
                }
                self::assertArrayNotHasKey('verificacion', $parametros);
                if ($tipo === 'vehiculo') {
                    self::assertArrayNotHasKey('vehiculo_id', $parametros);
                }
                if ($tipo === 'individual') {
                    self::assertSame('1', $parametros['vehiculo_id']);
                }
                if ($tipo === 'apertura') {
                    self::assertSame('1', $parametros['apertura_programatica_id']);
                }
                if ($tipo === 'general') {
                    self::assertArrayNotHasKey('ambito', $parametros);
                    self::assertSame('1', $parametros['unidad_id']);
                    self::assertSame('1', $parametros['tipo_combustible_id']);
                }
                if ($formato === 'imprimir') {
                    self::assertSame('1', $parametros['imprimir']);
                }
                if ($tipo !== 'general') {
                    continue;
                }
                $this->request(parse_url($url, PHP_URL_PATH), $parametros, 1, 'GET');
                $salida = $coincidencia->run();
                if ($formato === 'imprimir') {
                    self::assertStringContainsString("window.addEventListener('load', () => window.print())", $salida->render());
                } elseif ($formato === 'pdf') {
                    self::assertStringStartsWith('%PDF-', $salida->getContent());
                } else {
                    $archivo = $salida->getFile()->getPathname();
                    try {
                        $excel = new \ZipArchive;
                        self::assertTrue($excel->open($archivo));
                        self::assertNotFalse($excel->locateName('xl/workbook.xml'));
                        $excel->close();
                    } finally {
                        unlink($archivo);
                    }
                }
            }
        }
    }

    public function test_defensa_rechaza_solicitud_el_martes_1_de_diciembre_de_2026(): void
    {
        self::assertTrue(config('solicitudes_vales.restringir_dias'));
        $martes = Carbon\CarbonImmutable::parse('2026-12-01 12:00:00', 'America/La_Paz');
        Carbon\Carbon::setTestNow($martes);
        Carbon\CarbonImmutable::setTestNow($martes);
        $entrada = ['autorizacion_id' => 1, 'tipo_combustible_id' => 1, 'kilometraje' => '12500'];
        $solicitud = $this->request('/mis-solicitudes', $entrada, 2);

        self::assertSame(0, SolicitudVale::count());
        try {
            (new SolicitudValeController)->store($solicitud, new SolicitudValeService);
            self::fail('El servidor aceptó una solicitud el martes.');
        } catch (Illuminate\Validation\ValidationException $error) {
            self::assertSame([
                'solicitud' => [SolicitudValeService::MENSAJE_DIAS.' Próximo día permitido: 03/12/2026.'],
            ], $error->errors());
        }
        self::assertSame(0, SolicitudVale::count());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('diasPermitidosDefensa')]
    public function test_defensa_permite_solicitud_en_lunes_y_jueves(string $dia): void
    {
        self::assertTrue(config('solicitudes_vales.restringir_dias'));
        $fecha = Carbon\CarbonImmutable::parse($dia.' 12:00:00', 'America/La_Paz');
        Carbon\Carbon::setTestNow($fecha);
        Carbon\CarbonImmutable::setTestNow($fecha);
        $entrada = ['autorizacion_id' => 1, 'tipo_combustible_id' => 1, 'kilometraje' => '12500'];
        $solicitud = $this->request('/mis-solicitudes', $entrada, 2);

        self::assertSame(0, SolicitudVale::count());
        $respuesta = (new SolicitudValeController)->store($solicitud, new SolicitudValeService);
        self::assertSame(303, $respuesta->getStatusCode());
        $guardada = SolicitudVale::sole();
        self::assertSame('PENDIENTE', $guardada->estado);
        self::assertSame('12500', $guardada->kilometraje);
    }

    public static function diasPermitidosDefensa(): array
    {
        return [
            'lunes 30 de noviembre' => ['2026-11-30'],
            'jueves 3 de diciembre' => ['2026-12-03'],
        ];
    }

    public function test_post_y_formulario_solo_permiten_solicitar_lunes_y_jueves_en_bolivia(): void
    {
        self::assertTrue(config('solicitudes_vales.restringir_dias'));
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $service = new SolicitudValeService;
        $controller = new SolicitudValeController;
        $entrada = ['autorizacion_id' => 1, 'tipo_combustible_id' => 1, 'kilometraje' => '12345'];

        foreach (range(16, 22) as $dia) {
            // 03:59 UTC del día siguiente sigue siendo el día evaluado en Bolivia.
            $fecha = Carbon\CarbonImmutable::parse('2026-11-'.($dia + 1).' 03:59:59', 'UTC');
            Carbon\Carbon::setTestNow($fecha);
            Carbon\CarbonImmutable::setTestNow($fecha);
            $html = $controller->index($this->request('/mis-solicitudes', ['vista' => 'solicitar'], 2, 'GET'))->render();
            $post = $this->request('/mis-solicitudes', $entrada, 2);

            if (in_array($dia, [16, 19], true)) {
                self::assertStringContainsString('id="solicitar-vale"', $html);
                self::assertSame(303, $controller->store($post, $service)->getStatusCode());
                $solicitud = SolicitudVale::latest('id')->firstOrFail();
                $htmlBloqueado = $controller->index($this->request('/mis-solicitudes', ['vista' => 'solicitar'], 2, 'GET'))->render();
                self::assertStringContainsString(SolicitudValeService::MENSAJE_PENDIENTE, $htmlBloqueado);
                self::assertStringNotContainsString('id="solicitar-vale"', $htmlBloqueado);
                $this->request('/solicitudes-vales/'.$solicitud->id, [], 1);
                $service->revisar($solicitud->id, false, 'Solicitud cerrada para la prueba.');
            } else {
                self::assertStringContainsString(SolicitudValeService::MENSAJE_DIAS, $html);
                self::assertStringNotContainsString('id="solicitar-vale"', $html);
                try {
                    $controller->store($post, $service);
                    self::fail("Se aceptó una solicitud en un día bloqueado: $dia.");
                } catch (\Illuminate\Validation\ValidationException $error) {
                    self::assertStringStartsWith(SolicitudValeService::MENSAJE_DIAS, $error->errors()['solicitud'][0]);
                }
            }
        }

        self::assertSame(2, SolicitudVale::count());
    }

    public function test_operacion_activa_bloquea_otro_vehiculo_y_combustible(): void
    {
        DB::table('conductor_vehiculo')->insert([
            'id' => 2, 'conductor_id' => 1, 'vehiculo_id' => 2, 'desde' => '2026-11-01',
        ]);
        $service = new SolicitudValeService;
        $primera = ['autorizacion_id' => 1, 'tipo_combustible_id' => 1, 'kilometraje' => '100'];
        $segunda = ['autorizacion_id' => 2, 'tipo_combustible_id' => 2, 'kilometraje' => '200'];
        $this->request('/mis-solicitudes', $primera, 2);
        $solicitud = $service->solicitar(1, $primera);
        $jueves = Carbon\CarbonImmutable::parse('2026-11-19 12:00', 'America/La_Paz');
        Carbon\Carbon::setTestNow($jueves);
        Carbon\CarbonImmutable::setTestNow($jueves);
        $bloqueo = function (string $mensaje) use ($service, $segunda): void {
            try {
                (new SolicitudValeController)->store($this->request('/mis-solicitudes', $segunda, 2), $service);
                self::fail('Se aceptó una segunda operación activa.');
            } catch (\Illuminate\Validation\ValidationException $error) {
                self::assertSame([$mensaje], $error->errors()['solicitud']);
            }
        };
        $bloqueo(SolicitudValeService::MENSAJE_PENDIENTE);
        $this->request('/solicitudes-vales/'.$solicitud->id, [], 1);
        $service->revisar($solicitud->id, true, null);
        $bloqueo(SolicitudValeService::MENSAJE_APROBADA);

        DB::table('vales_proyectados')->insert(['id' => 12, 'estado' => 'EMITIDO']);
        DB::table('solicitudes_vales')->where('id', $solicitud->id)->update(['estado' => 'ATENDIDA', 'vale_id' => 12]);
        foreach ([null, 'PENDIENTE', 'OBSERVADO'] as $estado) {
            DB::table('vales_proyectados')->where('id', 12)->update(['consumo_verificacion' => $estado]);
            $bloqueo(SolicitudValeService::MENSAJE_VALE_ACTIVO);
        }
        self::assertSame(1, SolicitudVale::count());
        DB::table('vales_proyectados')->where('id', 12)->update(['estado' => 'ANULADO']);
        self::assertTrue($service->disponibilidadSolicitud(1)['permitida']);
        DB::table('vales_proyectados')->where('id', 12)->update(['estado' => 'COMPLETADO', 'consumo_verificacion' => 'PENDIENTE']);
        $bloqueo(SolicitudValeService::MENSAJE_VALE_ACTIVO);
        DB::table('vales_proyectados')->where('id', 12)->update([
            'consumo_verificacion' => 'VERIFICADO', 'consumo_revisado_por' => 1, 'consumo_revisado_en' => now(),
        ]);
        self::assertSame(303, (new SolicitudValeController)->store($this->request('/mis-solicitudes', $segunda, 2), $service)->getStatusCode());
        self::assertSame(2, SolicitudVale::count());
    }

    public function test_envios_solapados(): void
    {
        config(['database.connections.flujo_segundo' => config('database.connections.flujo_memoria')]);
        $primera = ['autorizacion_id' => 1, 'tipo_combustible_id' => 1, 'kilometraje' => '100', 'operacion_id' => 'primera'];
        $segunda = array_replace($primera, ['operacion_id' => 'segunda']);
        $service = new SolicitudValeService;
        $this->request('/mis-solicitudes', $primera, 2);
        $huboContencion = false;
        DB::listen(function (\Illuminate\Database\Events\QueryExecuted $consulta) use ($service, $segunda, &$huboContencion): void {
            if ($consulta->connectionName !== 'flujo_memoria' || !str_starts_with($consulta->sql, 'insert into "solicitudes_vales"')) {
                return;
            }
            // La escritura inicial sigue sin confirmar en la primera conexión.
            DB::setDefaultConnection('flujo_segundo');
            try {
                $service->solicitar(1, $segunda);
                self::fail('Se aceptó la operación concurrente.');
            } catch (\Illuminate\Database\QueryException $error) {
                self::assertStringContainsString('locked', $error->getMessage());
                $huboContencion = true;
            } finally {
                DB::setDefaultConnection('flujo_memoria');
                DB::purge('flujo_segundo');
            }
        });
        $registrada = $service->solicitar(1, $primera);
        self::assertTrue($huboContencion);
        self::assertSame($registrada->id, $service->solicitar(1, $primera)->id);
        $this->bloqueado(fn () => $service->solicitar(1, $segunda));
        self::assertSame(1, SolicitudVale::count());
    }

    public function test_menu_conductor_activa_solo_el_listado_seleccionado(): void
    {
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        foreach (['solicitudes' => [], 'vales' => ['vista' => 'vales'], 'consumos' => ['vista' => 'consumos']] as $seccion => $filtros) {
            $url = route('conductor.solicitudes', $filtros);
            $peticion = $this->request($url, ['page' => 1, ...$filtros], 2, 'GET');
            $ruta = $this->app['router']->getRoutes()->match($peticion);
            $peticion->setRouteResolver(fn () => $ruta);
            $menu = view('conductores.partials.accesos')->render();
            self::assertSame(1, substr_count($menu, 'aria-current="page"'));
            self::assertStringContainsString('class="nav-link active" href="'.$url.'"', $menu);
            $listado = (new SolicitudValeController)->index($peticion);
            self::assertSame($seccion, $listado->getData()['vista']);
            self::assertStringNotContainsString('class="driver-history-links"', $listado->render());
        }
    }

    public function test_ciclo_real_gasolina_y_diesel_aprobar_emitir_imprimir_y_reportar(): void
    {
        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $this->crearTablaDeAvisos();
        $service=new SolicitudValeService;$controller=new ValeCombustibleController;
        foreach([1=>'2026-11-16',2=>'2026-11-19'] as $tipo=>$fecha){
            Carbon\Carbon::setTestNow(Carbon\Carbon::parse($fecha.' 12:00','America/La_Paz'));
            Carbon\CarbonImmutable::setTestNow(Carbon\CarbonImmutable::parse($fecha.' 12:00','America/La_Paz'));
            $kilometraje = $tipo === 1 ? '12345' : 'No funciona';
            $entrada=['autorizacion_id'=>1,'tipo_combustible_id'=>$tipo,'kilometraje'=>$kilometraje];
            $this->request('/mis-solicitudes',$entrada,2);
            $s=$service->solicitar(1,$entrada);self::assertSame('PENDIENTE',$s->estado);
            $this->bloqueado(fn()=>$service->solicitar(1,$entrada));
            $avisos = app(\App\Services\AvisosSistema::class);
            $tecnico = Usuario::findOrFail(1);
            $conductor = Usuario::findOrFail(2);
            $bandejaTecnico = $avisos->bandeja($tecnico);
            self::assertSame(1, $bandejaTecnico['no_leidas']);
            $nueva = collect($bandejaTecnico['avisos'])->firstWhere('clave', 'solicitud:'.$s->id.':SOLICITAR VALE');
            self::assertSame('Nueva solicitud de vale de combustible', $nueva['titulo']);
            self::assertStringContainsString('Conductor Uno · V-1 111AAA · '.($tipo === 1 ? 'GASOLINA' : 'DIESEL'), $nueva['mensaje']);
            self::assertContains($nueva['id'], $bandejaTecnico['avisos_sonoros']);
            $portalPendiente = (new ConductorController)->portal($this->request('/conductor', [], 2, 'GET'))->render();
            self::assertStringContainsString('driver-status-pendiente">Pendiente</span>', $portalPendiente);
            self::assertStringContainsString('<span class="driver-vale-sin-asignar">Aún no asignado</span>', $portalPendiente);
            $historialPendiente = (new SolicitudValeController)->index($this->request('/mis-solicitudes', [], 2, 'GET'))->render();
            self::assertStringContainsString('driver-status-pendiente">Pendiente</span>', $historialPendiente);
            $diaTecnico = Carbon\CarbonImmutable::parse($fecha.' 12:00', 'America/La_Paz')->addDay();
            Carbon\Carbon::setTestNow($diaTecnico);
            Carbon\CarbonImmutable::setTestNow($diaTecnico);
            self::assertStringStartsWith(SolicitudValeService::MENSAJE_DIAS, $service->disponibilidadSolicitud(1)['mensaje']);
            $r=$this->request('/solicitudes-vales/'.$s->id,['decision'=>'APROBADA']);
            $respuesta=(new SolicitudValeController)->revisar($r,$s,$service);
            self::assertSame('APROBADA',$s->fresh()->estado);
            $aprobada = collect($avisos->bandeja($conductor)['avisos'])->firstWhere('clave', 'solicitud:'.$s->id.':APROBAR SOLICITUD');
            $portal = (new ConductorController)->portal($this->request('/conductor', [], 2, 'GET'))->render();
            self::assertStringContainsString('driver-status-aprobada">Aprobada</span>', $portal);
            self::assertStringContainsString('<span class="driver-row-action driver-vale-pendiente"><i class="bi bi-clock" aria-hidden="true"></i>Pendiente de emisión</span>', $portal);
            $solicitudesAprobadas = (new SolicitudValeController)->index($this->request('/mis-solicitudes', [], 2, 'GET'))->render();
            self::assertStringContainsString('class="driver-status driver-status-aprobada">Aprobada</span>', $solicitudesAprobadas);
            self::assertStringNotContainsString('Solicitud: Aprobada', $solicitudesAprobadas);
            self::assertSame('Tu solicitud de vale fue aprobada', $aprobada['titulo']);
            self::assertStringNotContainsString('GAMS-', $aprobada['mensaje']);
            self::assertSame(0,DB::table('vales_proyectados')->count()-($tipo-1));
            self::assertSame(0,DB::table('series_correlativas')->where('id',$tipo)->value('ultimo_numero'));
            self::assertStringContainsString('solicitudes-vales',$respuesta->getTargetUrl());
            $r=$this->request('/vales-combustible/create',['solicitud_id'=>$s->id],1,'GET');
            $view=$controller->create($r);
            self::assertSame('vales_combustible.create',$view->name());
            self::assertSame($s->id,$view->getData()['solicitudEmision']->id);
            self::assertSame($kilometraje,$view->getData()['solicitudEmision']->kilometraje);
            self::assertSame([1],$view->getData()['vehiculos']->pluck('id')->all());
            $codigoSerie = $tipo === 2 ? 'GAMS-DIE' : 'GAMS-GAS';
            self::assertSame($codigoSerie, $view->getData()['codigoSerieSeleccionada']);
            $html = $view->with('errors', new \Illuminate\Support\ViewErrorBag)->render();
            self::assertStringContainsString('value="'.$kilometraje.'"', $html);
            self::assertStringContainsString('El vehículo y el combustible ya se seleccionaron', $html);
            self::assertMatchesRegularExpression('/<input type="text" id="tipo_combustible_id"[^>]*readonly[^>]*data-serie="'.$codigoSerie.'"/s', $html);
            self::assertStringNotContainsString('name="tipo_combustible_id"', $html);
            self::assertMatchesRegularExpression('/<select name="vehiculo_id"[^>]*disabled/s', $html);
            self::assertSame(0,DB::table('series_correlativas')->where('id',$tipo)->value('ultimo_numero'));
            $emision=['solicitud_id'=>$s->id,'fecha'=>$fecha,'estacion_servicio_id'=>1,'lugar_entrega'=>$tipo===2?'  Almacén municipal  ':'Se debe ignorar','detalle_asignacion'=>'Trabajo municipal','kilometraje'=>$kilometraje,'imprimir'=>$tipo===2?1:0];
            $manipulado = $this->request('/vales-combustible', $emision + ['tipo_combustible_id' => 3 - $tipo]);
            $this->bloqueado(fn () => $controller->store($manipulado));
            $otraSerie = $this->request('/vales-combustible', $emision + ['combustible' => $tipo === 2 ? 'gasolina' : 'diesel']);
            try {
                $controller->store($otraSerie);
                self::fail('La serie enviada debe coincidir con el combustible solicitado.');
            } catch (\Illuminate\Validation\ValidationException $error) {
                self::assertArrayHasKey('tipo_combustible_id', $error->errors());
            }
            if ($tipo === 2) {
                foreach (['   ', str_repeat('x', 151)] as $invalido) {
                    $r = $this->request('/vales-combustible', array_replace($emision, ['lugar_entrega' => $invalido]));
                    try {
                        $controller->store($r);
                        self::fail('El diésel requiere un lugar válido.');
                    } catch (\Illuminate\Validation\ValidationException $e) {
                        self::assertArrayHasKey('lugar_entrega', $e->errors());
                    }
                }
                self::assertSame(0, DB::table('series_correlativas')->where('id', $tipo)->value('ultimo_numero'));
            }
            $r=$this->request('/vales-combustible',$emision);
            $respuesta=$controller->store($r);
            Carbon\Carbon::setTestNow(Carbon\Carbon::parse($fecha.' 12:00', 'America/La_Paz'));
            Carbon\CarbonImmutable::setTestNow(Carbon\CarbonImmutable::parse($fecha.' 12:00', 'America/La_Paz'));
            $s=$s->fresh();$v=$s->vale;
            self::assertSame('ATENDIDA',$s->estado);self::assertNotNull($v);
            self::assertSame(1,(int)$v->numero_vale);self::assertSame($tipo,$v->tipo_combustible_id);
            self::assertSame($codigoSerie, DB::table('series_correlativas')->where('id', $v->serie_correlativa_id)->value('codigo_serie'));
            self::assertSame($tipo === 2 ? 'Almacén municipal' : null, $v->lugar_entrega);
            self::assertSame(1,DB::table('series_correlativas')->where('id',$tipo)->value('ultimo_numero'));
            self::assertStringContainsString('/vales-combustible/'.$v->id,$respuesta->getTargetUrl());
            self::assertSame('Conductor Uno',$v->conductor_nombre);
            self::assertSame(1,$s->conductor_id);self::assertSame(1,$v->vehiculo_id);
            $this->request('/vales-combustible/'.$v->id.'/imprimir',[],1,'GET');
            $impresion=$controller->imprimir($v);
            self::assertSame('vales_combustible.imprimir_gams',$impresion->name());
            $htmlImpresion = $impresion->render();
            self::assertStringContainsString($v->numero_vale_completo, $htmlImpresion);
            if ($tipo === 2) {
                self::assertStringContainsString('Almacén municipal', $htmlImpresion);
            } else {
                self::assertStringNotContainsString('Se debe ignorar', $htmlImpresion);
            }
            $this->request('/vales-combustible',$emision);
            self::assertSame(route('solicitudes-vales.index'), $controller->store(request())->getTargetUrl());
            $bandejaConductor = $avisos->bandeja($conductor);
            $emitido = collect($bandejaConductor['avisos'])->firstWhere('clave', 'solicitud:'.$s->id.':ATENDER SOLICITUD');
            self::assertSame($v->numero_vale_completo, $emitido['mensaje']);
            self::assertStringStartsWith($tipo === 1 ? 'GAMS-GAS-' : 'GAMS-DIE-', $emitido['mensaje']);
            self::assertSame(route('cargas-conductores.show', $v->id, false), $emitido['destino']);
            $portal = (new ConductorController)->portal($this->request('/conductor', [], 2, 'GET'))->render();
            $enlace = route('cargas-conductores.show', $v);
            self::assertStringContainsString('href="'.$enlace.'">'.$v->numero_vale_visible.'</a>', $portal);
            self::assertMatchesRegularExpression('/<th[^>]*>N\.º<\/th><th[^>]*>Fecha<\/th><th[^>]*>Código<\/th><th[^>]*>Placa<\/th><th[^>]*>Estado<\/th><th[^>]*>Número de vale<\/th>/u', $portal);
            self::assertStringContainsString('<header><h2>Últimas solicitudes</h2></header>', $portal);
            self::assertStringNotContainsString('Ver vale '.$v->numero_vale_visible, $portal);
            $otro = $this->request($enlace, [], 3, 'GET');
            $this->bloqueado(fn () => (new CargaConductorController)->show($otro, $v));
            self::assertCount(2 * $tipo, $bandejaConductor['avisos_sonoros']);
            self::assertSame([], $avisos->bandeja(Usuario::findOrFail(3))['avisos']);
            self::assertSame(1,DB::table('series_correlativas')->where('id',$tipo)->value('ultimo_numero'));
            $bandeja = function (string $vista, int $usuario = 2): string {
                $r = $this->request('/mis-solicitudes', ['vista' => $vista], $usuario, 'GET');
                return (new SolicitudValeController)->index($r)
                    ->with('errors', new \Illuminate\Support\ViewErrorBag)->render();
            };
            self::assertStringContainsString('<td data-label="Código">V-1</td>', $portal);
            self::assertStringContainsString('<td data-label="Placa">111AAA</td>', $portal);
            self::assertStringContainsString('driver-status-aprobada">Aprobada</span>', $portal);
            self::assertStringNotContainsString('driver-status-atendida', $portal);
            self::assertStringContainsString('>'.$v->numero_vale_visible.'</a>', $portal);
            $misSolicitudes = $bandeja('solicitudes');
            self::assertStringContainsString('<td data-label="Vehículo">V-1 · 111AAA</td>', $misSolicitudes);
            self::assertStringNotContainsString('data-label="Acción"', $misSolicitudes);
            self::assertStringNotContainsString('Datos de carga', $misSolicitudes);
            self::assertStringNotContainsString('Solicitud de vale GAMS</small>', $misSolicitudes);
            self::assertStringNotContainsString('Solicitud: Atendida', $misSolicitudes);
            self::assertStringContainsString('driver-status-aprobada">Aprobada</span>', $misSolicitudes);
            $lista = $bandeja('cargas');
            self::assertStringContainsString('<th>Número de vale</th><th>Vehículo</th><th>Datos de carga</th><th>Acción</th>', $lista);
            self::assertStringNotContainsString('data-label="Estado"', $lista);
            self::assertStringNotContainsString('Solicitud: Atendida', $lista);
            self::assertStringNotContainsString('Nota histórica de revisión', $lista);
            self::assertStringContainsString($v->numero_vale_completo, $lista);
            self::assertStringContainsString('V-1 · 111AAA', $lista);
            self::assertStringContainsString('>Reportar carga</a>', $lista);
            self::assertStringNotContainsString($v->numero_vale_completo, $bandeja('cargas', 3));
            $misVales = $bandeja('vales');
            self::assertMatchesRegularExpression('~<thead><tr>\s*<th scope="col">Número de vale</th><th scope="col">Vehículo</th><th scope="col">Combustible</th><th scope="col">Estación de servicio</th>\s*</tr></thead>~u', $misVales);
            self::assertStringContainsString('<strong class="driver-vale-number">'.$v->numero_vale_visible.'</strong></td>', $misVales);
            self::assertStringContainsString('<td data-label="Estación de servicio">Estación</td>', $misVales);
            self::assertStringNotContainsString('data-label="Acción"', $misVales);
            $this->request('/cargas-conductores/'.$v->id,[],2,'GET');
            $detalle=(new CargaConductorController)->show(request(),$v);
            self::assertSame($v->id,$detalle->getData()['vale']->id);
            $htmlReporte = $detalle->with('errors', new \Illuminate\Support\ViewErrorBag)->render();
            self::assertStringContainsString('Reportar carga de combustible', $htmlReporte);
            self::assertStringContainsString('<dt>Estación de servicio</dt><dd>Estación</dd>', $htmlReporte);
            self::assertStringNotContainsString('name="kilometraje"', $htmlReporte);
            self::assertStringContainsString('type="date" id="fecha_carga"', $htmlReporte);
            self::assertStringContainsString('value="'.$fecha.'" min="'.$fecha.'"', $htmlReporte);
            self::assertStringContainsString('max="'.$fecha.'"', $htmlReporte);
            self::assertStringContainsString('id="fecha-visible-carga">'.Carbon\Carbon::parse($fecha)->format('d/m/Y').'</span>', $htmlReporte);
            self::assertStringContainsString('N.º de comprobante', $htmlReporte);
            self::assertStringNotContainsString('type="file"', $htmlReporte);
            DB::table('precios_combustible')->where('tipo_combustible_id',$tipo)->update(['fecha_fin'=>'2026-11-18']);
            DB::table('precios_combustible')->insert(['tipo_combustible_id'=>$tipo,'precio_unitario'=>'6.6749','fecha_inicio'=>'2026-11-19','estado'=>'ACTIVO']);
            $cargas = new CargaConductorController;
            $revision = new RevisionConsumoVale;
            $this->request('/mis-cargas/'.$v->id.'/precio',['fecha_carga'=>$fecha],2,'GET');
            self::assertSame($tipo === 1 ? '7.0000' : '6.6749', $cargas->precio(request(),$v,$revision)->getData(true)['precio_unitario']);
            $this->request('/mis-cargas/'.$v->id.'/precio',['fecha_carga'=>'2026-11-21'],2,'GET');
            self::assertSame('6.6749', $cargas->precio(request(),$v,$revision)->getData(true)['precio_unitario']);
            $this->request('/mis-cargas/'.$v->id.'/precio',['fecha_carga'=>'2026-11-15'],2,'GET');
            self::assertSame('7.0000', $cargas->precio(request(),$v,$revision)->getData(true)['precio_unitario']);
            $this->request('/mis-cargas/'.$v->id.'/precio',['fecha_carga'=>'2026-02-30'],2,'GET');
            $this->bloqueado(fn()=>$cargas->precio(request(),$v,$revision));
            $fechaCarga = $tipo === 1 ? '2026-11-17' : $fecha;
            if ($tipo === 1) {
                Carbon\Carbon::setTestNow(Carbon\Carbon::parse('2026-11-17 12:00', 'America/La_Paz'));
                Carbon\CarbonImmutable::setTestNow(Carbon\CarbonImmutable::parse('2026-11-17 12:00', 'America/La_Paz'));
            }
            DB::table('vehiculos')->where('id', $v->vehiculo_id)->update(['capacidad_tanque_litros' => $tipo === 1 ? 50 : null]);
            $reporte=['fecha_carga'=>$fechaCarga,'cantidad_litros'=>'55,001','numero_factura'=>'FACTURA-'.$tipo,'kilometraje'=>'999','precio_unitario'=>'1','total'=>'1'];
            foreach ([$v->fecha->copy()->subDay()->toDateString(), '2026-11-21', '2026-02-30'] as $fechaInvalida) {
                $this->request('/mis-cargas/'.$v->id, array_replace($reporte, ['fecha_carga' => $fechaInvalida]), 2);
                $this->bloqueado(fn () => $cargas->store(request(), $v, $revision));
                self::assertFalse($v->fresh()->tieneReporteCarga());
            }
            $this->request('/mis-cargas/'.$v->id,array_replace($reporte,['cantidad_litros'=>'55,0001']),2);
            $this->bloqueado(fn()=>$cargas->store(request(),$v,$revision));
            $this->request('/mis-cargas/'.$v->id,$reporte,2);
            if ($tipo === 2) {
                $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a92cAAAAASUVORK5CYII=');
                request()->files->set('comprobante', \Illuminate\Http\UploadedFile::fake()->createWithContent('factura.png', $png));
                $this->bloqueado(fn () => $cargas->store(request(), $v, $revision));
                self::assertFalse($v->fresh()->tieneReporteCarga());
                $this->request('/mis-cargas/'.$v->id,$reporte,2);
            }
            $cargas->store(request(),$v,$revision);
            $guardado = $v->fresh();
            DB::enableQueryLog();
            DB::flushQueryLog();
            try {
                $campanaTecnico = $avisos->bandeja($tecnico);
                self::assertLessThanOrEqual(10, count(DB::getQueryLog()));
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
            $avisoCarga = collect($campanaTecnico['avisos'])->firstWhere('clave', 'carga:'.$v->id);
            self::assertNotNull($avisoCarga);
            self::assertContains($avisoCarga['id'], $campanaTecnico['avisos_sonoros']);
            self::assertNull($tecnico->notifications()->findOrFail($avisoCarga['id'])->read_at);
            self::assertSame([], $avisos->bandeja(Usuario::findOrFail(3))['avisos']);
            self::assertStringContainsString(
                $tipo === 1 ? 'superan la capacidad registrada del tanque (50 litros)' : 'No hay una capacidad',
                session('advertencia_capacidad')
            );
            self::assertSame('PENDIENTE',$guardado->consumo_verificacion);
            self::assertSame($tipo === 1 ? '385.01' : '367.13',$guardado->total);
            self::assertSame($tipo === 1 ? '7.0000' : '6.6749',$guardado->precio_unitario);
            self::assertSame('55.001',rtrim($guardado->cantidad_litros,'0'));
            self::assertSame($fechaCarga,$guardado->fecha_carga->toDateString());
            self::assertSame('FACTURA-'.$tipo,$guardado->numero_factura);
            self::assertSame($v->kilometraje,$guardado->kilometraje);
            self::assertSame(2,$guardado->consumo_reportado_por);
            $enlaceConsumo = route('cargas-conductores.show', ['vale' => $guardado, 'ver' => 'consumo']);
            self::assertStringNotContainsString('>PENDIENTE</span>', $bandeja('solicitudes'));
            $consumoRequest = $this->request($enlaceConsumo, ['ver' => 'consumo'], 2, 'GET');
            $detalleConsumo = $cargas->show($consumoRequest, $guardado)->render();
            self::assertStringContainsString('<dt>Estación de servicio</dt><dd>Estación</dd>', $detalleConsumo);
            self::assertStringContainsString('<dt>N.º de comprobante o factura</dt><dd>FACTURA-'.$tipo.'</dd>', $detalleConsumo);
            $contenidoCargas = explode('<main class="app-main">', $bandeja('cargas'), 2)[1];
            self::assertStringNotContainsString($v->numero_vale_completo, $contenidoCargas);
            $consumos = $bandeja('consumos');
            self::assertStringContainsString('<td data-label="Vehículo"><strong>V-1 · 111AAA</strong></td>', $consumos);
            self::assertStringContainsString('href="'.$enlaceConsumo.'">Ver consumo</a>', $consumos);
            self::assertStringContainsString('<th scope="col">Número de vale</th><th scope="col">Fecha de carga</th><th scope="col">Vehículo</th><th scope="col">Litros</th><th scope="col">Importe</th><th scope="col">Acción</th>', $consumos);
            self::assertStringNotContainsString('data-label="Estado"', $consumos);
            self::assertStringContainsString('>Ver consumo</a>', $consumos);
            self::assertStringContainsString('55,00 L', $consumos);
            self::assertStringContainsString($tipo === 1 ? 'Bs 7,00/L' : 'Bs 6,67/L', $detalleConsumo);
            self::assertStringContainsString($tipo === 1 ? 'Bs 385,01' : 'Bs 367,13', $consumos);
            $comprobante = view('conductores.carga-comprobante', ['vale' => $guardado])->render();
            self::assertStringContainsString('55,00 L', $comprobante);
            self::assertStringContainsString($tipo === 1 ? 'Bs 7,00/L' : 'Bs 6,67/L', $comprobante);
            self::assertStringContainsString($tipo === 1 ? 'Bs 385,01' : 'Bs 367,13', $comprobante);
            $this->request('/mis-cargas/'.$v->id,$reporte,2);
            $this->bloqueado(fn()=>$cargas->store(request(),$guardado,$revision));
            self::assertNull($guardado->comprobante_consumo);
            $this->request('/cargas-conductores/'.$v->id,[],3,'GET');
            $this->bloqueado(fn()=>(new CargaConductorController)->show(request(),$v));
            $this->request('/mis-cargas/'.$v->id,$reporte,3);
            $this->bloqueado(fn()=>(new CargaConductorController)->store(request(),$v,new RevisionConsumoVale));
            if ($tipo === 1) {
                $this->request('/revision-consumo', [], 1);
                $revision->revisar($v->id, 1, 'Revisar factura');
                self::assertNotNull($tecnico->notifications()->findOrFail($avisoCarga['id'])->read_at);
                $campanaTecnico = $avisos->bandeja($tecnico, true);
                self::assertNotContains($avisoCarga['id'], array_column($campanaTecnico['avisos'], 'id'));
                $historico = collect($campanaTecnico['historial'])->firstWhere('id', $avisoCarga['id']);
                self::assertFalse($historico['vigente']);
                self::assertTrue($historico['leida']);
                $observado = $bandeja('cargas');
                self::assertStringContainsString('>Corregir carga</a>', $observado);
                self::assertStringContainsString('FACTURA-1', $observado);
                self::assertStringNotContainsString('>Reportar carga</a>', $observado);
                DB::table('vales_proyectados')->where('id', $v->id)->update(['estado' => 'ANULADO']);
                $contenidoCargas = explode('<main class="app-main">', $bandeja('cargas'), 2)[1];
                self::assertStringNotContainsString($v->numero_vale_completo, $contenidoCargas);
                $this->request('/mis-cargas/'.$v->id,$reporte,2);
                $this->bloqueado(fn()=>$cargas->store(request(),$v->fresh(),$revision));
            } else {
                $duplicado = $tecnico->notifications()->findOrFail($avisoCarga['id'])->replicate();
                $duplicado->id = (string) \Illuminate\Support\Str::uuid();
                $duplicado->data = array_diff_key($duplicado->data, ['vale_id' => true, 'accion_consumo' => true]);
                $duplicado->data = array_replace($duplicado->data, ['url' => $avisoCarga['destino']]);
                $duplicado->created_at = now()->subMinute();
                $duplicado->save();
                $vigentes = collect($avisos->bandeja($tecnico)['avisos'])->where('clave', 'carga:'.$v->id);
                self::assertSame([$avisoCarga['id']], $vigentes->pluck('id')->all());
                $abrir = $this->request($avisoCarga['abrir'], [], 1);
                $respuesta = (new \App\Http\Controllers\NotificacionController)->abrir($abrir, $avisoCarga['id']);
                self::assertStringEndsWith($avisoCarga['destino'], $respuesta->getTargetUrl());
                self::assertNotContains($avisoCarga['id'], $avisos->bandeja($tecnico)['avisos_sonoros']);
                self::assertNotContains($duplicado->id, $avisos->bandeja($tecnico)['avisos_sonoros']);
                self::assertNull($duplicado->fresh()->read_at);
                $this->request('/revision-consumo', [], 1);
                $revision->revisar($v->id, 1);
                self::assertNotNull($duplicado->fresh()->read_at);
                self::assertSame(0, $avisos->bandeja($tecnico)['no_leidas']);
            }
        }
        self::assertSame(0,DB::table('series_correlativas')->where('codigo_serie','POL-GAS')->value('ultimo_numero'));
        self::assertSame(0,DB::table('lotes_vales')->count());
    }

    public function test_las_solicitudes_se_numeran_por_posicion_en_el_listado_filtrado(): void
    {
        foreach (range(101, 117) as $id) {
            DB::table('solicitudes_vales')->insert([
                'id' => $id,
                'autorizacion_id' => 1,
                'tipo_combustible_id' => 1,
                'estado' => $id === 117 ? 'RECHAZADA' : 'PENDIENTE',
                'motivo' => "Motivo de prueba $id",
                'created_at' => '2026-11-16 12:00:00',
            ]);
        }

        foreach ([1 => [1, 116], 2 => [11, 106]] as $pagina => [$posicion, $id]) {
            $request = $this->request('/solicitudes-vales', ['estado' => 'PENDIENTE', 'page' => $pagina], 1, 'GET');
            $vista = (new SolicitudValeController)->index($request);
            $solicitudes = $vista->getData()['solicitudes'];
            $html = $vista->with('errors', new \Illuminate\Support\ViewErrorBag)->render();

            self::assertSame($id, (int) $solicitudes->first()->id);
            $patronFila = '/<tr>\s*<td class="numero-fila">'.$posicion.'<\/td>(?:(?!<\/tr>).)*'
                .'action="'.preg_quote(route('solicitudes-vales.revisar', $id), '/').'"/s';
            self::assertMatchesRegularExpression($patronFila, $html);
            self::assertStringNotContainsString('<td class="numero-fila">'.$id.'</td>', $html);
            self::assertStringNotContainsString('Motivo de prueba 117', $html);
            self::assertStringContainsString('action="'.route('solicitudes-vales.revisar', $id).'"', $html);
            self::assertStringContainsString('id="rechazar-'.$id.'"', $html);
            self::assertStringNotContainsString('href="'.route('vales-combustible.create', ['solicitud_id' => $id]).'"', $html);
        }
    }

    public function test_listado_gams_conserva_filtros_y_tamano_de_pagina(): void
    {
        config(['app.timezone' => 'America/La_Paz']);

        $controlador = new SolicitudValeController;
        $vista = $controlador->index($this->request('/solicitudes-vales', [], 1, 'GET'));
        $html = $vista->with('errors', new \Illuminate\Support\ViewErrorBag)->render();
        self::assertStringContainsString('name="por_pagina"', $html);
        self::assertStringNotContainsString('data-filtros-automaticos', $html);
        self::assertStringContainsString('Mostrando 0 a 0 de 0 solicitudes', $html);

        $solicitudes = [];
        foreach (range(1, 77) as $id) {
            $solicitudes[] = [
                'id' => $id, 'autorizacion_id' => 1, 'estado' => $id === 75 ? 'RECHAZADA' : 'PENDIENTE',
                'created_at' => match ($id) {
                    1 => '2026-11-17 23:59:59',
                    76 => '2026-11-16 23:59:59',
                    77 => '2026-11-18 00:00:00',
                    default => '2026-11-17 00:00:00',
                },
            ];
        }
        DB::table('solicitudes_vales')->insert($solicitudes);

        foreach ([10, 30, 50, 100] as $cantidad) {
            $filtros = ['por_pagina' => $cantidad, 'estado' => 'PENDIENTE', 'conductor_id' => 1,
                'desde' => '2026-11-17', 'hasta' => '2026-11-17'];
            $vista = $controlador->index($this->request('/solicitudes-vales', $filtros, 1, 'GET'));
            $pagina = $vista->getData()['solicitudes'];
            self::assertSame(74, $pagina->total());
            self::assertCount(min(74, $cantidad), $pagina);
            self::assertSame(1, (int) $pagina->first()->id);
            if ($pagina->hasMorePages()) {
                parse_str(parse_url($pagina->nextPageUrl(), PHP_URL_QUERY), $parametros);
                foreach ($filtros as $campo => $valor) {
                    self::assertSame((string) $valor, $parametros[$campo]);
                }
                $html = $vista->with('errors', new \Illuminate\Support\ViewErrorBag)->render();
                self::assertStringContainsString("Mostrando 1 a $cantidad de 74 solicitudes", $html);
                self::assertStringContainsString('Anterior', $html);
                self::assertStringContainsString('Siguiente', $html);
            }
        }

        foreach ([['desde' => '2026-11-17'], ['hasta' => '2026-11-17'], ['desde' => '', 'hasta' => '']] as $i => $filtros) {
            $pagina = $controlador->index($this->request('/solicitudes-vales', $filtros, 1, 'GET'))->getData()['solicitudes'];
            self::assertSame([76, 76, 77][$i], $pagina->total());
        }

        try {
            $controlador->index($this->request('/solicitudes-vales', ['por_pagina' => 20], 1, 'GET'));
            self::fail('El tamaño de página debe corresponder a una opción del selector.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertArrayHasKey('por_pagina', $e->errors());
        }
    }

    public function test_selector_y_guardado_respetan_asignaciones_vigentes(): void
    {
        $controlador = new ConductorController();
        $conductor = Conductor::findOrFail(1);
        $datos = ['nombre_completo' => 'Conductor Uno', 'ci' => '1234567', 'cargo' => 'Chofer'];
        $this->request('/conductores/create', [], 1, 'GET');
        DB::table('conductor_vehiculo')->insert([
            'conductor_id' => 2, 'vehiculo_id' => 2, 'desde' => '2026-11-01', 'hasta' => '2026-11-02',
        ]);
        Vehiculo::create(['codigo' => 'V-3', 'placa' => '333CCC', 'estado' => true]);
        Vehiculo::create(['codigo' => 'V-4', 'placa' => '444DDD', 'estado' => false]);

        self::assertSame([2, 3], $controlador->create()->getData()['vehiculos']->modelKeys());
        $edicion = $controlador->edit($conductor)->getData();
        self::assertSame([1, 2, 3], $edicion['vehiculos']->modelKeys());
        self::assertSame(1, $edicion['vehiculoActualId']);

        $controlador->update($this->request('/conductores/1', $datos + ['vehiculo_id' => 1], 1, 'PUT'), $conductor);
        self::assertSame(2, DB::table('conductor_vehiculo')->count());

        $alta = ['nombre_completo' => 'Nuevo Conductor', 'ci' => '1234568', 'cargo' => 'Chofer'];
        try {
            $controlador->store($this->request('/conductores', $alta + ['vehiculo_id' => 1]));
            self::fail('El vehículo ocupado no se puede asignar.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertSame(
                ['Este vehículo ya tiene un conductor asignado. Seleccione otro vehículo disponible'],
                $e->errors()['vehiculo_id'],
            );
        }
        self::assertFalse(Conductor::where('ci', $alta['ci'])->exists());

        $controlador->store($this->request('/conductores', $alta + ['vehiculo_id' => 3]));
        $controlador->update($this->request('/conductores/1', $datos + ['vehiculo_id' => 2], 1, 'PUT'), $conductor);
        self::assertSame([2], $conductor->autorizaciones()->activas()->pluck('vehiculo_id')->all());
        self::assertNotNull(DB::table('conductor_vehiculo')->where('id', 1)->value('hasta'));
        self::assertSame([1], $controlador->create()->getData()['vehiculos']->modelKeys());
    }

    public function test_trasladar_conductor_cierra_periodo_y_preserva_solicitud_y_vale_historicos(): void
    {
        $this->request('/vehiculos/2/asignacion', [], 1);
        DB::table('solicitudes_vales')->insert(['id'=>1,'autorizacion_id'=>1,'estado'=>'ATENDIDA','vale_id'=>1]);
        DB::table('vales_proyectados')->insert(['id'=>1,'numero_vale'=>42,'vehiculo_id'=>1,'estado'=>'EMITIDO']);

        DB::transaction(fn() => (new AsignarConductorVehiculo)->guardar(\App\Models\Vehiculo::findOrFail(2), ['conductor_id'=>1]));

        self::assertNotNull(DB::table('conductor_vehiculo')->where('id',1)->value('hasta'));
        self::assertSame(1, DB::table('conductor_vehiculo')->where('vehiculo_id',2)->whereNull('hasta')->value('conductor_id'));
        self::assertSame(1, DB::table('solicitudes_vales')->where('id',1)->value('autorizacion_id'));
        self::assertSame(1, DB::table('solicitudes_vales')->where('id',1)->value('vale_id'));
        self::assertSame(1, DB::table('vales_proyectados')->where('id',1)->value('vehiculo_id'));
    }

    public function test_conductores_separa_consulta_y_edicion_segun_permiso(): void
    {
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());
        DB::table('usuarios')->where('id', 3)->update(['estado' => false]);
        DB::table('roles')->insert(['id' => 4, 'nombre' => 'DIRECTOR_ADMINISTRATIVO', 'estado' => 1]);
        DB::table('usuarios')->insert(['id' => 4, 'nombre' => 'Dirección', 'rol_id' => 4, 'estado' => 1]);
        $controlador = new ConductorController;
        $conductor = Conductor::findOrFail(2);

        $listado = $controlador->index($this->request('/conductores', [], 1, 'GET'))->render();
        self::assertStringContainsString(route('conductores.show', $conductor), $listado);
        self::assertStringContainsString(route('conductores.edit', Conductor::findOrFail(1)), $listado);
        self::assertStringContainsString(route('conductores.edit', $conductor), $listado);
        $detalle = $controlador->show($conductor)->render();
        self::assertStringNotContainsString(route('conductores.edit', $conductor), $detalle);
        self::assertStringNotContainsString(route('conductores.autorizar-acceso', $conductor), $detalle);
        self::assertStringContainsString(route('conductores.autorizar-acceso', $conductor), $controlador->edit($conductor)->render());

        $listado = $controlador->index($this->request('/conductores', [], 4, 'GET'))->render();
        self::assertStringContainsString(route('conductores.show', $conductor), $listado);
        self::assertStringNotContainsString(route('conductores.edit', $conductor), $listado);
        $this->bloqueado(fn () => $controlador->edit($conductor));
    }

    public function test_unidad_y_conductor_actual_se_consultan_desde_el_vehiculo(): void
    {
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());
        $unidad = Unidad::create(['nombre' => 'Unidad Destino']);
        $vehiculo = Vehiculo::findOrFail(2);
        $controlador = new VehiculoController();
        $controlador->guardarAsignacion($this->request('/vehiculos/2/asignacion', ['conductor_id' => 2, 'confirmacion' => '1']), $vehiculo);
        (new ConductorController())->revocar(
            $this->request('/conductores/2'),
            Conductor::findOrFail(2),
            $vehiculo->asignacionActiva()->firstOrFail(),
        );
        $controlador->guardarAsignacion($this->request('/vehiculos/2/asignacion', ['conductor_id' => 1, 'confirmacion' => '1']), $vehiculo);
        $vehiculo->update(['unidad_id' => $unidad->id]);

        self::assertSame(1, $vehiculo->fresh()->asignacionActiva->conductor_id);
        self::assertSame(2, $vehiculo->asignacionesConductores()->count());
        self::assertSame($unidad->id, Conductor::findOrFail(1)->asignacionActiva->vehiculo->unidad_id);
        self::assertNull(Conductor::findOrFail(2)->asignacionActiva);
        self::assertStringContainsString('Sin conductor asignado', $controlador->show(Vehiculo::findOrFail(1))->render());

        $filtro = $this->request('/vehiculos', ['unidad_id' => $unidad->id, 'por_pagina' => 30], 1, 'GET');
        $listado = $controlador->index($filtro);
        self::assertSame([2], $listado->getData()['vehiculos']->modelKeys());
        $html = $listado->render();
        self::assertStringContainsString('min="10" max="30" step="20" value="30" readonly', $html);
        self::assertStringContainsString('>Limpiar</a>', $html);
        self::assertStringNotContainsString('Conductor Uno', $html);
        self::assertStringNotContainsString('Sin conductor asignado', $html);
        self::assertStringNotContainsString(route('vehiculos.asignacion', $vehiculo), $html);
        self::assertStringContainsString(route('vehiculos.show', $vehiculo), $html);
        self::assertStringContainsString(route('vehiculos.edit', $vehiculo), $html);
        self::assertStringContainsString(route('reportes.vehiculos', ['vehiculo_id' => $vehiculo->id]), $html);
        self::assertStringContainsString('Conductor Uno', $controlador->show($vehiculo)->render());
        self::assertStringContainsString('Ingrese la placa', $html);

        foreach ([
            [['buscar' => '22bb', 'unidad_id' => $unidad->id], [2]],
            [['buscar' => '22bb', 'unidad_id' => 1], []],
            [['buscar' => 'V-2'], []],
            [['buscar' => '%'], []],
        ] as [$criterios, $esperados]) {
            $solicitud = $this->request('/vehiculos', $criterios, 1, 'GET');
            self::assertSame($esperados, $controlador->index($solicitud)->getData()['vehiculos']->modelKeys());
        }
        self::assertStringContainsString('Conductor Uno', (new UnidadController())->show($unidad)->render());

        $conductores = new ConductorController();
        $filtro = $this->request('/conductores', ['buscar' => 'unidad destino'], 1, 'GET');
        self::assertSame([1], $conductores->index($filtro)->getData()['conductores']->getCollection()->modelKeys());
        $filtro = $this->request('/conductores', ['buscar' => '111AAA'], 1, 'GET');
        self::assertCount(0, $conductores->index($filtro)->getData()['conductores']);
        $listado = $conductores->index($this->request('/conductores', [], 1, 'GET'));
        self::assertStringContainsString('Sin vehículo asignado', $listado->render());

        $entrada = ['autorizacion_id' => $vehiculo->fresh()->asignacionActiva->id, 'tipo_combustible_id' => 1, 'kilometraje' => '12345'];
        $this->request('/mis-solicitudes', $entrada, 2);
        $solicitud = (new SolicitudValeService())->solicitar(1, $entrada);
        self::assertSame('Unidad Destino', $solicitud->datos_conductor['unidad']);
        $vehiculo->update(['unidad_id' => 1]);
        self::assertSame('Unidad Destino', $solicitud->fresh()->datos_conductor['unidad']);
    }

    public function test_editar_y_completar_diesel_con_lugar_de_entrega_en_texto(): void
    {
        $id = DB::table('vales_proyectados')->insertGetId([
            'anio' => 2026, 'numero_vale' => 1, 'serie_correlativa_id' => 2,
            'tipo_combustible_id' => 2, 'fecha' => '2026-11-16', 'estado' => 'EMITIDO',
            'vehiculo_id' => 1, 'apertura_programatica_id' => 1, 'estacion_servicio_id' => 1,
            'kilometraje' => '12345', 'lugar_entrega' => 'Almacén anterior', 'usuario_id' => 1,
        ]);
        $vale = ValeCombustible::findOrFail($id);
        $controller = new ValeCombustibleController;
        $edicion = $this->request("/vales-combustible/$id", [
            'fecha' => '2026-11-16', 'vehiculo_id' => 1, 'kilometraje' => '12345',
            'lugar_entrega' => 'Depósito central',
        ], 1, 'PUT');
        $controller->update($edicion, $vale);
        self::assertSame('Depósito central', $vale->refresh()->lugar_entrega);

        $consumo = ['numero_factura' => 'D-1', 'cantidad_litros' => '5', 'fecha_carga' => '2026-11-16'];
        $sinLugar = $this->request("/vales-combustible/$id/completar", $consumo + ['lugar_entrega' => ' ']);
        try {
            $controller->completar($sinLugar, $vale);
            self::fail('La finalización de diésel exige un lugar de entrega.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertArrayHasKey('lugar_entrega', $e->errors());
        }
        self::assertSame('EMITIDO', $vale->refresh()->estado);

        $entrada = $this->request("/vales-combustible/$id/completar", $consumo + ['lugar_entrega' => 'Depósito del taller']);
        $controller->completar($entrada, $vale);
        self::assertSame('COMPLETADO', $vale->refresh()->estado);
        self::assertSame('Depósito del taller', $vale->lugar_entrega);
        self::assertSame(1, (int) $vale->numero_vale);
    }

    public function test_rechazo_sin_motivo_y_emisiones_sin_aprobacion_se_bloquean(): void
    {
        $service=new SolicitudValeService;
        $this->request('/mis-solicitudes',['autorizacion_id'=>1,'kilometraje'=>'10'],2);
        $this->bloqueado(fn()=>(new SolicitudValeController)->store(request(),$service));
        $this->request('/mis-solicitudes',[],2);
        $s=$service->solicitar(1,['autorizacion_id'=>1,'tipo_combustible_id'=>1,'kilometraje'=>'10']);
        $this->comprobarFormularioEmision($s, false);
        $this->request('/vales-combustible',['solicitud_id'=>$s->id]);
        $this->bloqueado(fn()=>DB::transaction(fn()=>$service->paraEmitir(['vehiculo_id'=>1,'tipo_combustible_id'=>1])));
        $this->request('/solicitudes-vales/'.$s->id,['decision'=>'RECHAZADA']);
        $this->bloqueado(fn()=>(new SolicitudValeController)->revisar(request(),$s,$service));
        $this->request('/solicitudes-vales/'.$s->id,['decision'=>'RECHAZADA','motivo'=>'No corresponde']);
        (new SolicitudValeController)->revisar(request(),$s,$service);
        self::assertSame('RECHAZADA',$s->fresh()->estado);
        self::assertSame('No corresponde',$s->fresh()->motivo_revision);
        $this->comprobarFormularioEmision($s->fresh(), false);
        $this->request('/vales-combustible',['solicitud_id'=>$s->id]);
        $this->bloqueado(fn()=>DB::transaction(fn()=>$service->paraEmitir(['vehiculo_id'=>1,'tipo_combustible_id'=>1])));
        $this->request('/vales-combustible',[]);
        $this->bloqueado(fn()=>(new ValeCombustibleController)->store(request()));
        $this->request('/vales-combustible/create',['solicitud_id' => $s->id],1,'GET');
        self::assertStringContainsString('solicitudes-vales',(new ValeCombustibleController)->create(request())->getTargetUrl());
        self::assertSame(0,DB::table('series_correlativas')->sum('ultimo_numero'));
    }

    private function comprobarFormularioEmision(SolicitudVale $solicitud, bool $emitible): void
    {
        $r = $this->request('/vales-combustible/create', ['solicitud_id' => $solicitud->id], 1, 'GET');
        $respuesta = (new ValeCombustibleController)->create($r);
        $acciones = view('conductores.partials.acciones-solicitud', ['s' => $solicitud])->render();

        if ($emitible) {
            self::assertSame('vales_combustible.create', $respuesta->name());
            self::assertStringContainsString('Emitir vale', $acciones);
            return;
        }

        self::assertSame(route('solicitudes-vales.index'), $respuesta->getTargetUrl());
        self::assertStringNotContainsString('Emitir vale', $acciones);
        $mensaje = $solicitud->estado === 'ATENDIDA'
            ? 'La solicitud ya fue atendida.'
            : 'La solicitud debe estar aprobada para emitir un vale.';
        $listado = $this->request('/solicitudes-vales', [], 1, 'GET');
        self::assertStringContainsString($mensaje, (new SolicitudValeController)->index($listado)
            ->with('errors', new \Illuminate\Support\ViewErrorBag)->render());
    }

    public function test_emision_manual_conserva_selectores_y_usa_la_serie_del_combustible(): void
    {
        $controller = new ValeCombustibleController;
        $formulario = $controller->create($this->request('/vales-combustible/create', [], 1, 'GET'));
        $html = $formulario->with('errors', new \Illuminate\Support\ViewErrorBag)->render();
        self::assertStringContainsString('<select name="tipo_combustible_id"', $html);
        self::assertSame([1, 2], $formulario->getData()['vehiculos']->pluck('id')->all());

        $datos = [
            'fecha' => '2026-11-16', 'tipo_combustible_id' => 2, 'vehiculo_id' => 1,
            'estacion_servicio_id' => 1, 'lugar_entrega' => 'Taller municipal',
            'detalle_asignacion' => 'Trabajo municipal',
        ];
        foreach (['12.500', '12,500', '12500.5', '-100'] as $invalido) {
            try {
                $controller->store($this->request('/vales-combustible', $datos + ['kilometraje' => $invalido]));
                self::fail('La emisión debe rechazar un kilometraje inválido.');
            } catch (Illuminate\Validation\ValidationException $error) {
                self::assertSame(Vehiculo::MENSAJE_KILOMETRAJE, $error->errors()['kilometraje'][0]);
            }
        }
        self::assertFalse(ValeCombustible::exists());
        $controller->store($this->request('/vales-combustible', $datos + ['kilometraje' => '0']));

        $vale = ValeCombustible::sole();
        self::assertSame('0', $vale->kilometraje);
        self::assertSame(2, $vale->tipo_combustible_id);
        self::assertSame('GAMS-DIE', DB::table('series_correlativas')->where('id', $vale->serie_correlativa_id)->value('codigo_serie'));
        self::assertFalse(SolicitudVale::exists());
    }

    public function test_vehiculo_distinto_y_usuario_sin_permiso_no_pueden_emitir(): void
    {
        $service=new SolicitudValeService;
        $this->request('/mis-solicitudes',[],2);
        $s=$service->solicitar(1,['autorizacion_id'=>1,'tipo_combustible_id'=>1,'kilometraje'=>'10']);
        $this->request('/solicitudes-vales/'.$s->id,[],1);
        $service->revisar($s->id,true,null);
        $entrada=['solicitud_id'=>$s->id,'vehiculo_id'=>2,'tipo_combustible_id'=>1];
        $this->request('/vales-combustible',$entrada);
        $this->bloqueado(fn()=>DB::transaction(fn()=>$service->paraEmitir($entrada)));
        self::assertSame('APROBADA',$s->fresh()->estado);
        self::assertSame(0,DB::table('series_correlativas')->sum('ultimo_numero'));
        $this->request('/vales-combustible',$entrada,2);
        $this->bloqueado(fn()=>DB::transaction(fn()=>$service->paraEmitir($entrada)));
    }

    public function test_correccion_exige_motivo_preserva_historial_y_bloquea_segunda_pestana(): void
    {
        $this->crearTablaDeAvisos();
        DB::table('vales_proyectados')->insert(['id'=>10,'serie_correlativa_id'=>1,'numero_vale'=>10,'anio'=>2026,'estado'=>'EMITIDO','vehiculo_id'=>1,'tipo_combustible_id'=>1,'estacion_servicio_id'=>1,'fecha'=>'2026-11-16','fecha_carga'=>'2026-11-16','numero_factura'=>'ANTERIOR','cantidad_litros'=>'5','precio_unitario'=>'7','total'=>'35.00','consumo_verificacion'=>'PENDIENTE','consumo_enviado_en'=>'2026-11-16 10:00:00']);
        $otroVale = DB::table('vales_proyectados')->where('id', 10)->first();
        DB::table('vales_proyectados')->insert(array_replace((array) $otroVale, ['id' => 11, 'numero_vale' => 11]));
        DB::table('usuarios')->insert(['id' => 5, 'nombre' => 'Otro técnico', 'rol_id' => 1, 'estado' => 1]);
        $avisos = app(\App\Services\AvisosSistema::class);
        foreach ([10, 11] as $id) {
            $avisos->tecnicos('carga-prueba-'.$id, 'Nuevo consumo reportado pendiente de verificación', '', route('cargas-conductores.show', $id, false));
        }
        $tecnico = Usuario::findOrFail(1);
        $otroTecnico = Usuario::findOrFail(5);
        self::assertSame(2, $avisos->bandeja($tecnico)['no_leidas']);
        $this->request('/cargas-conductores/10',[],1);
        $service=new RevisionConsumoVale;
        $version=ValeCombustible::findOrFail(10)->versionCarga();
        $entrada=['numero_factura'=>'CORREGIDA','fecha_carga'=>'2026-11-16','cantidad_litros'=>'6','version_carga'=>$version];
        $this->bloqueado(fn()=>$service->corregirCarga(10,$entrada));
        self::assertSame('ANTERIOR',ValeCombustible::findOrFail(10)->numero_factura);
        $entrada['motivo_correccion']='Error de transcripción de factura';
        DB::table('vehiculos')->where('id', 1)->update(['capacidad_tanque_litros' => 5]);
        foreach (['2026-11-15', '2026-11-17', '2026-02-30'] as $fechaInvalida) {
            $this->bloqueado(fn () => $service->corregirCarga(10, array_replace($entrada, ['fecha_carga' => $fechaInvalida])));
        }
        try {
            $service->corregirCarga(10, $entrada + ['kilometraje' => str_repeat('1', 51)]);
            self::fail('No se debe aceptar un kilometraje de más de 50 caracteres.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            self::assertArrayHasKey('kilometraje', $e->errors());
        }
        self::assertSame('ANTERIOR', ValeCombustible::findOrFail(10)->numero_factura);
        self::assertSame(2, $avisos->bandeja($tecnico)['no_leidas']);
        $entrada['kilometraje'] = str_repeat('1', 50);
        $corregida = $service->corregirCarga(10,$entrada);
        $bandeja = $avisos->bandeja($tecnico, true);
        self::assertSame(1, $bandeja['no_leidas']);
        self::assertSame('carga:11', $bandeja['avisos'][0]['clave']);
        self::assertTrue(collect($bandeja['historial'])->firstWhere('clave', 'carga:10')['leida']);
        self::assertSame(2, $avisos->bandeja($otroTecnico)['no_leidas']);
        self::assertStringContainsString('superan la capacidad', $service->advertenciaCapacidad($corregida));
        $v=ValeCombustible::findOrFail(10);
        self::assertSame($entrada['kilometraje'], $v->kilometraje);
        self::assertSame('42.00',$v->total);self::assertSame('PENDIENTE',$v->consumo_verificacion);
        $registro=App\Models\Auditoria::where('accion','CORREGIR CARGA')->firstOrFail();
        self::assertSame('ANTERIOR',$registro->datos_anteriores['numero_factura']);
        self::assertSame('CORREGIDA',$registro->datos_nuevos['numero_factura']);
        self::assertStringContainsString($entrada['motivo_correccion'],$registro->descripcion);
        $entrada['numero_factura']='SEGUNDA PESTAÑA';
        $this->bloqueado(fn()=>$service->corregirCarga(10,$entrada));
        self::assertSame('CORREGIDA',ValeCombustible::findOrFail(10)->numero_factura);
        $service->revisar(10,1);
        self::assertSame('VERIFICADO',ValeCombustible::findOrFail(10)->consumo_verificacion);
        $this->bloqueado(fn()=>$service->revisar(10,1));
        self::assertSame(1,App\Models\Auditoria::where('accion','VERIFICAR CONSUMO')->count());
        $entrada['version_carga']=ValeCombustible::findOrFail(10)->versionCarga();
        $this->bloqueado(fn()=>$service->corregirCarga(10,$entrada));
        self::assertSame('CORREGIDA',ValeCombustible::findOrFail(10)->numero_factura);
    }

    public function test_vale_historico_sin_solicitud_se_consulta_e_imprime(): void
    {
        DB::table('vales_proyectados')->insert(['id'=>20,'serie_correlativa_id'=>1,'numero_vale'=>20,'anio'=>2026,'estado'=>'COMPLETADO','vehiculo_id'=>1,'tipo_combustible_id'=>1,'fecha'=>'2026-11-10','cantidad_litros'=>'5','precio_unitario'=>'7','total'=>'35.00']);
        $this->request('/vales-combustible/20',[],1,'GET');
        $v=ValeCombustible::findOrFail(20);
        self::assertNull($v->solicitudGams);
        self::assertSame('vales_combustible.show',(new ValeCombustibleController)->show($v)->name());
        self::assertSame('vales_combustible.imprimir_gams',(new ValeCombustibleController)->imprimir($v)->name());
        $this->request('/cargas-conductores/20', ['consulta' => ['por_pagina' => 30, 'page' => 2]], 1, 'GET');
        $detalle = (new CargaConductorController)->show(request(), $v);
        self::assertInstanceOf(\Illuminate\Contracts\View\View::class, $detalle);
        self::assertSame('conductores.carga-detalle', $detalle->name());
        self::assertTrue($detalle->getData()['valeCombustible']->is($v));
        $html = $detalle->with('errors', new \Illuminate\Support\ViewErrorBag)->render();
        self::assertStringContainsString($v->numero_vale_visible, $html);
        self::assertStringContainsString('5,00 L', $html);
        self::assertStringContainsString('href="'.e(route('cargas-conductores.index', ['por_pagina' => 30, 'page' => 2])).'"', $html);
        self::assertSame(0,DB::table('series_correlativas')->sum('ultimo_numero'));
    }

    public function test_doble_clic_mismo_token_y_segunda_pestana_no_duplican_vale(): void
    {
        $service=new SolicitudValeService;$controller=new ValeCombustibleController;
        $this->request('/mis-solicitudes',[],2);
        $s=$service->solicitar(1,['autorizacion_id'=>1,'tipo_combustible_id'=>1,'kilometraje'=>'10']);
        $this->request('/solicitudes-vales/'.$s->id,[],1);
        $service->revisar($s->id,true,null);
        $this->comprobarFormularioEmision($s->fresh(), true);
        $token=(string)Illuminate\Support\Str::uuid();
        $entrada=['solicitud_id'=>$s->id,'emision_token'=>$token,'fecha'=>'2026-11-16','tipo_combustible_id'=>1,'estacion_servicio_id'=>1,'vehiculo_id'=>1,'detalle_asignacion'=>'Trabajo','kilometraje'=>'10'];
        $cache=Illuminate\Support\Facades\Cache::store('file');
        $clave='emision-gams:'.hash('sha256','1:'.$s->id.':'.$token);
        try {
            $this->request('/vales-combustible',$entrada);
            $primera=$controller->store(request());
            $this->request('/vales-combustible',$entrada);
            $segunda=$controller->store(request());
            self::assertSame($primera->getTargetUrl(),$segunda->getTargetUrl());
            self::assertSame(1,ValeCombustible::count());
            self::assertSame(1,DB::table('series_correlativas')->where('id',1)->value('ultimo_numero'));
            $entrada['emision_token']=(string)Illuminate\Support\Str::uuid();
            $this->request('/vales-combustible',$entrada);
            self::assertSame(route('solicitudes-vales.index'), $controller->store(request())->getTargetUrl());
            self::assertSame('La solicitud ya fue atendida.', session('solicitud_aviso'));
            $s->refresh();
            self::assertSame('ATENDIDA', $s->estado);
            $this->comprobarFormularioEmision($s, false);

            $vale = $s->vale;
            $r = $this->request("/vales-combustible/{$vale->id}/anular", ['motivo_anulacion' => 'Vale no utilizado']);
            $controller->anular($r, $vale);
            self::assertSame('ANULADO', $vale->fresh()->estado);
            $s->refresh();
            self::assertSame('ATENDIDA', $s->estado);
            self::assertEquals($vale->id, $s->vale_id);
            $this->comprobarFormularioEmision($s, false);

            $this->request('/vales-combustible', $entrada);
            self::assertSame(route('solicitudes-vales.index'), $controller->store(request())->getTargetUrl());
            self::assertSame(1,ValeCombustible::count());
            self::assertSame(1, DB::table('series_correlativas')->where('id', 1)->value('ultimo_numero'));
        } finally {$cache->forget($clave);}
    }

    public function test_fallo_al_guardar_revierte_correlativo_y_conserva_aprobacion(): void
    {
        $service=new SolicitudValeService;
        $this->request('/mis-solicitudes',[],2);
        $s=$service->solicitar(1,['autorizacion_id'=>1,'tipo_combustible_id'=>1,'kilometraje'=>'10']);
        $this->request('/solicitudes-vales/'.$s->id,[],1);
        $service->revisar($s->id,true,null);
        $dispatcher=ValeCombustible::getEventDispatcher();
        ValeCombustible::setEventDispatcher(clone $dispatcher);
        ValeCombustible::creating(function(){throw new RuntimeException('Fallo simulado al guardar');});
        try {
            $this->request('/vales-combustible',['solicitud_id'=>$s->id,'fecha'=>'2026-11-16','tipo_combustible_id'=>1,'estacion_servicio_id'=>1,'vehiculo_id'=>1,'detalle_asignacion'=>'Trabajo','kilometraje'=>'10']);
            try{(new ValeCombustibleController)->store(request());self::fail('Debía fallar el guardado');}
            catch(RuntimeException $e){self::assertSame('Fallo simulado al guardar',$e->getMessage());}
            self::assertSame(0,DB::table('series_correlativas')->sum('ultimo_numero'));
            self::assertSame(0,ValeCombustible::count());
            self::assertSame('APROBADA',$s->fresh()->estado);
            self::assertNull($s->fresh()->vale_id);
        } finally {ValeCombustible::setEventDispatcher($dispatcher);}
    }

    private function valesParaPantalla(): void
    {
        for($id=101;$id<=135;$id++){
            $fila=['id'=>$id,'serie_correlativa_id'=>1,'numero_vale'=>$id,'anio'=>2026,'estado'=>'EMITIDO','vehiculo_id'=>1,'tipo_combustible_id'=>1,'fecha'=>'2026-11-10','conductor_nombre'=>'Conductor Uno'];
            if($id===101)$fila['fecha']='2026-10-31';
            if(in_array($id,[102,103,104],true))$fila+=['cantidad_litros'=>'5','precio_unitario'=>'7','total'=>'35.00','numero_factura'=>'FACT-'.$id,'fecha_carga'=>'2026-12-01'];
            if($id===102)$fila+=['consumo_verificacion'=>'PENDIENTE','consumo_enviado_en'=>'2026-11-10 10:00:00'];
            if($id===103)$fila=array_merge($fila,['estado'=>'COMPLETADO','serie_correlativa_id'=>2,'tipo_combustible_id'=>2,'vehiculo_id'=>2,'conductor_nombre'=>'Otra Persona','consumo_verificacion'=>'VERIFICADO','consumo_revisado_por'=>1,'consumo_revisado_en'=>'2026-11-10 12:00:00']);
            if($id===104)$fila['estado']='COMPLETADO';
            if($id===105)$fila['estado']='ANULADO';
            DB::table('vales_proyectados')->insert($fila);
        }
        DB::table('vales_proyectados')->insert(['id'=>199,'serie_correlativa_id'=>3,'numero_vale'=>199,'anio'=>2026,'estado'=>'ENTREGADO','entrega_policia_id'=>1,'fecha'=>'2026-11-10']);
    }

    private function listado(array $filtros=[])
    {
        $this->request('/cargas-conductores',$filtros,1,'GET');
        return (new CargaConductorController)->index(request());
    }

    public function test_pantalla_unificada_incluye_sin_reporte_y_filtra_estados_sin_duplicar(): void
    {
        $this->valesParaPantalla();
        $vales=$this->listado()->getData()['vales'];
        self::assertSame(35,$vales->total());self::assertSame(10,$vales->perPage());
        self::assertSame(35,ValeCombustible::municipales()->count());
        self::assertSame(32,$this->listado(['estado'=>'SIN_REPORTE'])->getData()['vales']->total());
        self::assertSame([104,102],$this->listado(['estado'=>'PENDIENTE'])->getData()['vales']->pluck('id')->all());
        self::assertSame([103],$this->listado(['estado'=>'VERIFICADO'])->getData()['vales']->pluck('id')->all());
        self::assertSame('SIN_REPORTE',ValeCombustible::findOrFail(101)->estado_carga_unificada);
        self::assertFalse(ValeCombustible::findOrFail(101)->reporteCompletoParaVerificar());
        self::assertSame('PENDIENTE',ValeCombustible::findOrFail(104)->estado_carga_unificada);
    }

    public function test_filtros_de_carga_numero_conductor_vehiculo_combustible_y_paginacion(): void
    {
        $this->valesParaPantalla();
        foreach (['103', 'GAMS-DIE-2026-000103', 'GAMS_DIE-0000103', 'V-2', '222BBB', 'FACT-103'] as $termino) {
            $resultado = $this->listado(['buscar' => $termino])->getData();
            self::assertSame([103], $resultado['vales']->pluck('id')->all(), $termino);
            self::assertSame(35.0, (float) $resultado['totalFiltrado']);
        }
        foreach([['numero_vale'=>'GAMS-DIE-2026-000103'],['conductor'=>'Otra Persona'],['vehiculo_id'=>2],['combustible'=>'GAMS-DIE'],['anio'=>2026,'mes'=>12,'conductor'=>'Otra Persona','vehiculo_id'=>2,'combustible'=>'GAMS-DIE','estado'=>'VERIFICADO']] as $f){
            self::assertSame([103],$this->listado($f)->getData()['vales']->pluck('id')->all());
        }
        self::assertSame(0,$this->listado(['anio'=>2026,'mes'=>11])->getData()['vales']->total());
        self::assertSame([101],$this->listado(['buscar'=>'101','estado'=>'SIN_REPORTE'])->getData()['vales']->pluck('id')->all());
        self::assertSame(0,$this->listado(['anio'=>2025])->getData()['vales']->total());
        $pagina=$this->listado(['por_pagina'=>30,'page'=>2,'combustible'=>'GAMS-GAS'])->getData()['vales'];
        self::assertSame(34,$pagina->total());self::assertSame(30,$pagina->perPage());self::assertSame(4,$pagina->count());
        self::assertSame(31,$pagina->firstItem());self::assertStringContainsString('combustible=GAMS-GAS',$pagina->url(1));self::assertStringContainsString('por_pagina=30',$pagina->url(1));
        $this->bloqueado(fn()=>$this->listado(['por_pagina'=>20]));

        DB::table('vales_proyectados')->where('id', 102)->update(['fecha_carga' => '2027-01-02 23:59:59']);
        self::assertSame([102], $this->listado(['anio' => 2027])->getData()['vales']->pluck('id')->all());
        self::assertSame([102], $this->listado(['anio' => 2027, 'mes' => 1, 'estado' => 'PENDIENTE'])->getData()['vales']->pluck('id')->all());
        self::assertSame(2, $this->listado(['anio' => 2026])->getData()['vales']->total());
        self::assertSame([102], $this->listado(['fecha_desde' => '2027-01-02', 'fecha_hasta' => '2027-01-02'])->getData()['vales']->pluck('id')->all());
        self::assertSame([102], $this->listado(['fecha_desde' => '2027-01-01', 'fecha_hasta' => '2027-12-31'])->getData()['vales']->pluck('id')->all());
        $this->bloqueado(fn () => $this->listado(['fecha_desde' => '2027-01-02', 'fecha_hasta' => '2026-12-01']));
        $this->bloqueado(fn () => $this->listado(['fecha_hasta' => '2026-12-01']));

        DB::table('vales_proyectados')->whereBetween('id', [106, 115])->update([
            'fecha_carga' => '2026-12-15', 'total' => '10.00',
        ]);
        $criterios = ['fecha_desde' => '2026-12-01', 'fecha_hasta' => '2027-01-02', 'conductor' => 'Conductor Uno', 'por_pagina' => 10];
        $primera = $this->listado($criterios)->getData();
        $segunda = $this->listado([...$criterios, 'page' => 2])->getData();
        self::assertSame(12, $primera['vales']->total());
        self::assertSame([104, 102], $segunda['vales']->pluck('id')->all());
        self::assertSame(170.0, (float) $primera['totalFiltrado']);
        self::assertSame($primera['totalFiltrado'], $segunda['totalFiltrado']);
        parse_str(parse_url($segunda['vales']->url(1), PHP_URL_QUERY), $enlace);
        foreach ($criterios as $nombre => $valor) {
            self::assertSame((string) $valor, $enlace[$nombre]);
        }
    }

    public function test_filtro_de_cargas_distingue_conductores_homonimos_y_conserva_el_historial(): void
    {
        $this->valesParaPantalla();
        DB::table('conductores')->whereIn('id', [1, 2])->update(['nombre_completo' => 'Álex Flores']);
        DB::table('conductores')->insert(['id' => 3, 'nombre_completo' => 'Zoe Flores', 'ci' => '2222222']);
        DB::table('usuarios')->where('id', 3)->update(['estado' => false]);
        DB::table('solicitudes_vales')->insert(['vale_id' => 102, 'autorizacion_id' => 1, 'estado' => 'ATENDIDA']);
        DB::table('vales_proyectados')->where('id', 102)->update(['conductor_nombre' => 'Nombre anterior', 'conductor_ci' => '7654321']);
        DB::table('vales_proyectados')->where('id', 103)->update(['conductor_nombre' => 'Álex Flores', 'conductor_ci' => '7654321']);

        $filtros = ['conductor_id' => 2, 'anio' => 2026, 'mes' => 12, 'estado' => 'VERIFICADO'];
        $resultado = $this->listado($filtros)->getData();
        self::assertSame([103], $resultado['vales']->pluck('id')->all());
        self::assertSame(35.0, (float) $resultado['totalFiltrado']);
        self::assertEquals($filtros, $resultado['contexto']['consulta']);
        self::assertStringContainsString('conductor_id=2', $resultado['vales']->url(2));
        self::assertSame([
            1 => 'Álex Flores · CI 1234567',
            2 => 'Álex Flores · CI 7654321 · Inactivo',
            3 => 'Zoe Flores',
        ], $resultado['conductoresFiltro']->all());
        self::assertSame([102], $this->listado(['conductor_id' => 1])->getData()['vales']->pluck('id')->all());
        $this->bloqueado(fn () => $this->listado(['conductor_id' => 999]));
    }

    public function test_formulario_de_cargas_muestra_un_calendario_y_busqueda_manual(): void
    {
        $this->valesParaPantalla();
        $view = $this->listado(['por_pagina' => 30]);
        Illuminate\Support\Facades\View::share('errors',new Illuminate\Support\ViewErrorBag);
        $html = $view->render();
        $inicioFiltros = strpos($html, '<form id="cargas-filtros"');
        self::assertNotFalse($inicioFiltros);
        $formulario = substr($html, $inicioFiltros, strpos($html, '</form>', $inicioFiltros) - $inicioFiltros);
        preg_match_all('/\bname="([^"]+)"/', $formulario, $campos);
        self::assertSame(['buscar', 'conductor_id', 'estado', 'fecha_desde', 'fecha_hasta', 'mes', 'anio', 'por_pagina'], $campos[1]);
        self::assertStringContainsString('placeholder="Buscar conductor..."', $formulario);
        self::assertStringContainsString('value="">Todos</option>', $formulario);
        self::assertStringContainsString('Período de carga', $formulario);
        self::assertStringNotContainsString('Elegir rango de fechas', $formulario);
        self::assertStringContainsString('aria-label="Abrir calendario de carga"', $formulario);
        self::assertStringContainsString('cargas-periodo.js', $html);
        self::assertStringContainsString('data-busqueda-manual', $formulario);
        self::assertStringNotContainsString('data-filtros-automaticos', $formulario);
        self::assertStringContainsString('method="get" action="'.route('cargas-conductores.index').'"', $formulario);
        self::assertMatchesRegularExpression('/<label for="f-buscar">Buscar vale o\s+placa\s*<\/label>/', $formulario);
        self::assertMatchesRegularExpression('/<button[^>]+type="submit"[^>]*>.*?Buscar<\/button>/s', $formulario);
        self::assertMatchesRegularExpression('/<a[^>]+href="'.preg_quote(route('cargas-conductores.index'), '/').'"[^>]*>.*?Limpiar<\/a>/s', $formulario);
    }

    public function test_iconos_rutas_impresion_anulacion_y_proteccion_sin_reporte(): void
    {
        $this->valesParaPantalla();
        $view=$this->listado(['por_pagina'=>30]);
        Illuminate\Support\Facades\View::share('errors',new Illuminate\Support\ViewErrorBag);
        $html=$view->render();
        preg_match('/<thead><tr>(.*?)<\/tr><\/thead>/s', $html, $cabecera);
        preg_match_all('/<th\b[^>]*>([^<]+)<\/th>/', $cabecera[1], $columnas);
        self::assertSame(['Fecha de emisión', 'N.º de vale', 'Vehículo', 'Conductor', 'Estado del vale', 'Acciones'], $columnas[1]);
        $html.=$this->listado(['por_pagina'=>30,'page'=>2])->render();
        self::assertStringNotContainsString('FACT-102', $html);
        self::assertStringNotContainsString('Total filtrado:', $html);
        foreach(['bi-eye','cargas-cantidad','min="10" max="30" step="20" value="30" readonly','Período de carga','Estado de carga'] as $texto)self::assertTrue(str_contains($html,$texto),'Falta el elemento: '.$texto);
        self::assertStringNotContainsString('Emitir vales',$html);
        self::assertStringNotContainsString(route('vales-combustible.completar.formulario',101),$html);
        self::assertStringNotContainsString(route('vales-combustible.completar.formulario',102),$html);
        self::assertStringNotContainsString(route('cargas-conductores.imprimir-comprobante',102),$html);
        self::assertStringNotContainsString(route('cargas-conductores.imprimir-comprobante',101),$html);
        self::assertStringNotContainsString(route('vales-combustible.anular',135),$html);
        self::assertStringNotContainsString(route('vales-combustible.imprimir',135),$html);
        self::assertStringNotContainsString(route('cargas-conductores.edit',104),$html);
        self::assertStringNotContainsString(route('vales-combustible.consumo.verificar',102),$html);
        $cargas = new CargaConductorController;
        DB::table('vales_proyectados')->where('id', 102)->update(['kilometraje' => '12500']);
        $peticionDetalle = $this->request(route('cargas-conductores.show', 102), [], 1, 'GET');
        $detalle = $cargas->show($peticionDetalle, ValeCombustible::findOrFail(102))->render();
        foreach (['GAMS_GAS-000102', '10/11/2026', '01/12/2026', '10/11/2026 10:00:00', 'FACT-102', '12500',
            '5,00 L', 'Bs 35,00', 'Precio unitario histórico', 'Pendiente de verificación', 'VERIFICAR CONSUMO', 'Corregir carga'] as $dato) {
            self::assertStringContainsString($dato, $detalle);
        }
        $peticionRevision = $this->request(route('cargas-conductores.show', 103), [], 1, 'GET');
        $detalleRevisado = $cargas->show($peticionRevision, ValeCombustible::findOrFail(103))->render();
        self::assertStringContainsString('Última revisión', $detalleRevisado);
        self::assertStringContainsString('10/11/2026 12:00:00', $detalleRevisado);
        self::assertStringContainsString(Usuario::findOrFail(1)->name, $detalleRevisado);
        self::assertStringNotContainsString('Corregir carga', $detalleRevisado);
        $url = route('cargas-conductores.imprimir-comprobante', 102);
        $peticion = $this->request($url, [], 1, 'GET');
        self::assertSame('cargas-conductores.imprimir-comprobante', $this->app['router']->getRoutes()->match($peticion)->getName());
        $comprobante = $cargas->imprimirComprobante($peticion, ValeCombustible::findOrFail(102))->getContent();
        self::assertStringContainsString('FACT-102', $comprobante);
        self::assertStringContainsString('GAMS_GAS-000102', $comprobante);
        self::assertStringContainsString('size: letter', $comprobante);
        self::assertStringContainsString('5,00 L', $comprobante);
        self::assertStringContainsString('Bs 7,00/L', $comprobante);
        self::assertStringContainsString('Bs 35,00', $comprobante);
        self::assertStringContainsString("window.addEventListener('load', () => window.print())", $comprobante);
        self::assertStringNotContainsString('No reemplaza la factura ni el vale oficial', $comprobante);
        $this->bloqueado(fn () => $cargas->imprimirComprobante($peticion, ValeCombustible::findOrFail(101)));
        self::assertStringNotContainsString(route('solicitudes-vales.index', ['estado' => 'APROBADA']), $html);
        $this->request('/cargas-conductores/101',[],1,'GET');
        $sinReporte=ValeCombustible::findOrFail(101);
        $this->bloqueado(fn()=>(new CargaConductorController)->edit(request(),$sinReporte));
        $this->bloqueado(fn()=>(new RevisionConsumoVale)->revisar(101,1));
        $this->bloqueado(fn()=>(new RevisionConsumoVale)->corregirCarga(101,['numero_factura'=>'NO-REPORTADA','fecha_carga'=>'2026-11-16','cantidad_litros'=>'5','version_carga'=>$sinReporte->versionCarga(),'motivo_correccion'=>'Intento de registrar desde edición']));
        self::assertSame('SIN_REPORTE',$sinReporte->fresh()->estado_carga_unificada);
        $this->request('/vales-combustible/101/anular',[]);
        $this->bloqueado(fn()=>(new ValeCombustibleController)->anular(request(),$sinReporte));
        self::assertSame('EMITIDO',$sinReporte->fresh()->estado);
        $this->request('/vales-combustible/101/anular',['motivo_anulacion'=>'Vale no utilizado']);
        (new ValeCombustibleController)->anular(request(),$sinReporte);
        self::assertSame('ANULADO',$sinReporte->fresh()->estado);
        self::assertSame('Vale no utilizado',$sinReporte->fresh()->motivo_anulacion);
        self::assertSame(36,ValeCombustible::count());
        self::assertSame(1,App\Models\Auditoria::where('accion','ANULAR')->count());
        self::assertSame(0,DB::table('series_correlativas')->sum('ultimo_numero'));
    }

    public function test_anulacion_de_reportes_erroneos_conserva_facturas_y_excluye_consumos(): void
    {
        $this->valesParaPantalla();
        DB::table('vales_proyectados')->where('id', 104)->update([
            'estado' => 'EMITIDO', 'consumo_verificacion' => 'OBSERVADO',
        ]);
        DB::table('solicitudes_vales')->insert(['vale_id' => 102, 'estado' => 'ATENDIDA']);
        $controlador = new ValeCombustibleController;
        $datos = ['motivo_anulacion' => 'El conductor confirmó que el vale no se usó.'];
        $confirmado = $datos + ['confirmar_sin_carga' => '1'];

        $vale = ValeCombustible::findOrFail(102);
        $this->bloqueado(fn () => $controlador->anular($this->request('/anular', $datos), $vale));
        $this->bloqueado(fn () => $controlador->anular($this->request('/anular', $confirmado, 2), $vale));
        $this->bloqueado(fn () => $controlador->anular($this->request('/anular', $confirmado), ValeCombustible::findOrFail(103)));
        self::assertSame('EMITIDO', $vale->fresh()->estado);

        foreach ([102 => 'PENDIENTE', 104 => 'OBSERVADO'] as $id => $estadoReporte) {
            $original = ValeCombustible::findOrFail($id);
            $controlador->anular($this->request('/anular?origen=cargas', $confirmado), $original);
            $anulado = $original->fresh();
            self::assertSame('ANULADO', $anulado->estado);
            self::assertSame('INVALIDADO', $anulado->estado_carga_unificada);
            self::assertSame($estadoReporte, $anulado->consumo_verificacion);
            self::assertSame($original->numero_vale, $anulado->numero_vale);
            self::assertSame('FACT-'.$id, $anulado->numero_factura);
            self::assertSame($original->total, $anulado->total);
            self::assertNotNull($anulado->fecha_anulacion);
            $auditoria = App\Models\Auditoria::where('accion', 'ANULAR')->where('registro_id', $id)->sole();
            self::assertEquals(1, $auditoria->usuario_id);
            self::assertSame('FACT-'.$id, $auditoria->datos_anteriores['consumo']['numero_factura']);
            self::assertTrue($auditoria->datos_nuevos['consumo_invalidado']);
            self::assertSame($datos['motivo_anulacion'], $auditoria->datos_nuevos['motivo_anulacion']);
        }
        self::assertSame('ATENDIDA', DB::table('solicitudes_vales')->where('vale_id', 102)->value('estado'));
        self::assertSame(0, $this->listado(['estado' => 'PENDIENTE'])->getData()['vales']->total());
        self::assertSame(35.0, (float) $this->listado()->getData()['totalFiltrado']);
        self::assertSame([103], App\Support\ConsumoReporte::confirmados('gams')->pluck('id')->all());
        $this->bloqueado(fn () => (new RevisionConsumoVale)->registrarPorExcepcion(102, [
            'justificacion' => 'Nueva carga', 'fecha_carga' => '2026-12-01',
            'cantidad_litros' => '5', 'numero_factura' => 'NUEVA',
        ]));
    }

    public function test_registro_excepcional_conserva_responsable_y_exige_revision_independiente(): void
    {
        $this->valesParaPantalla();
        DB::table('vales_proyectados')->where('id', 101)->update(['estacion_servicio_id' => 1]);
        $vale = ValeCombustible::findOrFail(101);
        $servicio = new RevisionConsumoVale;
        $cargas = new CargaConductorController;
        $url = route('cargas-conductores.excepcion', $vale);
        $datos = ['fecha_carga' => '2026-11-01', 'cantidad_litros' => '3.5', 'numero_factura' => 'EX-101'];

        $this->bloqueado(fn () => $cargas->registrarPorExcepcion($this->request($url, $datos), $vale, $servicio));
        $datos['justificacion'] = 'El conductor presentó la factura y confirmó la carga.';
        DB::table('vehiculos')->where('id', $vale->vehiculo_id)->update(['capacidad_tanque_litros' => 3]);
        foreach (['2026-10-30', '2026-11-17', '2026-02-30'] as $fechaInvalida) {
            $entrada = array_replace($datos, ['fecha_carga' => $fechaInvalida]);
            $this->bloqueado(fn () => $cargas->registrarPorExcepcion($this->request($url, $entrada), $vale, $servicio));
        }
        $respuesta = $cargas->registrarPorExcepcion($this->request($url, $datos + ['precio_unitario' => '99']), $vale, $servicio);
        self::assertSame(route('cargas-conductores.show', $vale), $respuesta->getTargetUrl());
        self::assertStringContainsString('superan la capacidad', session('advertencia_capacidad'));
        $pendiente = $vale->fresh();
        self::assertSame('EMITIDO', $pendiente->estado);
        self::assertSame('PENDIENTE', $pendiente->consumo_verificacion);
        self::assertSame(1, (int) $pendiente->consumo_reportado_por);
        self::assertSame('24.50', $pendiente->total);
        self::assertNull($pendiente->consumo_revisado_en);

        $evento = App\Models\Auditoria::where('accion', 'REGISTRAR CARGA POR EXCEPCIÓN')->sole();
        self::assertEquals(1, $evento->usuario_id);
        self::assertStringContainsString($datos['justificacion'], $evento->descripcion);
        $this->bloqueado(fn () => $servicio->registrarPorExcepcion(101, $datos));
        $this->bloqueado(fn () => $servicio->revisar(101, 1));
        $this->bloqueado(fn () => (new ValeCombustibleController)->anular(
            $this->request('/vales-combustible/101/anular', ['motivo_anulacion' => 'Intento de anulación']), $vale
        ));

        DB::table('usuarios')->insert(['id' => 5, 'nombre' => 'Otro técnico', 'rol_id' => 1, 'estado' => 1]);
        $this->request('/vales-combustible/101/consumo/verificar', [], 5);
        $verificado = $servicio->revisar(101, 5);
        self::assertSame('VERIFICADO', $verificado->consumo_verificacion);
        self::assertEquals(5, $verificado->consumo_revisado_por);
        self::assertNotNull($verificado->consumo_revisado_en);
        self::assertSame($vale->numero_vale, $verificado->numero_vale);
    }

    public function test_consulta_anterior_redirige_con_filtros_y_total(): void
    {
        $this->valesParaPantalla();
        $request = $this->request('/vales-combustible', [
            'combustible' => 'gasolina', 'estado' => 'REPORTADO', 'buscar' => 'FACT-102',
            'anio' => 2026, 'por_pagina' => 50,
        ], 1, 'GET');
        $destino = (new ValeCombustibleController)->index($request)->getTargetUrl();
        self::assertSame(route('cargas-conductores.index'), strtok($destino, '?'));
        parse_str(parse_url($destino, PHP_URL_QUERY), $filtros);
        self::assertSame('GAMS-GAS', $filtros['combustible']);
        self::assertSame('REPORTADO', $filtros['estado_vale']);
        $listado = $this->listado($filtros)->getData();
        self::assertSame([102], $listado['vales']->pluck('id')->all());
        self::assertSame(30, $listado['vales']->perPage());
        self::assertSame(35.0, (float) $listado['totalFiltrado']);
        self::assertSame([103], $this->listado(['buscar' => 'gams-die-2026-000103'])->getData()['vales']->pluck('id')->all());
        self::assertSame([103], $this->listado(['buscar' => '222BBB'])->getData()['vales']->pluck('id')->all());
    }

    public function test_detalles_separan_emision_y_consumo_segun_el_rol(): void
    {
        $this->valesParaPantalla();
        DB::table('roles')->insert(['id' => 3, 'nombre' => 'DIRECTOR_ADMINISTRATIVO', 'estado' => true]);
        DB::table('usuarios')->insert(['id' => 4, 'nombre' => 'Director', 'rol_id' => 3, 'estado' => true]);
        DB::table('vales_proyectados')->where('id', 102)->update(['consumo_reportado_por' => 2, 'comprobante_consumo' => 'factura.jpg']);
        DB::table('auditorias')->insert(['tabla' => 'vales_combustible', 'registro_id' => 102, 'accion' => 'ENVIAR CONSUMO', 'usuario_id' => 2]);
        Illuminate\Support\Facades\View::share('errors', new Illuminate\Support\ViewErrorBag);

        $vale = ValeCombustible::findOrFail(102);
        $consulta = ['estado_vale' => 'REPORTADO', 'por_pagina' => 50];
        $controller = new ValeCombustibleController;
        foreach ([1, 4] as $usuario) {
            $filtrosSolicitudes = ['estado' => 'ATENDIDA', 'conductor_id' => 1, 'por_pagina' => 30, 'page' => 2];
            $url = route('solicitudes-vales.vale', ['valeCombustible' => $vale, ...$filtrosSolicitudes]);
            $emision = $this->request($url, [], $usuario, 'GET');
            $rutas = $this->app['router']->getRoutes();
            $rutaEmision = $rutas->match($emision);
            $emision->setRouteResolver(fn () => $rutaEmision);
            self::assertSame('solicitudes-vales.vale', $rutaEmision->getName());
            $menu = collect(config('adminlte.menu'))->pluck('submenu')->filter()->flatten(1)->keyBy('route');
            $activo = new \JeroenNoten\LaravelAdminLte\Menu\ActiveChecker;
            self::assertTrue($activo->isActive($menu['solicitudes-vales.index']));
            self::assertFalse($activo->isActive($menu['cargas-conductores.index']));
            $html = $controller->showDesdeSolicitudes($vale)->render();
            self::assertStringContainsString(e(route('solicitudes-vales.index', $filtrosSolicitudes)), $html);
            self::assertStringContainsString('GAMS_GAS-000102', $html);
            self::assertStringNotContainsString('FACT-102', $html);
            self::assertStringNotContainsString(route('vales-combustible.consumo.verificar', $vale), $html);
            self::assertStringNotContainsString(route('cargas-conductores.edit', $vale), $html);
            self::assertSame(1, substr_count($html, route('vales-combustible.imprimir', $vale)));
            self::assertStringNotContainsString(route('vales-combustible.completar.formulario', $vale), $html);

            $cargas = new CargaConductorController;
            $peticion = $this->request('/cargas-conductores/102', ['consulta' => $consulta], $usuario, 'GET');
            self::assertSame('cargas-conductores.show', $rutas->match($peticion)->getName());
            self::assertTrue($activo->isActive($menu['cargas-conductores.index']));
            self::assertFalse($activo->isActive($menu['solicitudes-vales.index']));
            $consumo = $cargas->show($peticion, $vale)->render();
            self::assertStringContainsString('FACT-102', $consumo);
            self::assertStringContainsString('Consumo registrado', $consumo);
            self::assertStringContainsString(route('cargas-conductores.comprobante', $vale), $consumo);
            self::assertStringContainsString(e(route('cargas-conductores.index', $consulta)), $consumo);
            self::assertStringNotContainsString(route('vales-combustible.imprimir', $vale), $consumo);
            self::assertStringNotContainsString(route('vales-combustible.consumo.observar', $vale), $consumo);
            self::assertStringNotContainsString('Observar consumo', $consumo);
            if ($usuario === 1) {
                self::assertStringContainsString(route('vales-combustible.anular', $vale), $consumo);
                self::assertStringContainsString('confirmar_sin_carga', $consumo);
                self::assertStringContainsString(route('vales-combustible.consumo.verificar', $vale), $consumo);
                self::assertStringContainsString(route('cargas-conductores.edit', $vale), $consumo);
                self::assertStringNotContainsString(route('vales-combustible.anular', $vale), $html);
            } else {
                self::assertStringNotContainsString(route('vales-combustible.anular', $vale), $consumo);
                self::assertStringNotContainsString(route('vales-combustible.consumo.verificar', $vale), $consumo);
                self::assertStringNotContainsString(route('vales-combustible.anular', $vale), $html);
                self::assertStringNotContainsString(route('cargas-conductores.edit', $vale), $consumo);
            }
            $sinReporte = $cargas->show($peticion, ValeCombustible::findOrFail(101))->render();
            self::assertStringContainsString('Este vale todavía no tiene consumo registrado.', $sinReporte);
            if ($usuario === 1) {
                self::assertStringContainsString('Registrar carga por excepción', $sinReporte);
                self::assertStringContainsString('Anular vale', $sinReporte);
            } else {
                self::assertStringNotContainsString('Registrar carga por excepción', $sinReporte);
                self::assertStringNotContainsString('Anular vale', $sinReporte);
            }
        }

        $rutas = $this->app['router']->getRoutes();
        foreach ([
            'cargas-conductores.index', 'vales-combustible.show', 'vales-combustible.imprimir',
            'vales-combustible.edit', 'vales-combustible.completar.formulario', 'vales-combustible.completar',
            'vales-combustible.anular', 'vales-combustible.consumo.verificar', 'cargas-conductores.excepcion',
        ] as $nombre) {
            $ruta = $rutas->getByName($nombre);
            $regla = collect($ruta->gatherMiddleware())->first(fn ($m) => str_starts_with($m, 'rol:'));
            self::assertNotNull($regla);
            $roles = explode(',', substr($regla, 4));
            $middleware = new App\Http\Middleware\RolPermitido;
            $siguiente = fn () => response('Permitido');
            $request = $this->request('/cargas-conductores', [], 1, 'GET');
            self::assertSame(200, $middleware->handle($request, $siguiente, ...$roles)->getStatusCode());
            $request = $this->request('/cargas-conductores', [], 4, 'GET');
            if (in_array($nombre, ['cargas-conductores.index', 'vales-combustible.show', 'vales-combustible.imprimir'], true)) {
                self::assertSame(200, $middleware->handle($request, $siguiente, ...$roles)->getStatusCode());
            } else {
                $this->bloqueado(fn () => $middleware->handle($request, $siguiente, ...$roles));
            }
        }
    }
}
