<?php

require_once __DIR__.'/../vendor/autoload.php';

use App\Http\Controllers\EntregaPoliciaController;
use App\Http\Controllers\LoteValeController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\SolicitudValeController;
use App\Http\Controllers\ValeCombustibleController;
use App\Models\EntregaPolicia;
use App\Models\NumeracionVale;
use App\Models\SolicitudVale;
use App\Models\Usuario;
use App\Models\ValeCombustible;
use App\Services\SolicitudValeService;
use App\Services\RevisionConsumoVale;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\TestCase;

final class PostgresEmisionValesTest extends TestCase
{
    public function test_emision_gams_y_entrega_policial_generan_ids_y_conservan_correlativos(): void
    {
        $url = getenv('SIGECOM_TEST_PG_URL') ?: '';
        if (!preg_match('~\Apgsql://sigecom_audit@127\.0\.0\.1:([0-9]{5})/(sigecom_(?:fresh|upgrade))\z~', $url, $destino)
            || (int) $destino[1] === 5432) {
            self::markTestSkipped('Se requiere una instancia local aislada y una URL SIGECOM_TEST_PG_URL de auditoría.');
        }

        $app = require __DIR__.'/../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();
        config([
            'database.default' => 'emision_audit',
            'database.connections.emision_audit' => ['driver' => 'pgsql', 'url' => $url, 'prefix' => ''],
            'database.connections.emision_audit_competidor' => ['driver' => 'pgsql', 'url' => $url, 'prefix' => ''],
            'session.driver' => 'array',
            'cache.default' => 'array',
            'mail.default' => 'array',
        ]);

        $servidor = DB::selectOne("select current_database() as base, current_user as usuario, inet_server_port() as puerto,
            extract(year from current_timestamp at time zone 'America/La_Paz')::int as anio");
        self::assertSame($destino[2], $servidor->base);
        self::assertSame('sigecom_audit', $servidor->usuario);
        self::assertSame((int) $destino[1], $servidor->puerto);
        self::assertNull(DB::selectOne("select to_regclass('public.vales_combustible') as vista")->vista);
        self::assertFalse(Schema::hasTable('public.series_vales'));
        self::assertFalse(Schema::hasTable('public.lotes_vales_series_legacy'));
        self::assertFalse(Schema::hasColumn('public.vales_emision', 'serie_vale_id'));
        self::assertFalse(Schema::hasColumn('public.vales_emision', 'documento_respaldo'));
        self::assertTrue(Schema::hasColumn('public.vales_emision', 'serie_correlativa_id'));
        self::assertTrue(Schema::hasColumn('public.lotes_vales', 'serie_correlativa_id'));

        $anio = $servidor->anio;
        $hoy = CarbonImmutable::create($anio, 7, 1, 12, 0, 0, 'America/La_Paz')->next(Carbon::MONDAY)->setTime(12, 0);
        $fecha = $hoy->toDateString();
        Carbon::setTestNow($hoy);
        CarbonImmutable::setTestNow($hoy);
        DB::beginTransaction();

        try {
            $tecnicoRol = $this->insertar('roles', ['nombre' => 'TECNICO_I']);
            $conductorRol = $this->insertar('roles', ['nombre' => 'CONDUCTOR']);
            $tecnico = $this->insertar('usuarios', ['nombre' => 'Tecnico', 'correo' => 'tecnico@audit.example', 'contrasena' => 'fixture', 'rol_id' => $tecnicoRol]);
            $usuario = $this->insertar('usuarios', ['nombre' => 'Conductor', 'correo' => 'conductor@audit.example', 'contrasena' => 'fixture', 'rol_id' => $conductorRol]);
            $unidad = $this->insertar('unidades', ['nombre' => 'Unidad de prueba', 'sigla' => 'AUD']);
            $fuente = $this->insertar('fuentes_financiamiento', ['codigo' => '20', 'nombre' => 'Fuente de prueba']);
            $organismo = $this->insertar('organismos_financiadores', ['codigo' => '210', 'nombre' => 'Organismo de prueba']);
            $apertura = $this->insertar('aperturas_programaticas', ['codigo' => '001', 'fuente_financiamiento_id' => $fuente, 'organismo_financiador_id' => $organismo]);
            $vehiculo = $this->insertar('vehiculos', ['codigo' => 'AUD-1', 'placa' => 'AUD123', 'unidad_id' => $unidad, 'apertura_programatica_id' => $apertura, 'capacidad_tanque_litros' => '80.50']);
            $conductor = $this->insertar('conductores', [
                'usuario_id' => $usuario, 'ci' => '12345678', 'cargo' => 'Chofer', 'categoria_licencia' => 'C',
            ]);
            $autorizacion = $this->insertar('conductor_vehiculo', ['conductor_id' => $conductor, 'vehiculo_id' => $vehiculo, 'desde' => $hoy->subDay(), 'autorizado_por' => $tecnico]);
            $gasolina = $this->insertar('tipos_combustible', ['nombre' => 'GASOLINA']);
            $diesel = $this->insertar('tipos_combustible', ['nombre' => 'DIÉSEL']);
            $this->insertar('precios_combustible', [
                'tipo_combustible_id' => $gasolina, 'usuario_id' => $tecnico,
                'fecha_inicio' => $fecha, 'fecha_fin' => $fecha, 'precio_unitario' => '4.0000', 'estado' => 'ACTIVO',
            ]);
            $estacion = $this->insertar('estaciones_servicio', ['nombre' => 'Estacion de prueba']);
            DB::table('tipos_serie_correlativa')->insert([
                ['codigo_serie' => 'GAMS-GAS', 'institucion' => 'GAMS', 'tipo_combustible_id' => $gasolina],
                ['codigo_serie' => 'GAMS-DIE', 'institucion' => 'GAMS', 'tipo_combustible_id' => $diesel],
                ['codigo_serie' => 'POL-GAS', 'institucion' => 'POLICIA', 'tipo_combustible_id' => $gasolina],
            ]);
            $series = ['anio' => $anio, 'ultimo_numero' => 0, 'numero_inicial' => 1, 'relleno' => 6];
            $gams = $this->insertar('series_correlativas', $series + ['codigo_serie' => 'GAMS-GAS']);
            $gamsDiesel = $this->insertar('series_correlativas', $series + ['codigo_serie' => 'GAMS-DIE']);
            $policia = $this->insertar('series_correlativas', $series + ['codigo_serie' => 'POL-GAS']);
            $periodo = $this->insertar('periodos', ['anio' => $anio, 'mes' => $hoy->month, 'fecha_inicio' => $hoy->startOfMonth(), 'fecha_fin' => $hoy->endOfMonth()]);
            $maximoAnterior = (int) DB::table('vales_emision')->max('id');

            $solicitudes = app(SolicitudValeController::class);
            $servicio = app(SolicitudValeService::class);
            $solicitudes->store($this->peticion($usuario, ['autorizacion_id' => $autorizacion, 'tipo_combustible_id' => $gasolina, 'kilometraje' => '12345']), $servicio);
            $solicitud = SolicitudVale::where('autorizacion_id', $autorizacion)->firstOrFail();
            self::assertSame($gasolina, $solicitud->tipo_combustible_id);
            $this->rechaza('23505', fn () => DB::table('solicitudes_vales')->insert([
                'autorizacion_id' => $autorizacion, 'motivo' => 'Duplicada', 'created_at' => $hoy,
                'tipo_combustible_id' => $gasolina,
            ]));
            $this->rechaza('23514', fn () => DB::table('solicitudes_vales')->where('id', $solicitud->id)
                ->update(['estado' => 'ATENDIDA']));
            $this->rechaza('23505', fn () => $this->insertar('vehiculos', [
                'codigo' => 'AUD-DUP', 'placa' => ' aud123 ', 'unidad_id' => $unidad,
                'capacidad_tanque_litros' => 80,
            ]));
            $segundoVehiculo = $this->insertar('vehiculos', [
                'codigo' => 'AUD-2', 'placa' => 'AUD124', 'unidad_id' => $unidad,
                'capacidad_tanque_litros' => 80,
            ]);
            $this->rechaza('23P01', fn () => $this->insertar('conductor_vehiculo', [
                'conductor_id' => $conductor, 'vehiculo_id' => $segundoVehiculo,
                'desde' => $hoy, 'hasta' => $hoy->addDay(), 'autorizado_por' => $tecnico,
            ]));
            $this->rechaza('23514', fn () => $this->insertar('partes_diarios', [
                'vehiculo_id' => $vehiculo, 'fecha' => $fecha, 'presentado' => true,
                'odometro_funciona' => true, 'km_inicial' => 100, 'km_final' => 99,
            ]));
            $this->insertar('partes_diarios', [
                'vehiculo_id' => $vehiculo, 'fecha' => $fecha, 'presentado' => true,
                'odometro_funciona' => true, 'realizo_actividad' => true, 'km_inicial' => 100, 'km_final' => 120,
            ]);
            $seguimiento = app(\App\Http\Controllers\SeguimientoParteController::class);
            $filtrosParte = ['vehiculo_id' => $vehiculo, 'fecha_seguimiento' => $fecha];
            $filasParte = $seguimiento->index($this->peticion($tecnico, $filtrosParte))->getData()['filas'];
            self::assertSame('ENTREGADO', $filasParte->first()->estado_parte);
            self::assertStringStartsWith('%PDF-', $seguimiento->pdf($this->peticion($tecnico, $filtrosParte))->getContent());
            $excelParte = $seguimiento->excel($this->peticion($tecnico, $filtrosParte));
            ob_start();
            try {
                ($excelParte->getCallback())();
                self::assertStringStartsWith("PK\x03\x04", ob_get_contents());
            } finally {
                ob_end_clean();
            }
            $this->rechaza('23503', fn () => DB::table('notifications')->insert([
                'id' => (string) Str::uuid(), 'type' => 'Prueba', 'notifiable_type' => Usuario::class,
                'notifiable_id' => 99999999, 'data' => '{}',
            ]));
            $solicitudes->revisar($this->peticion($tecnico, ['decision' => 'APROBADA']), $solicitud, $servicio);
            self::assertSame('APROBADA', $solicitud->fresh()->estado);

            $emision = [
                'solicitud_id' => $solicitud->id, 'fecha' => $fecha, 'tipo_combustible_id' => $gasolina,
                'estacion_servicio_id' => $estacion, 'vehiculo_id' => $vehiculo,
                'detalle_asignacion' => 'Trabajo municipal', 'kilometraje' => '12345',
            ];
            $vales = app(ValeCombustibleController::class);
            try {
                $vales->store($this->peticion($tecnico, array_diff_key($emision, ['vehiculo_id' => true])));
                self::fail('La emisión GAMS debe requerir un vehículo.');
            } catch (ValidationException $error) {
                self::assertArrayHasKey('vehiculo_id', $error->errors());
            }
            $simularFallo = true;
            Event::listen('eloquent.created: '.ValeCombustible::class, static function () use (&$simularFallo) {
                if ($simularFallo) {
                    throw new RuntimeException('Fallo de prueba después de insertar el vale');
                }
            });
            try {
                $vales->store($this->peticion($tecnico, $emision));
                self::fail('La emisión debía revertirse.');
            } catch (RuntimeException $error) {
                self::assertSame('Fallo de prueba después de insertar el vale', $error->getMessage());
            } finally {
                $simularFallo = false;
            }
            self::assertSame(0, DB::table('series_correlativas')->where('id', $gams)->value('ultimo_numero'));
            self::assertFalse(DB::table('vales_emision')->where('serie_correlativa_id', $gams)->exists());
            self::assertSame('APROBADA', $solicitud->fresh()->estado);
            self::assertNull($solicitud->fresh()->vale_id);

            $vales->store($this->peticion($tecnico, $emision));
            $solicitud->refresh();
            $vale = $solicitud->vale;
            self::assertSame('ATENDIDA', $solicitud->estado);
            self::assertGreaterThan($maximoAnterior, $vale->id);
            self::assertSame(1, $vale->numero_vale);
            self::assertSame(1, DB::table('series_correlativas')->where('id', $gams)->value('ultimo_numero'));
            $filaMunicipal = DB::table('vales_emision')->find($vale->id);
            self::assertSame($fecha, $filaMunicipal->fecha);
            self::assertSame($anio, $filaMunicipal->anio);
            self::assertSame($vehiculo, $filaMunicipal->vehiculo_id);
            $bloqueoCompetidor = DB::connection('emision_audit_competidor')->selectOne(
                'SELECT pg_try_advisory_xact_lock(hashtext(?), ?) AS adquirido',
                ['sigecom_series_correlativas_anio', $anio],
            );
            self::assertFalse($bloqueoCompetidor->adquirido);

            $revision = app(RevisionConsumoVale::class);
            $this->rechaza('23P01', fn () => DB::table('precios_combustible')->insert([
                'tipo_combustible_id' => $gasolina, 'precio_unitario' => '99.0000',
                'fecha_inicio' => $hoy->subDay()->toDateString(),
            ]));
            $factura = ['numero_factura' => 'AUD-001', 'cantidad_litros' => '12.3456789012345', 'precio_unitario' => '99.0000', 'fecha_carga' => $fecha];
            $revision->enviar($vale->id, $factura);
            self::assertSame('4.0000', $vale->fresh()->precio_unitario);
            self::assertSame('PENDIENTE', $vale->fresh()->consumo_verificacion);
            $filtros = [
                'ambito' => 'gams', 'periodicidad' => 'mensual', 'verificacion' => 'PENDIENTE',
                'mes' => $hoy->month, 'anio' => $anio, 'vehiculo_id' => $vehiculo,
                'tipo_combustible_id' => $gasolina,
            ];
            $reportes = app(ReporteController::class);
            self::assertFalse($reportes->vehiculoIndividual($this->peticion($tecnico, $filtros))->getData()['vales']->contains('id', $vale->id));
            foreach (['consumoPdf', 'vehiculosPdf', 'vehiculoIndividualPdf', 'aperturasPdf',
                'consumoExcel', 'vehiculosExcel', 'vehiculoIndividualExcel', 'aperturasExcel'] as $metodo) {
                $respuesta = $reportes->$metodo($this->peticion($tecnico, $filtros));
                if (str_ends_with($metodo, 'Pdf')) {
                    self::assertStringStartsWith('%PDF-', $respuesta->getContent(), $metodo);
                    continue;
                }

                $archivo = $respuesta->getFile()->getPathname();
                try {
                    $libro = \PhpOffice\PhpSpreadsheet\IOFactory::load($archivo);
                    self::assertGreaterThan(1, $libro->getSheet(0)->getHighestDataRow(), $metodo);
                    $libro->disconnectWorksheets();
                } finally {
                    unlink($archivo);
                }
            }
            $revision->revisar($vale->id, $tecnico, 'Verificar los datos de la factura');
            self::assertSame('OBSERVADO', $vale->fresh()->consumo_verificacion);
            $revision->enviar($vale->id, array_replace($factura, ['numero_factura' => 'AUD-002', 'total_factura' => '51.00']));
            $correccion = [
                'numero_factura' => 'AUD-003', 'cantidad_litros' => $factura['cantidad_litros'], 'fecha_carga' => $fecha,
                'motivo_correccion' => 'Corrección de factura', 'version_carga' => $vale->fresh()->versionCarga(),
            ];
            try {
                $revision->corregirCarga($vale->id, $correccion + ['precio_unitario' => '99.00']);
                self::fail('El precio enviado manualmente debe rechazarse.');
            } catch (ValidationException $error) {
                self::assertArrayHasKey('precio_unitario', $error->errors());
            }
            $revision->corregirCarga($vale->id, $correccion);
            self::assertSame($factura['cantidad_litros'], $vale->fresh()->cantidad_litros);
            self::assertSame('4.0000', $vale->fresh()->precio_unitario);
            self::assertSame('49.38', $vale->fresh()->total);
            self::assertSame('51.00', $vale->fresh()->total_factura);

            $correccion['cantidad_litros'] = '10';
            $correccion['version_carga'] = $vale->fresh()->versionCarga();
            $revision->corregirCarga($vale->id, $correccion);
            self::assertSame('4.0000', $vale->fresh()->precio_unitario);
            self::assertSame('40.00', $vale->fresh()->total);

            $fechaCorregida = $hoy->addDay()->toDateString();
            Carbon::setTestNow($hoy->addDay());
            CarbonImmutable::setTestNow($hoy->addDay());
            $correccion['fecha_carga'] = $fechaCorregida;
            $correccion['motivo_correccion'] = 'Rectificación de la fecha de carga';
            $correccion['version_carga'] = $vale->fresh()->versionCarga();
            try {
                $revision->corregirCarga($vale->id, $correccion);
                self::fail('La fecha corregida requiere una tarifa histórica.');
            } catch (ValidationException $error) {
                self::assertArrayHasKey('fecha_carga', $error->errors());
            }
            self::assertSame($fecha, $vale->fresh()->fecha_carga->toDateString());
            self::assertSame('40.00', $vale->fresh()->total);
            \App\Models\PrecioCombustible::registrar(['tipo_combustible_id' => $gasolina, 'precio_unitario' => '5.0000', 'fecha_inicio' => $fechaCorregida, 'usuario_id' => $tecnico]);
            $revision->corregirCarga($vale->id, $correccion);
            self::assertSame('5.0000', $vale->fresh()->precio_unitario);
            self::assertSame('50.00', $vale->fresh()->total);
            self::assertSame('PENDIENTE', $vale->fresh()->consumo_verificacion);
            $auditoria = \App\Models\Auditoria::where('accion', 'CORREGIR CARGA')->where('registro_id', $vale->id)->latest('id')->firstOrFail();
            self::assertSame($tecnico, $auditoria->usuario_id);
            self::assertNotNull($auditoria->created_at);
            self::assertStringContainsString($correccion['motivo_correccion'], $auditoria->descripcion);
            self::assertSame('40.00', $auditoria->datos_anteriores['total']);
            self::assertSame('50.00', $auditoria->datos_nuevos['total']);
            $revision->revisar($vale->id, $tecnico);
            self::assertSame('COMPLETADO', DB::table('vales_emision')->where('id', $vale->id)->value('estado'));
            self::assertSame('AUD-003', DB::table('consumos_vale')->where('vale_id', $vale->id)->value('numero_factura'));
            $verificados = array_replace($filtros, ['verificacion' => 'VERIFICADO']);
            self::assertSame('50.00', $reportes->vehiculoIndividual($this->peticion($tecnico, $verificados))->getData()['totalMonto']);
            Carbon::setTestNow($hoy);
            CarbonImmutable::setTestNow($hoy);

            app(LoteValeController::class)->store($this->peticion($tecnico, ['periodo_id' => $periodo, 'cantidad_vales' => 3, 'fecha_recepcion' => $fecha]));
            $lote = DB::table('lotes_vales')->where('serie_correlativa_id', $policia)->first();
            $this->rechaza('23P01', fn () => DB::table('lotes_vales')->insert([
                'numero_inicial' => $lote->numero_final, 'numero_final' => $lote->numero_final,
                'fecha_recepcion' => $fecha, 'periodo_id' => $periodo, 'serie_correlativa_id' => $policia,
            ]));
            $datos = [
                'lote_vale_id' => $lote->id, 'contrato' => 'AUDITORIA', 'recibido_por' => 'Agente de prueba',
                'solicitud_token' => (string) Str::uuid(),
            ];
            $entregas = app(EntregaPoliciaController::class);
            $simularFalloEntrega = true;
            Event::listen('eloquent.created: '.EntregaPolicia::class, static function () use (&$simularFalloEntrega) {
                if ($simularFalloEntrega) {
                    throw new RuntimeException('Fallo de prueba después de insertar la entrega');
                }
            });
            try {
                $entregas->store($this->peticion($tecnico, $datos));
                self::fail('La entrega debía revertirse.');
            } catch (RuntimeException $error) {
                self::assertSame('Fallo de prueba después de insertar la entrega', $error->getMessage());
            } finally {
                $simularFalloEntrega = false;
            }
            self::assertFalse(DB::table('entregas_policia')->where('lote_vale_id', $lote->id)->exists());
            self::assertSame(3, DB::table('series_correlativas')->where('id', $policia)->value('ultimo_numero'));

            $entregas->store($this->peticion($tecnico, $datos + [
                'fecha_entrega' => '2000-01-01', 'usuario_id' => 0,
                'apertura_programatica_id' => $apertura, 'dependencia' => 'INYECCION',
                'cantidad_gasolina' => 0, 'cantidad_diesel' => 3,
            ]));
            $entrega = DB::table('entregas_policia')->where('lote_vale_id', $lote->id)->first();
            self::assertNotNull($entrega);
            $this->rechaza('23514', fn () => DB::table('lotes_vales')->where('id', $lote->id)
                ->update(['numero_final' => $lote->numero_final + 1]));
            self::assertSame($fecha, $entrega->fecha_entrega);
            self::assertSame($tecnico, $entrega->usuario_id);
            self::assertSame('POLICIA', $entrega->dependencia);
            $emitidos = ValeCombustible::where('entrega_policia_id', $entrega->id)->orderBy('numero_vale')->get();
            self::assertSame([1, 2, 3], $emitidos->pluck('numero_vale')->all());
            self::assertSame([$policia, $policia, $policia], $emitidos->pluck('serie_correlativa_id')->all());
            self::assertSame(4, $emitidos->pluck('id')->push($vale->id)->unique()->count());
            self::assertSame(3, DB::table('series_correlativas')->where('id', $policia)->value('ultimo_numero'));

            $entregas->store($this->peticion($tecnico, $datos));
            try {
                $entregas->store($this->peticion($tecnico, array_replace($datos, ['solicitud_token' => (string) Str::uuid()])));
                self::fail('El lote ya había sido entregado.');
            } catch (ValidationException $error) {
                self::assertArrayHasKey('lote_vale_id', $error->errors());
            }
            self::assertSame(1, DB::table('entregas_policia')->where('lote_vale_id', $lote->id)->count());
            self::assertSame(3, DB::table('vales_emision')->where('entrega_policia_id', $entrega->id)->count());
            $emisionesPoliciales = DB::table('vales_emision')->where('entrega_policia_id', $entrega->id)->get();
            self::assertSame([$fecha], $emisionesPoliciales->pluck('fecha')->unique()->all());
            self::assertSame([$anio], $emisionesPoliciales->pluck('anio')->unique()->all());
            self::assertSame([null], $emisionesPoliciales->pluck('vehiculo_id')->unique()->all());
            self::assertSame([null], $emisionesPoliciales->pluck('apertura_programatica_id')->unique()->all());
            self::assertSame([$tecnico], $emisionesPoliciales->pluck('usuario_id')->unique()->all());
            self::assertSame($apertura, DB::table('vales_emision')->where('id', $vale->id)->value('apertura_programatica_id'));
            self::assertSame(3, DB::table('series_correlativas')->where('id', $policia)->value('ultimo_numero'));

            try {
                DB::transaction(fn () => DB::table('vales_emision')->where('id', $vale->id)->update(['apertura_programatica_id' => null]));
                self::fail('Un vale GAMS debe conservar una apertura programática.');
            } catch (QueryException $error) {
                self::assertSame('23514', $error->getCode());
                self::assertStringContainsString('vales_apertura_obligatoria_sin_entrega_policial', $error->errorInfo[2]);
            }

            $valePolicial = $emitidos->first();
            $valePolicial->update(['estado' => 'UTILIZADO']);
            DB::table('consumos_vale')->insert([
                'vale_id' => $valePolicial->id, 'fecha_carga' => $fecha,
                'cantidad_litros' => 5, 'precio_unitario' => 4,
            ]);
            $filtrosPolicia = [
                'ambito' => 'policia', 'periodicidad' => 'mensual',
                'mes' => $hoy->month, 'anio' => $anio,
            ];
            $reportePolicial = $reportes->porApertura($this->peticion($tecnico, $filtrosPolicia))->getData();
            self::assertSame(1, $reportePolicial['totalVales']);
            self::assertSame('20.00', $reportePolicial['totalMonto']);
            self::assertSame('No registrado', $reportePolicial['reporte']->first()->apertura);
            self::assertSame('POLICÍA', $reportePolicial['reporte']->first()->institucion);

            $sinSerie = [
                'numero_vale' => 99, 'apertura_programatica_id' => $apertura,
                'usuario_id' => $tecnico, 'fecha' => $fecha, 'anio' => $anio,
                'estado' => 'EMITIDO',
            ];
            try {
                ValeCombustible::create($sinSerie + ['tipo_combustible_id' => $gasolina]);
                self::fail('El modelo debe rechazar la emisión sin serie.');
            } catch (ValidationException $error) {
                self::assertArrayHasKey('serie_correlativa_id', $error->errors());
            }

            // La protección adicional pertenece a la migración opcional de retiro del combustible manual.
            $retiroManualAplicado = !Schema::hasTable('public.vales_combustible_tipo_manual');
            if ($retiroManualAplicado) {
                foreach ([$sinSerie, $sinSerie + ['serie_correlativa_id' => $policia]] as $emisionInvalida) {
                    try {
                        DB::transaction(fn () => DB::table('vales_emision')->insert($emisionInvalida));
                        self::fail('PostgreSQL debe rechazar una emisión sin serie autorizada.');
                    } catch (QueryException $error) {
                        self::assertSame('23514', $error->getCode());
                        self::assertStringContainsString('requiere una serie efectiva autorizada', $error->errorInfo[2]);
                    }
                }
            }
            self::assertSame($gasolina, $valePolicial->fresh()->tipo_combustible_id);

            $anulable = DB::transaction(function () use ($anio, $apertura, $tecnico, $fecha): ValeCombustible {
                $serie = NumeracionVale::bloquear($anio, 'GAMS-GAS');
                $numero = $serie->ultimo_numero + 1;
                NumeracionVale::avanzar($serie, $numero);

                return ValeCombustible::create([
                    'numero_vale' => $numero, 'serie_correlativa_id' => $serie->id,
                    'apertura_programatica_id' => $apertura, 'usuario_id' => $tecnico,
                    'fecha' => $fecha, 'anio' => $anio, 'estado' => 'EMITIDO',
                ]);
            });
            self::assertGreaterThan($emitidos->max('id'), $anulable->id);
            self::assertSame($gasolina, $anulable->tipo_combustible_id);
            try {
                $anulable->forceFill(['estado' => 'COMPLETADO', 'consumo_revisado_por' => 99999999])->save();
                self::fail('La referencia inválida del consumo debía revertir el cambio de emisión.');
            } catch (QueryException $error) {
                self::assertSame('23503', $error->getCode());
            }
            $anulable->refresh();
            self::assertSame('EMITIDO', $anulable->estado);
            self::assertFalse(DB::table('consumos_vale')->where('vale_id', $anulable->id)->exists());
            DB::table('consumos_vale')->insert(['vale_id' => $anulable->id, 'cantidad_litros' => 2, 'precio_unitario' => 4]);
            $vales->anular($this->peticion($tecnico, ['motivo_anulacion' => 'Anulación de prueba']), $anulable->fresh());
            self::assertSame('ANULADO', $anulable->fresh()->estado);
            self::assertSame(2, $anulable->fresh()->numero_vale);
            self::assertSame('8.00', $anulable->fresh()->total);
            try {
                DB::transaction(fn () => DB::table('vales_emision')->where('id', $anulable->id)->delete());
                self::fail('La clave foránea debe impedir el borrado físico cuando existe consumo.');
            } catch (QueryException $error) {
                self::assertSame('23503', $error->getCode());
                self::assertStringContainsString('consumos_vale_vale_id_fkey', $error->errorInfo[2]);
            }
            self::assertSame('8.00', $anulable->fresh()->total);

            foreach (['cantidad_litros', 'precio_unitario'] as $campo) {
                try {
                    DB::transaction(fn () => DB::table('consumos_vale')->where('vale_id', $anulable->id)->update([$campo => 0]));
                    self::fail("$campo debe ser positivo.");
                } catch (QueryException $error) {
                    self::assertSame('23514', $error->getCode());
                }
            }
            try {
                DB::transaction(fn () => DB::table('vales_emision')->insert([
                    'numero_vale' => 2, 'serie_correlativa_id' => $gams,
                    'apertura_programatica_id' => $apertura, 'usuario_id' => $tecnico,
                    'fecha' => $fecha, 'anio' => $anio, 'vehiculo_id' => $vehiculo,
                ]));
                self::fail('El número anulado seguía reservado y no debía reutilizarse.');
            } catch (QueryException $error) {
                self::assertSame('23514', $error->getCode());
            }
            self::assertSame(2, DB::table('series_correlativas')->where('id', $gams)->value('ultimo_numero'));

            $columnasObligatorias = DB::table('information_schema.columns')
                ->where('table_schema', 'public')->where('table_name', 'vales_emision')
                ->whereIn('column_name', ['fecha', 'anio', 'serie_efectiva_id'])
                ->where('is_nullable', 'NO')->orderBy('column_name')->pluck('column_name')->all();
            $esperadas = $retiroManualAplicado ? ['anio', 'fecha', 'serie_efectiva_id'] : ['anio', 'fecha'];
            self::assertSame($esperadas, $columnasObligatorias);

            $serie = NumeracionVale::bloquear($anio, 'GAMS-DIE');
            NumeracionVale::avanzar($serie, 1);
            $valeDiesel = ValeCombustible::create([
                'numero_vale' => 1, 'serie_correlativa_id' => $gamsDiesel,
                'apertura_programatica_id' => $apertura, 'usuario_id' => $tecnico,
                'fecha' => $fecha, 'anio' => $anio, 'estado' => 'EMITIDO',
            ]);
            self::assertSame($diesel, $valeDiesel->fresh()->tipo_combustible_id);

        } finally {
            DB::rollBack();
            DB::disconnect('emision_audit_competidor');
            DB::disconnect('emision_audit');
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
            restore_error_handler();
            restore_exception_handler();
        }
    }

    private function insertar(string $tabla, array $datos): int
    {
        return DB::table($tabla)->insertGetId($datos);
    }

    private function rechaza(string $codigo, callable $operacion): void
    {
        try {
            DB::transaction($operacion);
            self::fail("PostgreSQL debía rechazar la operación con $codigo.");
        } catch (QueryException $error) {
            self::assertSame($codigo, (string) $error->getCode(), $error->getMessage());
        }
    }

    private function peticion(int $usuario, array $datos): Request
    {
        Auth::setUser(Usuario::findOrFail($usuario));
        $request = Request::create('/', 'POST', $datos, [], [], ['HTTP_REFERER' => 'http://localhost/']);
        $request->setUserResolver(fn () => Auth::user());
        $request->setLaravelSession(app('session')->driver());
        app()->instance('request', $request);
        Facade::clearResolvedInstance('request');

        return $request;
    }
}
