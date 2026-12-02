<?php

namespace App\Http\Controllers;

use App\Services\SeguimientoPartes;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

class SeguimientoParteController extends Controller
{
    private function consulta(Request $request)
    {
        $filtros = $request->validate([
            'fecha_seguimiento' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'vehiculo_id' => ['nullable', 'integer', 'exists:vehiculos,id'],
            'estado' => ['nullable', Rule::in(['ENTREGADO', 'PENDIENTE', 'SIN ACTIVIDAD', 'NO DETERMINADO'])],
        ]);
        return app(SeguimientoPartes::class)->consulta($filtros);
    }

    public function index(Request $request)
    {
        $filas = $this->consulta($request)->paginate(30)->withQueryString();
        return view('reportes.partes-diarios', compact('filas'));
    }

    public function pdf(Request $request)
    {
        $filas = $this->consulta($request)->get();
        return Pdf::loadView('reportes.pdf.partes-diarios', [
            'filas' => $filas, 'fecha' => $request->input('fecha_seguimiento', now()->toDateString()),
        ])->setPaper('letter', 'landscape')->download('seguimiento-partes-diarios.pdf');
    }

    public function excel(Request $request)
    {
        $consulta = $this->consulta($request);
        $fecha = $request->input('fecha_seguimiento', now()->toDateString());
        return response()->streamDownload(function () use ($consulta, $fecha) {
            $libro = new Spreadsheet();
            $hoja = $libro->getActiveSheet();
            $hoja->setTitle('Partes diarios');
            $hoja->fromArray(['Fecha', 'Código', 'Placa', 'Unidad', 'Estado', 'KM inicial', 'KM final', 'Observación']);
            $fila = 2;
            foreach ($consulta->lazy(500) as $registro) {
                $valores = [$fecha, $registro->codigo, $registro->placa, $registro->unidad?->nombre,
                    $registro->estado_parte, $registro->km_inicial, $registro->km_final, $registro->observacion_parte];
                foreach ($valores as $columna => $valor) {
                    $hoja->setCellValueExplicit([$columna + 1, $fila], (string) ($valor ?? ''), DataType::TYPE_STRING);
                }
                $fila++;
            }
            if ($fila === 2) {
                $hoja->setCellValue('A2', 'Sin registros');
            }
            $hoja->getStyle('A1:H1')->getFont()->setBold(true);
            $hoja->setAutoFilter('A1:H' . max(1, $fila - 1));
            foreach (range('A', 'H') as $columna) { $hoja->getColumnDimension($columna)->setAutoSize(true); }
            (new Xlsx($libro))->save('php://output');
            $libro->disconnectWorksheets();
        }, 'seguimiento-partes-diarios.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
