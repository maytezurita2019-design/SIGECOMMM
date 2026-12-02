<?php

namespace App\Http\Controllers;

use App\Models\EntregaPolicia;
use App\Models\LoteVale;
use App\Models\SolicitudVale;
use App\Models\TipoCombustible;
use App\Models\ValeCombustible;
use App\Models\Vehiculo;
use App\Support\ConsumoReporte;
use App\Support\FormatoCombustible;
use App\Support\FiltrosReporte;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReporteOperativoController extends Controller
{
    private const REVISION_CARGA_SQL = "CASE
        WHEN consumo_verificacion = 'OBSERVADO' THEN 'OBSERVADO'
        WHEN entrega_policia_id IS NOT NULL AND estado = 'UTILIZADO' AND consumo_verificacion IS NULL THEN 'VERIFICADO'
        WHEN consumo_verificacion = 'VERIFICADO' AND consumo_revisado_por IS NOT NULL AND consumo_revisado_en IS NOT NULL THEN 'VERIFICADO'
        ELSE 'PENDIENTE' END";

    private const TITULOS = [
        'solicitudes' => 'Solicitudes de vales',
        'vales' => 'Emisión y anulación de vales',
        'cargas' => 'Cargas de combustible registradas',
        'entregas' => 'Entregas de vales a Policía',
        'lotes' => 'Lotes y numeración',
    ];

    public function index(Request $request)
    {
        FiltrosReporte::periodo($request);
        $filtros = $request->validate([
            'tipo' => 'nullable|in:solicitudes,vales,cargas,entregas,lotes',
            'formato' => 'nullable|in:html,pdf,excel,imprimir',
            'estado' => 'nullable|string|max:30',
            'ambito' => 'nullable|in:todos,gams,policia',
            'vehiculo_id' => 'nullable|integer|exists:vehiculos,id',
            'tipo_combustible_id' => 'nullable|integer|exists:tipos_combustible,id',
            'observaciones' => 'nullable|string|max:2000',
        ]);
        $tipo = $filtros['tipo'] ?? 'solicitudes';
        [$consulta, $fecha, $columnas, $proyectar] = match ($tipo) {
            'solicitudes' => $this->solicitudes(),
            'vales', 'cargas' => $this->vales($tipo === 'cargas'),
            'entregas' => $this->entregas(),
            'lotes' => $this->lotes(),
        };
        if ($request->filled('fecha_inicio')) {
            $consulta->whereDate($fecha, '>=', $request->fecha_inicio);
        }
        if ($request->filled('fecha_fin')) {
            $consulta->whereDate($fecha, '<=', $request->fecha_fin);
        }
        if ($request->filled('vehiculo_id') && $tipo === 'solicitudes') {
            $consulta->whereHas('autorizacion', fn ($q) => $q->where('vehiculo_id', $request->vehiculo_id));
        } elseif ($request->filled('vehiculo_id') && in_array($tipo, ['vales', 'cargas'], true)) {
            $consulta->where('vehiculo_id', $request->vehiculo_id);
        }
        if ($request->filled('estado') && $tipo === 'cargas') {
            $consulta->whereRaw('('.self::REVISION_CARGA_SQL.') = ?', [$request->estado]);
        } elseif ($request->filled('estado') && in_array($tipo, ['solicitudes', 'vales'], true)) {
            $consulta->where('estado', $request->estado);
        }
        if ($request->filled('tipo_combustible_id') && in_array($tipo, ['solicitudes', 'vales', 'cargas'], true)) {
            $consulta->where('tipo_combustible_id', $request->tipo_combustible_id);
        }
        $ambito = $filtros['ambito'] ?? 'todos';
        if (in_array($tipo, ['vales', 'cargas'], true) && $ambito !== 'todos') {
            $ambito === 'gams' ? $consulta->whereNull('entrega_policia_id') : $consulta->whereNotNull('entrega_policia_id');
        }
        $filas = $consulta->orderByDesc($fecha)->orderByDesc('id')->get()->map($proyectar);
        $titulo = self::TITULOS[$tipo];
        $observaciones = $filtros['observaciones'] ?? '';
        $datos = compact('tipo', 'titulo', 'columnas', 'filas', 'observaciones');

        return match ($filtros['formato'] ?? 'html') {
            'pdf' => Pdf::loadView('reportes.pdf.operaciones', $datos)->setPaper('letter', 'landscape')->download("$tipo.pdf"),
            'excel' => $this->excel($tipo, $datos),
            default => view('reportes.operaciones', $datos + [
                'tipos' => self::TITULOS,
                'vehiculos' => Vehiculo::orderBy('codigo')->get(),
                'combustibles' => TipoCombustible::orderBy('nombre')->get(),
            ]),
        };
    }

    private function solicitudes(): array
    {
        return [
            SolicitudVale::with(['autorizacion.vehiculo', 'tipoCombustible', 'vale.serieCorrelativa', 'vale.tipoCombustible']),
            'created_at',
            ['Solicitud', 'Fecha', 'Vehículo', 'Conductor', 'Unidad', 'Combustible', 'Estado', 'Revisión', 'Motivo de revisión', 'Vale'],
            fn ($s) => [$s->id, $s->created_at?->format('Y-m-d'), $s->vehiculo?->placa,
                $s->conductor_nombre_snapshot, $s->unidad_nombre_snapshot, $s->tipoCombustible?->nombre,
                $s->estado, $s->revisado_en?->format('Y-m-d H:i'), $s->motivo_revision, $s->vale?->numero_vale_completo],
        ];
    }

    private function vales(bool $cargas): array
    {
        $consulta = ValeCombustible::with(['vehiculo', 'tipoCombustible', 'serieCorrelativa', 'entregaPolicia']);
        if ($cargas) {
            return [
                $consulta->conReporteCarga()->select('vales_proyectados.*')
                    ->selectRaw(self::REVISION_CARGA_SQL.' AS revision_reporte'),
                DB::raw(ConsumoReporte::fechaSql()),
                ['Vale', 'Institución', 'Vehículo', 'Combustible', 'Fecha de carga', 'Factura', 'Estado del vale', 'Verificación', 'Litros registrados', 'Total registrado (Bs)', 'Observación'],
                fn ($v) => [$v->numero_vale_completo, ConsumoReporte::institucion($v), $v->vehiculo?->placa,
                    $v->tipoCombustible?->nombre, $v->fecha_carga?->format('Y-m-d') ?? ($v->estado === 'UTILIZADO' ? $v->fecha?->format('Y-m-d') : null),
                    $v->numero_factura, $v->estado, $v->revision_reporte,
                    $v->cantidad_litros, $v->total, $v->consumo_observacion],
            ];
        }

        return [
            $consulta, DB::raw('COALESCE(fecha_anulacion::date, fecha)'),
            ['Vale', 'Institución', 'Fecha del vale', 'Vehículo', 'Combustible', 'Estado', 'Lote', 'Entrega', 'Anulación', 'Motivo'],
            fn ($v) => [$v->numero_vale_completo, ConsumoReporte::institucion($v), $v->fecha?->format('Y-m-d'),
                $v->vehiculo?->placa, $v->tipoCombustible?->nombre, $v->estado, $v->entregaPolicia?->lote_vale_id ?? $v->lote_vale_id, $v->entrega_policia_id,
                $v->fecha_anulacion?->format('Y-m-d H:i'), $v->motivo_anulacion],
        ];
    }

    private function entregas(): array
    {
        return [
            EntregaPolicia::withCount(['vales', 'vales as utilizados_count' => fn ($q) => $q->where('estado', 'UTILIZADO'),
                'vales as anulados_count' => fn ($q) => $q->where('estado', 'ANULADO')]), 'fecha_entrega',
            ['Entrega', 'Fecha', 'Lote', 'Contrato', 'Dependencia', 'Vales entregados', 'Vales utilizados', 'Vales anulados', 'Observaciones'],
            fn ($e) => [$e->id, $e->fecha_entrega?->format('Y-m-d'), $e->lote_vale_id, $e->contrato,
                $e->dependencia, $e->vales_count, $e->utilizados_count, $e->anulados_count, $e->observaciones],
        ];
    }

    private function lotes(): array
    {
        return [
            LoteVale::with(['serieCorrelativa', 'entregasPolicia' => fn ($q) => $q->withCount('vales')])
                ->withCount(['valesCombustible' => fn ($q) => $q->whereNull('entrega_policia_id')]), 'fecha_recepcion',
            ['Lote', 'Recepción', 'Serie', 'Desde', 'Hasta', 'Estado', 'Vales vinculados'],
            fn ($l) => [$l->id, $l->fecha_recepcion?->format('Y-m-d'), $l->serieCorrelativa?->codigo_serie,
                $l->numero_inicial_formateado, $l->numero_final_formateado, $l->estado ? 'Activo' : 'Inactivo',
                $l->vales_combustible_count + ($l->entregasPolicia?->vales_count ?? 0)],
        ];
    }

    private function excel(string $tipo, array $datos)
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        ConsumoReporte::filaExcel($hoja, 1, [$datos['titulo']]);
        ConsumoReporte::filaExcel($hoja, 2, $datos['columnas']);
        foreach ($datos['filas'] as $indice => $fila) {
            ConsumoReporte::filaExcel($hoja, $indice + 3, $fila, $tipo === 'cargas' ? [9, 10] : []);
        }
        $fila = $datos['filas']->count() + 3;
        if ($tipo === 'cargas' && $datos['filas']->isNotEmpty()) {
            $ultimaFila = $fila - 1;
            $hoja->getStyle("I3:I{$ultimaFila}")->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_LITROS);
            $hoja->getStyle("J3:J{$ultimaFila}")->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_IMPORTE);
        }
        if ($datos['filas']->isEmpty()) {
            ConsumoReporte::filaExcel($hoja, $fila++, ['Sin registros']);
        }
        ConsumoReporte::filaExcel($hoja, $fila, ['Registros', $datos['filas']->count(), $datos['observaciones']], [2]);
        $hoja->getStyle('1:2')->getFont()->setBold(true);
        foreach ($datos['columnas'] as $indice => $columna) {
            $hoja->getColumnDimensionByColumn($indice + 1)->setWidth(min(36, max(18, mb_strlen($columna) + 4)));
        }
        $hoja->freezePane('A3');
        return response()->streamDownload(fn () => (new Xlsx($libro))->save('php://output'), "$tipo.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
