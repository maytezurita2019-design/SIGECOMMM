<?php

// La tabla pg_temp solo existe en esta conexión y se revierte al terminar.
require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\ConsumoReporte;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\ReporteOperativoController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

if ((int) DB::connection()->getConfig('port') !== 55438 || DB::connection()->getConfig('host') !== '127.0.0.1') {
    throw new RuntimeException('Ejecute el ensayo en la instancia PostgreSQL aislada (127.0.0.1:55438).');
}
View::share('errors', new \Illuminate\Support\ViewErrorBag);
DB::beginTransaction();
try {
    DB::statement('CREATE TEMP TABLE emisiones_fixture
        (id bigint, fecha date, fecha_carga date, vehiculo_id bigint, tipo_combustible_id bigint,
         apertura_programatica_id bigint, entrega_policia_id bigint, estado text,
         consumo_verificacion text, cantidad_litros numeric(21,13), precio_unitario numeric(12,4), total numeric(14,2))');
    DB::statement("INSERT INTO pg_temp.emisiones_fixture
        (id, fecha, fecha_carga, vehiculo_id, tipo_combustible_id, apertura_programatica_id, entrega_policia_id,
         estado, consumo_verificacion, cantidad_litros, precio_unitario, total)
        VALUES
        (1, '2025-12-31', '2026-01-02', 1, 1, 1, NULL, 'COMPLETADO', 'VERIFICADO', 10.1234567890123, 4, 40.49),
        (2, '2026-01-04', NULL, 2, 2, 2, NULL, 'COMPLETADO', NULL, 20.125, 5, 100.63),
        (3, '2026-01-03', '2026-01-03', 3, 1, 1, 1, 'UTILIZADO', NULL, 8, 4, 32),
        (4, '2026-01-03', NULL, NULL, 1, NULL, 1, 'ENTREGADO', NULL, NULL, NULL, NULL),
        (5, '2026-01-03', '2026-01-03', 1, 1, 1, NULL, 'EMITIDO', 'PENDIENTE', 21, 4, 84),
        (6, '2026-01-03', '2026-01-03', 1, 1, 1, NULL, 'ANULADO', NULL, 30, 4, 120),
        (7, '2026-02-03', NULL, 2, 2, 2, NULL, 'COMPLETADO', NULL, 9, 5, 45),
        (8, '2025-01-03', NULL, 2, 2, 2, NULL, 'COMPLETADO', NULL, 19, 5, 95),
        (9, '2026-01-03', NULL, 1, 1, 1, NULL, 'EMITIDO', 'OBSERVADO', NULL, NULL, NULL),
        (10, '2026-01-03', NULL, 1, 1, 1, NULL, 'EMITIDO', NULL, NULL, NULL, NULL),
        (11, '2026-01-03', NULL, 1, 1, 1, NULL, 'COMPLETADO', NULL, 99, 4, 396),
        (12, '2026-02-10', '2026-02-10', NULL, 1, NULL, 1, 'UTILIZADO', NULL, 3, 4, 12)");
    DB::statement('CREATE TEMP TABLE vales_emision (LIKE public.vales_emision)');
    DB::statement('INSERT INTO pg_temp.vales_emision (id, numero_vale, fecha, vehiculo_id, apertura_programatica_id, usuario_id, entrega_policia_id, estado, anio, serie_correlativa_id, serie_efectiva_id, created_at)
        SELECT id, id, fecha, vehiculo_id, apertura_programatica_id, 1, entrega_policia_id, estado,
               extract(year from fecha),
               CASE WHEN entrega_policia_id IS NULL THEN tipo_combustible_id END,
               CASE WHEN entrega_policia_id IS NULL THEN tipo_combustible_id ELSE 3 END, fecha::timestamp
        FROM pg_temp.emisiones_fixture');
    DB::statement('CREATE TEMP TABLE consumos_vale (LIKE public.consumos_vale)');
    DB::statement("INSERT INTO pg_temp.consumos_vale (vale_id, fecha_carga, consumo_verificacion, cantidad_litros, precio_unitario, consumo_revisado_por, consumo_revisado_en)
        SELECT id, fecha_carga, CASE WHEN id IN (1, 2, 7, 8) THEN 'VERIFICADO' ELSE consumo_verificacion END,
            cantidad_litros, precio_unitario, CASE WHEN id IN (1, 2, 7, 8) THEN 1 END,
            CASE WHEN id IN (1, 2, 7, 8) THEN fecha::timestamp END
        FROM pg_temp.emisiones_fixture WHERE cantidad_litros IS NOT NULL OR consumo_verificacion IS NOT NULL");
    DB::statement('CREATE TEMP TABLE entregas_policia (id bigint, lote_vale_id bigint)');
    DB::statement('INSERT INTO pg_temp.entregas_policia VALUES (1, 1)');
    DB::statement('CREATE TEMP TABLE lotes_vales (id bigint, serie_correlativa_id bigint)');
    DB::statement('INSERT INTO pg_temp.lotes_vales VALUES (1, 3)');
    DB::statement('CREATE TEMP TABLE series_correlativas (id bigint, codigo_serie text, anio integer)');
    DB::statement("INSERT INTO pg_temp.series_correlativas VALUES (1, 'GAMS-GAS', 2026), (2, 'GAMS-DIE', 2026), (3, 'POL-GAS', 2026)");
    DB::statement('CREATE TEMP TABLE tipos_serie_correlativa (codigo_serie text, tipo_combustible_id bigint)');
    DB::statement("INSERT INTO pg_temp.tipos_serie_correlativa VALUES ('GAMS-GAS', 1), ('GAMS-DIE', 2), ('POL-GAS', 1)");
    DB::statement('CREATE TEMP TABLE vehiculos (id bigint, unidad_id bigint, codigo text, estado boolean, placa text)');
    DB::statement("INSERT INTO pg_temp.vehiculos VALUES (1, 2, 'V01', true, 'PL1'), (2, 2, 'V02', true, 'PL2'), (3, 3, 'V03', true, 'PL3')");
    DB::statement('CREATE TEMP TABLE unidades (id bigint, nombre text)');
    DB::statement("INSERT INTO pg_temp.unidades VALUES (1, 'Histórica'), (2, 'Nueva')");
    DB::statement('CREATE TEMP TABLE solicitudes_vales (id bigint, vale_id bigint, unidad_id_snapshot bigint, unidad_nombre_snapshot text)');
    DB::statement("INSERT INTO pg_temp.solicitudes_vales VALUES (1, 1, 1, 'Histórica')");
    DB::statement('CREATE TEMP TABLE aperturas_programaticas (id bigint, codigo text, estado boolean, fuente_financiamiento_id bigint, organismo_financiador_id bigint)');
    DB::statement("INSERT INTO pg_temp.aperturas_programaticas VALUES (1, 'A01-NUEVO', true, 2, 2), (2, 'A02', true, 2, 2)");
    DB::statement('CREATE TEMP TABLE fuentes_financiamiento (id bigint, codigo text)');
    DB::statement("INSERT INTO pg_temp.fuentes_financiamiento VALUES (1, 'F01-NUEVO'), (2, 'F02')");
    DB::statement('CREATE TEMP TABLE organismos_financiadores (id bigint, codigo text)');
    DB::statement("INSERT INTO pg_temp.organismos_financiadores VALUES (1, 'O01-NUEVO'), (2, 'O02')");
    DB::statement('CREATE TEMP TABLE auditorias (id bigint, tabla text, registro_id bigint, accion text, datos_anteriores jsonb, created_at timestamp)');
    DB::statement(<<<'SQL'
        INSERT INTO pg_temp.auditorias VALUES
        (1, 'aperturas_programaticas', 1, 'ACTUALIZAR', '{"codigo":"A01","fuente_financiamiento_id":1,"organismo_financiador_id":1}', '2026-01-10'),
        (2, 'fuentes_financiamiento', 1, 'ACTUALIZAR', '{"codigo":"F01"}', '2026-01-11'),
        (3, 'organismos_financiadores', 1, 'ACTUALIZAR', '{"codigo":"O01"}', '2026-01-12')
        SQL);
    DB::statement('CREATE TEMP TABLE tipos_combustible (id bigint, nombre text)');
    DB::statement("INSERT INTO pg_temp.tipos_combustible VALUES (1, 'GASOLINA'), (2, 'DIÉSEL')");
    DB::statement('CREATE TEMP TABLE partes_diarios (id bigint, vehiculo_id bigint, fecha date, presentado boolean, updated_at timestamp)');
    DB::statement("INSERT INTO pg_temp.partes_diarios VALUES
        (1, 1, '2026-01-31', true, '2026-01-31'), (2, 1, '2026-02-28', false, '2026-02-28')");

    $casos = [
        'enero de 2026' => [[], [1, 2, 3]],
        'GAMS' => [['ambito' => 'gams'], [1, 2]],
        'Policía' => [['ambito' => 'policia'], [3]],
        'gasolina' => [['combustible' => 'gasolina'], [1, 3]],
        'diésel por vehículo y apertura' => [['combustible' => 'diesel', 'vehiculo_id' => 2, 'apertura_programatica_id' => 2], [2]],
        'pendientes de revisión' => [['ambito' => 'gams', 'verificacion' => 'PENDIENTE'], [5, 11]],
        'observado sin litros ni precio' => [['ambito' => 'gams', 'verificacion' => 'OBSERVADO'], [9]],
        'unidad histórica' => [['unidad_id' => 1], [1]],
        'unidad actual' => [['unidad_id' => 2], []],
        'financiamiento histórico' => [['fuente_financiamiento_id' => 1, 'organismo_financiador_id' => 1], [1, 3]],
        'sin registros' => [['mes' => 12], []],
        'febrero' => [['mes' => 2], [7, 12]],
        'otro año' => [['anio' => 2025], [8]],
        'anual' => [['periodicidad' => 'anual'], [1, 2, 3, 7, 12]],
    ];
    foreach ($casos as $nombre => [$filtros, $esperados]) {
        $request = Request::create('/reportes', 'GET', $filtros + ['periodicidad' => 'mensual', 'mes' => 1, 'anio' => 2026]);
        $filas = ConsumoReporte::consulta($request)->with('tipoCombustible')->orderBy('id')->get();
        if ($filas->modelKeys() !== $esperados) {
            throw new RuntimeException("No coinciden los registros para $nombre: ".json_encode($filas->modelKeys()));
        }
        if ($nombre === 'enero de 2026' && (
            ConsumoReporte::sumar($filas, 'cantidad_litros') !== '38.2484567890123'
            || ConsumoReporte::sumar($filas, 'total') !== '173.12'
            || ConsumoReporte::resumenInstitucional($filas)->count() !== 3
        )) {
            throw new RuntimeException(sprintf(
                'Enero: %s litros, %s Bs, %d grupos.',
                ConsumoReporte::sumar($filas, 'cantidad_litros'),
                ConsumoReporte::sumar($filas, 'total'),
                ConsumoReporte::resumenInstitucional($filas)->count()
            ));
        }
        echo "OK $nombre\n";
    }

    $esperado = DB::selectOne("
        SELECT count(*) AS vales, sum(c.cantidad_litros) AS litros,
            sum(round(c.cantidad_litros * c.precio_unitario, 2)) AS monto
        FROM pg_temp.vales_emision e JOIN pg_temp.consumos_vale c ON c.vale_id = e.id
        WHERE c.fecha_carga BETWEEN '2026-01-01' AND '2026-01-31'
          AND c.cantidad_litros > 0
          AND e.entrega_policia_id IS NULL AND e.estado = 'COMPLETADO'
          AND c.consumo_verificacion = 'VERIFICADO'
          AND c.consumo_revisado_por IS NOT NULL AND c.consumo_revisado_en IS NOT NULL");
    $controlador = app(ReporteController::class);
    $peticion = Request::create('/reportes/aperturas', 'GET', [
        'periodicidad' => 'mensual', 'mes' => 1, 'anio' => 2026, 'vehiculo_id' => 1,
    ]);
    $apertura = $controlador->porApertura($peticion)->getData()['reporte']->sole();
    if ([$apertura->apertura, $apertura->fuente, $apertura->organismo, $apertura->unidad] !== ['A01', 'F01', 'O01', 'Histórica']) {
        throw new RuntimeException('El reporte cambió los códigos históricos del vale.');
    }
    $parte = $controlador->porVehiculo($peticion)->getData()['reporte']->sole();
    if ($parte->parte_diario !== 'SÍ' || $parte->unidad !== 'Histórica' || $parte->cantidad_cargas !== 1) {
        throw new RuntimeException('La consolidación no respetó el mes del parte diario.');
    }
    $peticion = Request::create('/reportes', 'GET', ['periodicidad' => 'mensual', 'ambito' => 'policia', 'mes' => 2, 'anio' => 2026]);
    $app->instance('request', $peticion);
    if ($controlador->consumo(clone $peticion)->getData()['totalVales'] !== 1
        || $controlador->porVehiculo($peticion)->getData()['totalVales'] !== 0) {
        throw new RuntimeException('El ámbito policial solo se admite en el reporte general.');
    }

    $operativo = app(ReporteOperativoController::class);
    foreach (['PENDIENTE' => 2, 'OBSERVADO' => 1, 'VERIFICADO' => 3] as $estado => $cantidad) {
        $peticion = Request::create('/reportes/operaciones', 'GET', [
            'tipo' => 'cargas', 'estado' => $estado, 'periodicidad' => 'mensual', 'anio' => 2026, 'mes' => 1,
        ]);
        $filas = $operativo->index($peticion)->getData()['filas'];
        $activas = $filas->reject(fn ($fila) => $fila[6] === 'ANULADO');
        if ($activas->count() !== $cantidad || $filas->contains(fn ($fila) => $fila[7] !== $estado)) {
            throw new RuntimeException("Estado operativo incorrecto para $estado.");
        }
    }
    $peticion = Request::create('/reportes', 'GET', [
        'tipo_reporte' => 'general', 'formato' => 'html', 'periodicidad' => 'mensual',
        'anio' => 2026, 'mes' => 1, 'ambito' => 'gams', 'unidad_id' => 1, 'vehiculo_id' => 1, 'tipo_combustible_id' => 1,
    ]);
    $app->instance('request', $peticion);
    $dashboard = $controlador->index($peticion)->getData()['dashboard'];
    if ($dashboard['totalVales'] !== 1 || $dashboard['totalLitros'] !== '10.1234567890123'
        || $dashboard['pendientes'] !== 0 || $dashboard['entregados'] !== 0) {
        throw new RuntimeException('Los filtros combinados del dashboard no coinciden.');
    }
    echo "OK dashboard, consumo policial sin vehículo y estados operativos\n";

    $filtrosRevision = [
        'ambito' => 'gams', 'periodicidad' => 'mensual', 'anio' => 2026, 'mes' => 1,
        'vehiculo_id' => 1, 'verificacion' => 'OBSERVADO', 'fuente_financiamiento_id' => 1,
    ];
    $peticion = Request::create('/reportes', 'GET', $filtrosRevision + ['tipo_reporte' => 'individual', 'formato' => 'excel']);
    parse_str(parse_url($controlador->index($peticion)->getTargetUrl(), PHP_URL_QUERY), $filtrosExportados);
    if (isset($filtrosExportados['verificacion']) || ($filtrosExportados['vehiculo_id'] ?? null) !== '1') {
        throw new RuntimeException('La descarga no respetó los filtros del reporte individual.');
    }
    $peticion = Request::create('/reportes/vehiculo-individual', 'GET', $filtrosRevision + ['fragment' => 1]);
    $app->instance('request', $peticion);
    $verificado = $controlador->vehiculoIndividual($peticion);
    if ($verificado->getData()['vales']->pluck('id')->all() !== [1]
        || !str_starts_with($controlador->vehiculoIndividualPdf($peticion)->getContent(), '%PDF-')) {
        throw new RuntimeException('El reporte individual debe conservar solo el consumo válido.');
    }
    $archivo = $controlador->vehiculoIndividualExcel($peticion)->getFile()->getPathname();
    try {
        $libro = IOFactory::load($archivo);
        if (abs($libro->getSheet(0)->getCell('C10')->getValue() - 10.1234567890123) > 1e-10) {
            throw new RuntimeException('El Excel no conserva los litros del consumo válido.');
        }
        $libro->disconnectWorksheets();
    } finally {
        unlink($archivo);
    }
    echo "OK exportación individual sin filtros retirados\n";

    $datosPdf = [];
    View::composer([
        'reportes.pdf.consumo', 'reportes.pdf.vehiculos', 'reportes.pdf.aperturas', 'reportes.pdf.vehiculo-individual',
    ], function ($vista) use (&$datosPdf) {
        $datosPdf = $vista->getData();
    });
    foreach ([1, 12] as $mes) {
        foreach ([
            ['consumo', 'consumoPdf', 'consumoExcel', 'C5', 'D5'],
            ['porVehiculo', 'vehiculosPdf', 'vehiculosExcel', 'I8', 'K8'],
            ['porApertura', 'aperturasPdf', 'aperturasExcel', 'E8', 'G8'],
            ['vehiculoIndividual', 'vehiculoIndividualPdf', 'vehiculoIndividualExcel', 'C11', 'E11'],
        ] as [$html, $pdf, $excel, $celdaLitros, $celdaMonto]) {
            $filtros = ['periodicidad' => 'mensual', 'mes' => $mes, 'anio' => 2026, 'fragment' => 1];
            if ($html === 'consumo') {
                $filtros['ambito'] = 'gams';
            }
            if ($html === 'vehiculoIndividual') {
                $filtros['vehiculo_id'] = 1;
            }
            $peticion = Request::create('/reportes', 'GET', $filtros);
            $app->instance('request', $peticion);
            $vista = $controlador->$html($peticion);
            $datos = $vista->getData();
            $litros = $mes === 12 ? '0' : ($html === 'vehiculoIndividual' ? '10.1234567890123' : (string) $esperado->litros);
            $monto = $mes === 12 ? '0' : ($html === 'vehiculoIndividual' ? '40.49' : (string) $esperado->monto);
            $cantidad = $mes === 12 ? 0 : ($html === 'vehiculoIndividual' ? 1 : (int) $esperado->vales);
            if ($html === 'consumo' && $mes === 1) {
                $litros = bcadd($litros, '8', 13);
                $monto = bcadd($monto, '32', 2);
                $cantidad++;
            }
            if ($datos['totalVales'] !== $cantidad || bccomp($datos['totalLitros'], $litros, 13) !== 0
                || bccomp($datos['totalMonto'], $monto, 2) !== 0 || $vista->render() === '') {
                throw new RuntimeException("HTML y SQL no coinciden para $html, mes $mes");
            }
            $impresion = Request::create('/reportes', 'GET', ['imprimir' => '1'] + array_diff_key($filtros, ['fragment' => 1]));
            $app->instance('request', $impresion);
            $vistaImpresion = $controlador->$html($impresion);
            if ($vistaImpresion->getData()['totalVales'] !== $cantidad
                || !str_contains($vistaImpresion->render(), "window.addEventListener('load', () => window.print())")) {
                throw new RuntimeException("Impresión sin el resultado o el modo esperado para $html, mes $mes");
            }
            $app->instance('request', $peticion);
            if (!str_starts_with($controlador->$pdf($peticion)->getContent(), '%PDF-')
                || bccomp($datosPdf['totalLitros'], $litros, 13) !== 0 || bccomp($datosPdf['totalMonto'], $monto, 2) !== 0) {
                throw new RuntimeException("PDF inválido o distinto de SQL para $pdf");
            }
            $archivo = $controlador->$excel($peticion)->getFile()->getPathname();
            try {
                $libro = IOFactory::load($archivo);
                $hoja = $libro->getSheet(0);
                if ($mes === 12) {
                    if ($hoja->getCell(match ($html) {'consumo' => 'A8', 'vehiculoIndividual' => 'A10', default => 'A6'})->getValue() !== 'Sin registros') {
                        throw new RuntimeException("Falta el mensaje vacío de $excel");
                    }
                } else {
                    foreach ([$celdaLitros => $litros, $celdaMonto => $monto] as $celda => $valor) {
                        $dato = $hoja->getCell($celda);
                        if ($dato->getDataType() !== DataType::TYPE_NUMERIC || abs($dato->getValue() - (float) $valor) > 1e-10) {
                            throw new RuntimeException("Excel y SQL no coinciden para $excel, celda $celda");
                        }
                    }
                    if ($html === 'vehiculoIndividual' && $hoja->getCell('B10')->getDataType() !== DataType::TYPE_STRING) {
                        throw new RuntimeException('El número de vale debe ser texto.');
                    }
                }
                $libro->disconnectWorksheets();
            } finally {
                unlink($archivo);
            }
            echo "OK HTML, PDF, Excel e impresión para $html, mes $mes\n";
        }
    }
} finally {
    DB::rollBack();
}
