<?php


require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\ReporteController;
use App\Http\Controllers\ReporteOperativoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SeguimientoParteController;
use App\Models\ValeCombustible;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

DB::beginTransaction();
try {
    DB::statement('SET TRANSACTION READ ONLY');
    $peticion = function (array $filtros) use ($app) {
        $request = Request::create('/reportes', 'GET', $filtros);
        $app->instance('request', $request);
        return $request;
    };
    $controlador = app(ReporteController::class);
    $operativo = app(ReporteOperativoController::class);
    $validar = function (bool $condicion, string $mensaje) {
        if (! $condicion) {
            throw new RuntimeException($mensaje);
        }
        echo "OK $mensaje\n";
    };
    $dashboard = app(DashboardController::class)->index($peticion([
        'periodicidad' => 'mensual', 'mes' => 12, 'anio' => 2099, 'ambito' => 'policia',
    ]))->getData();
    $validar($dashboard['totalVales'] === 0 && (float) $dashboard['totalLitros'] === 0.0
        && (float) $dashboard['totalConsumido'] === 0.0, 'dashboard general sin registros para el período');

    $seguimiento = app(SeguimientoParteController::class);
    $filtrosParte = ['fecha_seguimiento' => '2000-01-01'];
    $validar($seguimiento->index($peticion($filtrosParte))->getData()['filas']->count() === 0, 'partes diarios sin registros');
    $validar(str_starts_with($seguimiento->pdf($peticion($filtrosParte))->getContent(), '%PDF-'), 'PDF de partes diarios');
    $exportacionParte = $seguimiento->excel($peticion($filtrosParte));
    ob_start();
    try {
        ($exportacionParte->getCallback())();
        $contenidoParte = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    $validar(str_starts_with($contenidoParte, "PK\x03\x04"), 'Excel de partes diarios');

    foreach (['solicitudes' => 'solicitudes_vales', 'vales' => 'vales_emision',
        'entregas' => 'entregas_policia', 'lotes' => 'lotes_vales'] as $tipo => $tabla) {
        $filas = $operativo->index($peticion(['tipo' => $tipo]))->getData()['filas'];
        $validar($filas->count() === DB::table($tabla)->count(), "conteo $tipo contra $tabla");
    }
    $validar(DB::table('solicitudes_vales')->whereNotNull('vale_id')->whereNotExists(function ($q) {
        $q->selectRaw('1')->from('vales_emision')->whereColumn('vales_emision.id', 'solicitudes_vales.vale_id');
    })->count() === 0, 'solicitudes vinculadas a emisiones existentes');
    $validar(DB::table('consumos_vale')->whereNotExists(function ($q) {
        $q->selectRaw('1')->from('vales_emision')->whereColumn('vales_emision.id', 'consumos_vale.vale_id');
    })->count() === 0, 'cargas vinculadas a emisiones existentes');
    foreach (['todos', 'gams', 'policia'] as $ambito) {
        $filtros = ['ambito' => $ambito, 'periodicidad' => 'general', 'fragment' => 1];
        $gams = "(entrega_policia_id IS NULL AND estado = 'COMPLETADO')";
        $policia = "(entrega_policia_id IS NOT NULL AND estado = 'UTILIZADO')";
        foreach (['consumo', 'porVehiculo', 'porApertura'] as $metodo) {
            $ambitoConsulta = $metodo === 'consumo' ? "$gams OR $policia" : $gams;
            $vehiculoRequerido = $metodo === 'porVehiculo' ? 'AND vehiculo_id IS NOT NULL' : '';
            $esperado = DB::selectOne("SELECT count(*) AS vales, COALESCE(sum(cantidad_litros), 0) AS litros
                FROM vales_emision JOIN consumos_vale ON consumos_vale.vale_id = vales_emision.id
                WHERE ($ambitoConsulta) AND fecha_carga IS NOT NULL AND cantidad_litros > 0 $vehiculoRequerido
                AND ((entrega_policia_id IS NULL AND consumo_verificacion = 'VERIFICADO'
                    AND consumo_revisado_por IS NOT NULL AND consumo_revisado_en IS NOT NULL)
                    OR (entrega_policia_id IS NOT NULL AND (consumo_verificacion IS NULL OR consumo_verificacion = 'VERIFICADO')))");
            $vista = $controlador->$metodo($peticion($filtros));
            $datos = $vista->getData();
            $validar((int) $datos['totalVales'] === (int) $esperado->vales
                && bccomp((string) $datos['totalLitros'], (string) $esperado->litros, 13) === 0, "$metodo $ambito");
            $validar($vista->render() !== '', "HTML $metodo $ambito");
        }
    }

    $vale = ValeCombustible::municipales()->where('consumo_verificacion', 'PENDIENTE')
        ->whereNotNull('fecha_carga')->whereNotNull('vehiculo_id')->where('cantidad_litros', '>', 0)->first();
    if ($vale !== null) {
        $filtros = [
            'ambito' => 'gams', 'periodicidad' => 'mensual', 'verificacion' => 'PENDIENTE',
            'mes' => $vale->fecha_carga->month, 'anio' => $vale->fecha_carga->year,
            'vehiculo_id' => $vale->vehiculo_id, 'tipo_combustible_id' => $vale->tipo_combustible_id,
        ];
        $vista = $controlador->vehiculoIndividual($peticion($filtros + ['fragment' => 1]));
        $validar(!$vista->getData()['vales']->contains('id', $vale->id), 'el reporte individual excluye cargas pendientes');
        $cargas = $operativo->index($peticion($filtros + ['tipo' => 'cargas', 'estado' => 'PENDIENTE']))->getData()['filas'];
        $validar($cargas->contains(fn ($fila) => $fila[0] === $vale->numero_vale_completo), 'carga operativa con filtros combinados');
        $salida = $controlador->index($peticion($filtros + ['tipo_reporte' => 'individual', 'formato' => 'excel']));
        parse_str(parse_url($salida->getTargetUrl(), PHP_URL_QUERY), $exportacion);
        $validar(!isset($exportacion['verificacion']), 'la exportación omite el filtro retirado');
        $salida = $controlador->index($peticion($filtros + ['tipo_reporte' => 'individual', 'formato' => 'imprimir']));
        parse_str(parse_url($salida->getTargetUrl(), PHP_URL_QUERY), $impresion);
        $validar(($impresion['imprimir'] ?? null) === '1' && !isset($impresion['verificacion']),
            'la impresión omite el filtro retirado y activa el modo de impresión');
        foreach (['consumoPdf', 'vehiculosPdf', 'vehiculoIndividualPdf', 'aperturasPdf',
            'consumoExcel', 'vehiculosExcel', 'vehiculoIndividualExcel', 'aperturasExcel'] as $metodo) {
            $respuesta = $controlador->$metodo($peticion($filtros));
            if (str_ends_with($metodo, 'Pdf')) {
                $validar(str_starts_with($respuesta->getContent(), '%PDF-'), $metodo);
                continue;
            }
            $archivo = $respuesta->getFile()->getPathname();
            try {
                $libro = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx')->load($archivo);
                $validar($libro->getSheet(0)->getHighestRow() > 1, $metodo);
                if ($metodo === 'consumoExcel') {
                    $html = $controlador->consumo($peticion($filtros))->getData();
                    $valores = $libro->getSheetByName('Institución y período')->rangeToArray('A2:F2', null, false, false)[0];
                    $validar($valores == ($html['resumenInstitucional']->first() ?? array_fill(0, 6, null)), 'Excel coincide con el desglose institucional en pantalla');
                }
                $libro->disconnectWorksheets();
            } finally {
                unlink($archivo);
            }
        }
    } else {
        echo "Sin carga pendiente con fecha, litros y vehículo para probar los filtros combinados.\n";
    }
    foreach (['solicitudes', 'vales', 'cargas', 'entregas', 'lotes'] as $tipo) {
        $respuesta = $operativo->index($peticion(['tipo' => $tipo, 'formato' => 'pdf']));
        $validar(str_starts_with($respuesta->getContent(), '%PDF-'), "PDF operativo $tipo");
        $respuesta = $operativo->index($peticion(['tipo' => $tipo, 'formato' => 'excel']));
        ob_start();
        try {
            ($respuesta->getCallback())();
            $contenido = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        $validar(str_starts_with($contenido, "PK\x03\x04"), "Excel operativo $tipo");
    }
} finally {
    DB::rollBack();
}
