<?php

namespace App\Http\Controllers;

use App\Models\ValeCombustible;
use App\Models\Vehiculo;
use Illuminate\Http\Request;
use App\Models\AperturaProgramatica;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Models\TipoCombustible;
use App\Support\ConsumoReporte;
use App\Support\FormatoCombustible;
use App\Support\FiltrosReporte;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
class ReporteController extends Controller
{
    private const FILTROS_EXCLUIDOS_GENERAL = ['ambito', 'vehiculo_id', 'apertura_programatica_id', 'verificacion', 'observaciones'];

    public function index(Request $request)
    {
        if ($request->input('tipo_reporte') === 'general') {
            $this->prepararConsumoGeneral($request);
        } elseif ($request->filled('tipo_reporte')) {
            $request->merge(['ambito' => 'gams']);
        }
        if ($request->input('tipo_reporte') === 'vehiculo') {
            $this->quitarFiltrosRetiradosPorVehiculo($request);
        }
        if ($request->input('tipo_reporte') === 'individual') {
            $this->quitarFiltrosRetiradosPorIndividual($request);
        }
        if ($request->input('tipo_reporte') === 'apertura') {
            $this->quitarFiltrosRetiradosPorApertura($request);
            if ($request->boolean('opciones_aperturas')) {
                unset($request['apertura_programatica_id']);

                return response()->json($this->aperturasConConsumo($request));
            }
        }
        \App\Support\FiltrosReporte::periodo($request);
        $reportHtml = null;
        $dashboard = null;

        if ($request->filled('tipo_reporte')) {
            $filtros = $request->validate([
                'tipo_reporte' => 'required|in:general,vehiculo,individual,apertura',
                'ambito' => 'nullable|in:todos,gams,policia',
                'verificacion' => 'nullable|in:PENDIENTE,VERIFICADO,OBSERVADO',
                'formato' => 'required|in:html,pdf,excel,imprimir',
                'fecha_inicio' => 'nullable|date',
                'fecha_fin' => 'nullable|date|after_or_equal:fecha_inicio',
                'mes' => 'required_if:periodicidad,mensual|nullable|integer|between:1,12',
                'anio' => 'required_if:periodicidad,mensual,anual|nullable|integer|between:2000,2100',
                'periodicidad' => 'nullable|in:general,mensual,anual,diario,personalizado',
                'vehiculo_id' => [\Illuminate\Validation\Rule::requiredIf(fn()=>$request->tipo_reporte==='individual'),'nullable','integer','exists:vehiculos,id'],
                'unidad_id' => 'nullable|integer|exists:unidades,id',
                'apertura_programatica_id' => 'nullable|integer|exists:aperturas_programaticas,id',
                'tipo_combustible_id' => 'nullable|integer|exists:tipos_combustible,id',
                'combustible' => 'nullable|in:todos,gasolina,diesel',
                'fuente_financiamiento_id' => 'nullable|integer|exists:fuentes_financiamiento,id',
                'organismo_financiador_id' => 'nullable|integer|exists:organismos_financiadores,id',
                'lote_vale_id' => 'nullable|integer|exists:lotes_vales,id',
                'numero_vale' => 'nullable|integer|min:1',
                'observaciones' => 'nullable|string|max:2000',
                'texto_informe' => 'nullable|string|max:10000',
                'nota_reporte' => 'nullable|string|max:10000',
                'cierre_reporte' => 'nullable|string|max:10000',
                'texto_superior' => 'nullable|string|max:10000',
                'texto_inferior' => 'nullable|string|max:10000',
            ]);

            $periodicidad = $filtros['periodicidad'] ?? (
                'personalizado'
            );
            $filtros['periodicidad'] = $periodicidad;
            $request->merge($filtros);

            $rutas = [
                'general' => [
                    'html' => 'reportes.consumo',
                    'pdf' => 'reportes.consumo.pdf',
                    'excel' => 'reportes.consumo.excel',
                    'imprimir' => 'reportes.consumo',
                ],
                'vehiculo' => [
                    'html' => 'reportes.vehiculos',
                    'pdf' => 'reportes.vehiculos.pdf',
                    'excel' => 'reportes.vehiculos.excel',
                    'imprimir' => 'reportes.vehiculos',
                ],
                'individual' => [
                    'html' => 'reportes.vehiculo-individual',
                    'pdf' => 'reportes.vehiculo-individual.pdf',
                    'excel' => 'reportes.vehiculo-individual.excel',
                    'imprimir' => 'reportes.vehiculo-individual',
                ],
                'apertura' => [
                    'html' => 'reportes.aperturas',
                    'pdf' => 'reportes.aperturas.pdf',
                    'excel' => 'reportes.aperturas.excel',
                    'imprimir' => 'reportes.aperturas',
                ],
            ];

            $formato = $filtros['formato'];
            unset($filtros['tipo_reporte'], $filtros['formato']);

            if ($formato === 'html') {
                $request->merge(['fragment' => true]);
                $dashboard = $this->datosDashboard($request);
                $vistaReporte = match ($request->input('tipo_reporte')) {
                    'general' => $this->consumo($request),
                    'vehiculo' => $this->porVehiculo($request),
                    'individual' => $this->vehiculoIndividual($request),
                    'apertura' => $this->porApertura($request),
                };

                if (!$vistaReporte instanceof \Illuminate\Contracts\View\View) {
                    throw new \LogicException('El controlador del reporte no devolvió una vista HTML.');
                }

                $reportHtml = $vistaReporte->render();

                if ($request->header('X-Requested-With') === 'XMLHttpRequest') {
                    return response()->json([
                        'dashboardHtml' => view('reportes.partials.dashboard', compact('dashboard'))->render(),
                        'reportHtml' => view('reportes.partials.resultado', compact('reportHtml'))->render(),
                    ]);
                }
            }

            if ($formato === 'imprimir') {
                $filtros['imprimir'] = 1;
            }

            if ($formato !== 'html') {
                return redirect()->route(
                    $rutas[$request->input('tipo_reporte')][$formato],
                    $filtros
                );
            }
        }

        $vehiculoId = filter_var($request->old('vehiculo_id', $request->input('vehiculo_id')), FILTER_VALIDATE_INT);
        $aperturaId = filter_var($request->old('apertura_programatica_id', $request->input('apertura_programatica_id')), FILTER_VALIDATE_INT);

        return view('reportes.index', [
            'unidades' => \App\Models\Unidad::orderBy('nombre')->get(['id', 'nombre']),
            'vehiculoElegido' => $vehiculoId ? Vehiculo::find($vehiculoId, ['id', 'codigo', 'placa']) : null,
            'aperturaElegida' => $aperturaId ? AperturaProgramatica::find($aperturaId, ['id', 'codigo']) : null,
            'tiposCombustible' => TipoCombustible::orderBy('nombre')->get(),
            'reportHtml' => $reportHtml,
            'dashboard' => $dashboard,
        ]);
    }

    private function consultaConsumo(Request $request, bool $incluirApertura = false)
    {
        $request->merge(['ambito' => 'gams']);
        return ConsumoReporte::consulta($request, $incluirApertura, usarFechaReal: true);
    }

    private function prepararConsumoGeneral(Request $request): void
    {
        foreach (self::FILTROS_EXCLUIDOS_GENERAL as $campo) {
            unset($request[$campo]);
        }
    }

    private function consultaConsumoGeneral(Request $request)
    {
        $this->prepararConsumoGeneral($request);

        return ConsumoReporte::consulta($request, usarFechaReal: true, usarUnidadDelVehiculo: true)
            ->when($request->filled('unidad_id'), fn ($consulta) => $consulta->whereNull('entrega_policia_id'));
    }

    private function quitarFiltrosRetiradosPorVehiculo(Request $request): void
    {
        unset($request['vehiculo_id'], $request['unidad_id'], $request['apertura_programatica_id'], $request['verificacion']);
    }

    private function quitarFiltrosRetiradosPorIndividual(Request $request): void
    {
        unset($request['unidad_id'], $request['apertura_programatica_id'], $request['verificacion']);
    }

    private function quitarFiltrosRetiradosPorApertura(Request $request): void
    {
        unset($request['vehiculo_id'], $request['unidad_id'], $request['verificacion']);
    }

    private function aperturasConConsumo(Request $request)
    {
        $consumos = $this->consultaConsumo($request)->select('vales_proyectados.apertura_programatica_id');

        return AperturaProgramatica::query()
            ->whereIn('id', $consumos->toBase())
            ->orderBy('codigo')
            ->orderBy('id')
            ->get(['id', 'codigo']);
    }

    private function etiquetasReporteVehiculos(Request $request): array
    {
        $periodicidad = $request->input('periodicidad', 'personalizado');
        $mes = (int) $request->input('mes', now()->month);
        $anio = (int) $request->input('anio', now()->year);
        $fechaInicio = $request->input('fecha_inicio');
        $fechaFin = $request->input('fecha_fin');

        $periodo = match ($periodicidad) {
            'mensual' => \Carbon\Carbon::createFromDate($anio, $mes, 1)
                ->locale('es')
                ->translatedFormat('F Y'),
            'anual' => (string) $anio,
            default => $fechaInicio || $fechaFin
                ? (($fechaInicio ? \Carbon\Carbon::parse($fechaInicio)->format('d/m/Y') : 'Inicio abierto')
                    . ' – '
                    . ($fechaFin ? \Carbon\Carbon::parse($fechaFin)->format('d/m/Y') : 'Sin fecha final'))
                : 'Todos los períodos',
        };

        $ambito = match ($request->input('ambito', 'todos')) {
            'gams' => 'GAMS',
            'policia' => 'Policía',
            default => 'Todos (GAMS y Policía)',
        };
        $combustible = $request->filled('tipo_combustible_id')
            ? TipoCombustible::find($request->input('tipo_combustible_id'))?->nombre
            : 'Todos';

        return compact('periodo', 'ambito', 'combustible');
    }

    private function datosDashboard(Request $request): array
    {
        $esGeneral = $request->input('tipo_reporte') === 'general';
        $consultaConsumos = ($esGeneral ? $this->consultaConsumoGeneral($request) : $this->consultaConsumo($request))
            ->when($request->input('tipo_reporte') === 'vehiculo', fn ($q) => $q->whereNotNull('vehiculo_id'))
            ->with(['vehiculo', 'tipoCombustible']);
        $consumos = $consultaConsumos->get();

        $porVehiculo = $consumos->whereNotNull('vehiculo_id')
            ->groupBy(fn ($vale) => \App\Support\ConsolidacionVehiculos::claveVale($vale))
            ->map(function ($vales) {
                $vehiculo = $vales->first()->vehiculo;

                return [
                    'label' => trim(($vehiculo?->codigo ?? 'SIN CÓDIGO') . ' · ' . ($vehiculo?->placa ?? 'SIN PLACA')),
                    'litros' => (float) ConsumoReporte::sumar($vales,'cantidad_litros'),
                ];
            })
            ->sortByDesc('litros')
            ->values();

        $porMes = $consumos
            ->groupBy(fn ($vale) => $vale->fecha_consumo_reporte?->format('m') ?? '00')
            ->map(fn ($vales) => (float) ConsumoReporte::sumar($vales,'cantidad_litros'));

        $porCombustible = $consumos
            ->groupBy(fn ($vale) => $vale->tipoCombustible?->nombre ?? 'Sin tipo')
            ->map(fn ($vales, $nombre) => [
                'label' => $nombre,
                'litros' => (float) ConsumoReporte::sumar($vales, 'cantidad_litros'),
            ])
            ->sortByDesc('litros')
            ->values();

        $mostrarEntregados = $request->input('ambito', 'todos') !== 'gams' && !($esGeneral && $request->filled('unidad_id'));
        $entregados = 0;
        if ($mostrarEntregados) {
            $entregados = FiltrosReporte::consumo(ValeCombustible::query(), $request, 'fecha')
                ->whereNotNull('entrega_policia_id')
                ->whereIn('estado', ['ENTREGADO', 'ASIGNADO'])
                ->count();
        }

        $pendientes = 0;
        if (($request->input('ambito', 'todos')) !== 'policia') {
            $pendientes = FiltrosReporte::consumo(ConsumoReporte::sinCarga(), $request, 'fecha', usarUnidadDelVehiculo: $esGeneral)
                ->count();
        }

        $periodicidad = $request->input('periodicidad', 'personalizado');

        return [
            'totalVales' => $consumos->count(),
            'totalLitros' => ConsumoReporte::sumar($consumos, 'cantidad_litros'),
            'revisionPendiente' => in_array($request->input('verificacion'), ['PENDIENTE', 'OBSERVADO'], true),
            'entregados' => $entregados,
            'pendientes' => $pendientes,
            'mostrarEntregados' => $mostrarEntregados,
            'mostrarPendientes' => ($request->input('ambito', 'todos')) !== 'policia',
            'vehiculos' => $porVehiculo,
            'meses' => collect(range(1, 12))->map(fn ($mes) => [
                'label' => \Carbon\Carbon::create(now()->year, $mes, 1)->locale('es')->translatedFormat('M'),
                'litros' => (float) $porMes->get(sprintf('%02d', $mes), 0),
            ]),
            'combustibles' => $porCombustible,
            'mostrarMeses' => $periodicidad === 'anual',
        ];
    }

    public function consumo(Request $request)
{
    $consulta = $this->consultaConsumoGeneral($request)->with([
        'vehiculo.unidad',
        'tipoCombustible',
        'estacionServicio',
        'aperturaProgramatica',
        'usuario',
    ]);

    $vales = $consulta
        ->orderByDesc('fecha_consumo_reporte')
        ->orderByDesc('numero_vale')
        ->get();

    $totalVales = $vales->count();

    $totalVehiculos = $vales
        ->map(fn($v)=>\App\Support\ConsolidacionVehiculos::claveVale($v))
        ->filter()
        ->unique()
        ->count();

    $totalLitros = ConsumoReporte::sumar($vales, 'cantidad_litros');

    $totalMonto = ConsumoReporte::sumar($vales, 'total');

    $resumenUnidades = ConsumoReporte::resumenUnidades($vales);
    $resumenInstitucional = ConsumoReporte::resumenInstitucional($vales);

    $totalGasolina = ConsumoReporte::sumar($resumenUnidades, 'gasolina');

    $totalDiesel = ConsumoReporte::sumar($resumenUnidades, 'diesel');

    $totalOtros = ConsumoReporte::sumar($resumenUnidades, 'otros');

    return view('reportes.consumo', compact(
        'vales',
        'totalVales',
        'totalVehiculos',
        'totalLitros',
        'totalMonto',
        'totalGasolina',
        'totalDiesel',
        'totalOtros',
        'resumenUnidades', 'resumenInstitucional'
    ));
}

public function consumoPdf(Request $request)
{
    $request->validate([
        'fecha_inicio' => ['nullable', 'date'],
        'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
        'unidad_id' => ['nullable', 'integer', 'exists:unidades,id'],
        'texto_superior' => ['nullable', 'string'],
        'texto_inferior' => ['nullable', 'string'],
    ]);

    $consulta = $this->consultaConsumoGeneral($request)->with([
        'vehiculo.unidad',
        'tipoCombustible',
        'estacionServicio',
        'aperturaProgramatica',
        'usuario',
    ]);


    $vales = $consulta
        ->orderByDesc('fecha_consumo_reporte')
        ->orderByDesc('numero_vale')
        ->get();

    $totalVales = $vales->count();

    $totalVehiculos = $vales
        ->map(fn($v)=>\App\Support\ConsolidacionVehiculos::claveVale($v))
        ->filter()
        ->unique()
        ->count();

    $totalLitros = ConsumoReporte::sumar($vales, 'cantidad_litros');

    $totalMonto = ConsumoReporte::sumar($vales, 'total');

    $resumenUnidades = ConsumoReporte::resumenUnidades($vales);
    $resumenInstitucional = ConsumoReporte::resumenInstitucional($vales);

    $totalGasolina = ConsumoReporte::sumar($resumenUnidades, 'gasolina');

    $totalDiesel = ConsumoReporte::sumar($resumenUnidades, 'diesel');

    $totalOtros = ConsumoReporte::sumar($resumenUnidades, 'otros');

    $textoSuperior = trim(
        (string) $request->input(
            'texto_superior',
            ''
        )
    );

    $textoInferior = trim(
        (string) $request->input(
            'texto_inferior',
            ''
        )
    );

    $logoSacabaPath =
        public_path('images/logo-sacaba.jpg');

    $logoChaparePath =
        public_path('images/logo-chapare.png');

    $logoSacaba = null;

    $logoChapare = null;

    if (file_exists($logoSacabaPath)) {

        $logoSacaba =
            'data:image/jpeg;base64,' .
            base64_encode(
                file_get_contents(
                    $logoSacabaPath
                )
            );

    }

    $pdf = Pdf::loadView(
        'reportes.pdf.consumo',
        compact(
            'vales',
            'totalVales',
            'totalVehiculos',
            'totalLitros',
            'totalMonto',
            'totalGasolina',
            'totalDiesel',
            'totalOtros',
            'resumenUnidades', 'resumenInstitucional',
            'textoSuperior',
            'textoInferior',
            'logoSacaba',
            'logoChapare'
        )
    );

    $pdf->setPaper(
        'letter',
        'landscape'
    );

    return $pdf->download(
        'Reporte_general_consumo_' .
        now()->format('Y-m-d')  .
        '.pdf'
    );
}

    public function porVehiculo(Request $request)
{
    $this->quitarFiltrosRetiradosPorVehiculo($request);
    $consulta = $this->consultaConsumo($request, incluirApertura: true)->whereNotNull('vehiculo_id')->with([
        'vehiculo.unidad',
        'tipoCombustible',
        'aperturaProgramatica.fuenteFinanciamiento',
        'aperturaProgramatica.organismoFinanciador',
        'estacionServicio',
    ]);

    $vales = $consulta
        ->orderBy('vehiculo_id')
        ->orderBy('fecha_consumo_reporte')
        ->orderBy('numero_vale')
        ->get();

    $reporte = \App\Support\ConsolidacionVehiculos::preparar($vales, $request);
    $totalVales = $vales->count();

    $totalVehiculos = $reporte
        ->map(fn($v)=>\App\Support\ConsolidacionVehiculos::claveVale($v))
        ->filter()
        ->unique()
        ->count();

    $totalLitros = ConsumoReporte::sumar($reporte, 'litros');

    $totalMonto = ConsumoReporte::sumar($reporte, 'total');

    $observaciones = trim((string) $request->input('observaciones', ''));

    return view(
        'reportes.vehiculos',
        compact(
            'vales',
            'reporte',
            'totalVales',
            'totalVehiculos',
            'totalLitros',
            'totalMonto',
            'observaciones'
        )
    );
}

    public function opcionesVehiculoIndividual(Request $request)
    {
        $this->quitarFiltrosRetiradosPorIndividual($request);
        unset($request['vehiculo_id']);
        $consumos = $this->consultaConsumo($request)
            ->select('vales_proyectados.vehiculo_id')
            ->whereNotNull('vales_proyectados.vehiculo_id');

        return response()->json(Vehiculo::whereIn('id', $consumos)
            ->orderBy('codigo')->orderBy('id')->get(['id', 'codigo', 'placa']));
    }

public function vehiculoIndividual(Request $request)
{
    $this->quitarFiltrosRetiradosPorIndividual($request);
    $vehiculo = null;
    $vales = collect();

    $totalVales = 0;
    $totalLitros = 0;
    $totalMonto = 0;

    if ($request->filled('vehiculo_id')) {

        $vehiculo = Vehiculo::with([
            'unidad',
            'aperturaProgramatica.fuenteFinanciamiento',
            'aperturaProgramatica.organismoFinanciador',
        ])->findOrFail($request->vehiculo_id);

        $consulta = $this->consultaConsumo($request, incluirApertura: true)
            ->with([
                'aperturaProgramatica',
                'tipoCombustible',
                'estacionServicio',
            ])
            ->where('vehiculo_id', $vehiculo->id);


        $vales = $consulta
            ->orderBy('fecha_consumo_reporte')
            ->orderBy('numero_vale')
            ->get();

        $totalVales = $vales->count();

        $totalLitros = ConsumoReporte::sumar($vales, 'cantidad_litros');

        $totalMonto = ConsumoReporte::sumar($vales, 'total');
    }

    return view(
        'reportes.vehiculo-individual',
        compact(
            'vehiculo',
            'vales',
            'totalVales',
            'totalLitros',
            'totalMonto'
        )
    );
}
public function vehiculoIndividualPdf(Request $request)
{
    $this->quitarFiltrosRetiradosPorIndividual($request);
    $request->validate([
        'vehiculo_id' => ['required', 'nullable', 'integer', 'exists:vehiculos,id'],
        'fecha_inicio' => ['nullable', 'date'],
        'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
        'texto_superior' => ['nullable', 'string'],
        'texto_inferior' => ['nullable', 'string'],
    ]);

    $vehiculo = Vehiculo::with([
        'unidad',
        'aperturaProgramatica.fuenteFinanciamiento',
        'aperturaProgramatica.organismoFinanciador',
    ])->findOrFail($request->vehiculo_id);

    $consulta = $this->consultaConsumo($request, incluirApertura: true)
        ->with([
            'aperturaProgramatica',
            'tipoCombustible',
            'estacionServicio',
        ])
        ->where('vehiculo_id', $vehiculo->id);


    $vales = $consulta
        ->orderBy('fecha_consumo_reporte')
        ->orderBy('numero_vale')
        ->get();

    $totalVales = $vales->count();

    $totalLitros = ConsumoReporte::sumar($vales, 'cantidad_litros');

    $totalMonto = ConsumoReporte::sumar($vales, 'total');

    $textoSuperior = trim(
        (string) $request->input('texto_superior', '')
    );

    $textoInferior = trim(
        (string) $request->input('texto_inferior', '')
    );

    $logoSacabaPath = public_path('images/logo-sacaba.jpg');
    $logoChaparePath = public_path('images/logo-chapare.png');

    $logoSacaba = null;
    $logoChapare = null;

    if (file_exists($logoSacabaPath)) {
        $logoSacaba =
            'data:image/jpeg;base64,' .
            base64_encode(file_get_contents($logoSacabaPath));
    }

    if (file_exists($logoChaparePath)) {
        $logoChapare =
            'data:image/png;base64,' .
            base64_encode(file_get_contents($logoChaparePath));
    }

    $pdf = Pdf::loadView(
        'reportes.pdf.vehiculo-individual',
        compact(
            'vehiculo',
            'vales',
            'totalVales',
            'totalLitros',
            'totalMonto',
            'textoSuperior',
            'textoInferior',
            'logoSacaba',
            'logoChapare'
        )
    );

    $pdf->setPaper('letter', 'landscape');

    return $pdf->download(
        'Reporte_individual_' .
        $vehiculo->codigo .
        '_' .
        now()->format('Y-m-d')  .
        '.pdf'
    );
}
public function vehiculoIndividualExcel(Request $request)
{
    $this->quitarFiltrosRetiradosPorIndividual($request);
    $request->validate([
        'vehiculo_id' => ['required', 'nullable', 'integer', 'exists:vehiculos,id'],
        'fecha_inicio' => ['nullable', 'date'],
        'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
    ]);

    $vehiculo = Vehiculo::with('unidad')->findOrFail($request->vehiculo_id);

    $consulta = $this->consultaConsumo($request, incluirApertura: true)
        ->with('aperturaProgramatica')
        ->where('vehiculo_id', $vehiculo->id);


    $vales = $consulta
        ->orderBy('fecha_consumo_reporte')
        ->orderBy('numero_vale')
        ->get();

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Vehiculo Individual');

    $sheet->mergeCells('A1:I1');
    $sheet->setCellValue('A1', 'SECRETARIA MUNICIPAL DE FINANZAS Y ADMINISTRACION - DIRECCION ADMINISTRATIVA');
    $sheet->mergeCells('A2:I2');
    $sheet->setCellValue('A2', 'REPORTE ASIGNACION DE COMBUSTIBLE');

    $sheet->mergeCells('A4:F4');
    $sheet->setCellValue('A4', 'DATOS RELATIVOS AL VEHICULO');

    $sheet->fromArray([
        'TIPO', 'COD. ASIGNADO', 'INDUSTRIA', 'COLOR', 'PLACA', 'MARCA'
    ], null, 'A5');

    $sheet->fromArray([
        $vehiculo->tipo ?: '-',
        $vehiculo->codigo ?: '-',
        $vehiculo->industria ?: 'No registrado',
        $vehiculo->color ?: 'No registrado',
        $vehiculo->placa ?: '-',
        $vehiculo->marca ?: 'No registrado',
    ], null, 'A6');

    $sheet->mergeCells('A8:I8');
    $sheet->setCellValue('A8', 'DETALLE DE ASIGNACION');

    $sheet->fromArray([
        'FECHA',
        'VALE',
        'CANTIDAD (LT)',
        'PRECIO (LT)',
        'TOTAL (Bs)',
        'N.º FACTURA',
        'KILOMETRAJE',
        'DETALLE DE ASIGNACIÓN',
        'APERTURA PROGRAM.'
    ], null, 'A9');

    $fila = 10;

    foreach ($vales as $vale) {
        ConsumoReporte::filaExcel($sheet, $fila, [
            $vale->fecha_consumo_reporte?->format('d/m/Y') ?? '-', $vale->numero_vale_completo,
            $vale->cantidad_litros, $vale->precio_unitario, $vale->total,
            $vale->numero_factura ?: '-', $vale->kilometraje ?? '-',
            $vale->detalle_asignacion ?: '—', $vale->apertura_codigo_reporte ?? '-',
        ], [3, 4, 5]);
        $fila++;
    }
    if ($vales->isEmpty()) {
        $sheet->setCellValue('A' . $fila++, 'Sin registros');
    }

    $filaTotal = $fila;
    $sheet->setCellValue('A' . $filaTotal, 'TOTAL');
    $sheet->setCellValueExplicit('C' . $filaTotal, ConsumoReporte::sumar($vales, 'cantidad_litros'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);
    $sheet->setCellValueExplicit('E' . $filaTotal, ConsumoReporte::sumar($vales, 'total'), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);

    $estiloEncabezado = [
        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '08712F']],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical' => Alignment::VERTICAL_CENTER,
        ],
        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
    ];

    $sheet->getStyle('A1:I1')->getFont()->setBold(true)->setSize(14);
    $sheet->getStyle('A2:I2')->getFont()->setBold(true)->setSize(12);
    $sheet->getStyle('A1:I2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
    $sheet->getStyle('A4:F4')->getFont()->setBold(true);
    $sheet->getStyle('A8:I8')->getFont()->setBold(true);
    $sheet->getStyle('A5:F5')->applyFromArray($estiloEncabezado);
    $sheet->getStyle('A9:I9')->applyFromArray($estiloEncabezado);
    $sheet->getStyle('A5:F6')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    $sheet->getStyle('A9:I' . $filaTotal)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    $sheet->getStyle('A' . $filaTotal . ':I' . $filaTotal)->getFont()->setBold(true);
    $sheet->getStyle('A' . $filaTotal . ':I' . $filaTotal)->getFill()
        ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E7F4EB');

    if ($filaTotal > 10) {
        $sheet->getStyle('C10:C' . ($filaTotal - 1))->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_LITROS);
        $sheet->getStyle('D10:D' . ($filaTotal - 1))->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_PRECIO);
        $sheet->getStyle('E10:E' . ($filaTotal - 1))->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_IMPORTE);
    }
    $sheet->getStyle('C' . $filaTotal)->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_LITROS);
    $sheet->getStyle('E' . $filaTotal)->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_IMPORTE);

    foreach ([
        'A' => 14, 'B' => 14, 'C' => 17, 'D' => 17, 'E' => 17,
        'F' => 18, 'G' => 18, 'H' => 48, 'I' => 22,
    ] as $columna => $ancho) {
        $sheet->getColumnDimension($columna)->setWidth($ancho);
    }

    $sheet->freezePane('A10');
    $sheet->setAutoFilter('A9:I' . max(9, $filaTotal - 1));

    $nombre = 'SIGECOM_Reporte_individual_' .
        preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $vehiculo->codigo) . '_' .
        now()->format('Ymd_His') . '.xlsx';

    $this->agregarNotasExcel($spreadsheet, $request);
    return $this->descargarExcel($spreadsheet, $nombre, 'sigecom_individual_');
}

    public function porApertura(Request $request)
{
    $this->quitarFiltrosRetiradosPorApertura($request);
    $consulta = $this->consultaConsumo($request, incluirApertura: true)->with([
        'vehiculo.unidad',
        'tipoCombustible',
        'periodo',
        'aperturaProgramatica.fuenteFinanciamiento',
        'aperturaProgramatica.organismoFinanciador',
        'estacionServicio',
    ]);
    if ($request->filled('apertura_programatica_id')) {
        $consulta->where(
            'apertura_programatica_id',
            $request->apertura_programatica_id
        );
    }


    $vales = $consulta
        ->orderBy('apertura_programatica_id')
        ->orderBy('fecha_consumo_reporte')
        ->get();

   $reporte = ConsumoReporte::aperturas($vales);

    $totalVales = $vales->count();

    $totalVehiculos = $vales
        ->map(fn($v)=>\App\Support\ConsolidacionVehiculos::claveVale($v))
        ->filter()
        ->unique()
        ->count();

    $totalLitros = ConsumoReporte::sumar($vales, 'cantidad_litros');

    $totalMonto = ConsumoReporte::sumar($vales, 'total');

    return view('reportes.aperturas', compact(
        'vales',
        'reporte',
        'totalVales',
        'totalVehiculos',
        'totalLitros',
        'totalMonto'
    ));
}
    public function consumoExcel(Request $request)
    {
        $request->validate([
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'unidad_id' => ['nullable', 'integer', 'exists:unidades,id'],
        ]);

        $consulta = $this->consultaConsumoGeneral($request)->with([
            'vehiculo.unidad',
            'tipoCombustible',
        ]);


        $vales = $consulta
            ->orderByDesc('fecha_consumo_reporte')
            ->orderByDesc('numero_vale')
            ->get();

        $resumenUnidades = ConsumoReporte::resumenUnidades($vales);
    $resumenInstitucional = ConsumoReporte::resumenInstitucional($vales);

        $totalVales = $vales->count();
        $totalVehiculos = $vales->pluck('vehiculo_id')->filter()->unique()->count();
        $totalLitros = ConsumoReporte::sumar($vales, 'cantidad_litros');
        $totalMonto = ConsumoReporte::sumar($vales, 'total');
        $totalGasolina = ConsumoReporte::sumar($resumenUnidades, 'gasolina');
        $totalDiesel = ConsumoReporte::sumar($resumenUnidades, 'diesel');
        $totalOtros = ConsumoReporte::sumar($resumenUnidades, 'otros');

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $sheet->setTitle('Reporte General');
        $desglose = $spreadsheet->createSheet();
        $desglose->setTitle('Institución y período');
        ConsumoReporte::filaExcel($desglose, 1, ConsumoReporte::COLUMNAS_INSTITUCIONALES);
        foreach ($resumenInstitucional as $indice => $filaInstitucional) {
            ConsumoReporte::filaExcel($desglose, $indice + 2, $filaInstitucional, [4, 5, 6]);
        }
        if ($resumenInstitucional->isNotEmpty()) {
            $ultimaFila = $resumenInstitucional->count() + 1;
            $desglose->getStyle("E2:E{$ultimaFila}")->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_LITROS);
            $desglose->getStyle("F2:F{$ultimaFila}")->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_IMPORTE);
        }
        foreach (range('A', 'F') as $columna) {
            $desglose->getColumnDimension($columna)->setAutoSize(true);
        }
        $desglose->getStyle('A1:F1')->getFont()->setBold(true);
        $desglose->freezePane('A2');

        $sheet->mergeCells('A1:H1');
        $sheet->setCellValue(
            'A1',
            'SECRETARÍA MUNICIPAL DE FINANZAS Y ADMINISTRACIÓN - DIRECCIÓN ADMINISTRATIVA'
        );

        $sheet->mergeCells('A2:H2');
        $sheet->setCellValue(
            'A2',
            'REPORTE GENERAL DE CONSUMO DE COMBUSTIBLE'
        );

        $sheet->getStyle('A1')->getFont()
            ->setBold(true)
            ->setSize(14);

        $sheet->getStyle('A2')->getFont()
            ->setBold(true)
            ->setSize(12);

        $sheet->getStyle('A1:H2')
            ->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A4', 'VALES UTILIZADOS');
        $sheet->setCellValue('B4', 'VEHÍCULOS');
        $sheet->setCellValue('C4', 'COMBUSTIBLE CONSUMIDO (L)');
        $sheet->setCellValue('D4', 'MONTO TOTAL (Bs)');

        ConsumoReporte::filaExcel($sheet, 5, [$totalVales, $totalVehiculos, $totalLitros, $totalMonto], [1, 2, 3, 4]);

        $filaCabecera = 7;

        $encabezados = [
            'A' => 'UNIDAD',
            'B' => 'VEHÍCULOS',
            'C' => 'VALES',
            'D' => 'GASOLINA (L)',
            'E' => 'DIÉSEL (L)',
            'F' => 'OTROS (L)',
            'G' => 'TOTAL LITROS',
            'H' => 'MONTO TOTAL (Bs)',
        ];

        foreach ($encabezados as $columna => $titulo) {
            $sheet->setCellValue(
                $columna . $filaCabecera,
                $titulo
            );
        }

        $fila = 8;

        if ($resumenUnidades->isEmpty()) {
            $sheet->setCellValue('A' . $fila++, 'Sin registros');
            $desglose->setCellValue('A2', 'Sin registros');
        }
        foreach ($resumenUnidades as $registro) {
            ConsumoReporte::filaExcel($sheet, $fila++, [
                $registro->unidad, $registro->vehiculos, $registro->vales,
                $registro->gasolina, $registro->diesel, $registro->otros,
                $registro->litros, $registro->total,
            ], range(2, 8));
        }

        ConsumoReporte::filaExcel($sheet, $fila, [
            'TOTAL GENERAL', $totalVehiculos, $totalVales,
            $totalGasolina, $totalDiesel, $totalOtros, $totalLitros, $totalMonto,
        ], range(2, 8));

        $estiloEncabezado = [
            'font' => [
                'bold' => true,
                'color' => [
                    'rgb' => 'FFFFFF',
                ],
            ],

            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => [
                    'rgb' => '08712F',
                ],
            ],

            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],

            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                ],
            ],
        ];

        $sheet->getStyle('A4:D4')
            ->applyFromArray($estiloEncabezado);

        $sheet->getStyle('A7:H7')
            ->applyFromArray($estiloEncabezado);

        $sheet->getStyle('A5:D5')
            ->getBorders()
            ->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN);

        $sheet->getStyle('A8:H' . $fila)
            ->getBorders()
            ->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN);

        $sheet->getStyle('A' . $fila . ':H' . $fila)
            ->getFont()
            ->setBold(true);

        $sheet->getStyle('A' . $fila . ':H' . $fila)
            ->getFill()
            ->setFillType(Fill::FILL_SOLID)
            ->getStartColor()
            ->setRGB('E7F4EB');

        $sheet->getStyle('C5')->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_LITROS);
        $sheet->getStyle('D5')
            ->getNumberFormat()
            ->setFormatCode(FormatoCombustible::EXCEL_IMPORTE);

        if ($fila >= 8) {
            $sheet->getStyle('D8:G' . $fila)
                ->getNumberFormat()
                ->setFormatCode(FormatoCombustible::EXCEL_LITROS);
            $sheet->getStyle('H8:H' . $fila)
                ->getNumberFormat()
                ->setFormatCode(FormatoCombustible::EXCEL_IMPORTE);
        }

        $sheet->getColumnDimension('A')->setWidth(45);
        $sheet->getColumnDimension('B')->setWidth(14);
        $sheet->getColumnDimension('C')->setWidth(14);
        $sheet->getColumnDimension('D')->setWidth(18);
        $sheet->getColumnDimension('E')->setWidth(18);
        $sheet->getColumnDimension('F')->setWidth(18);
        $sheet->getColumnDimension('G')->setWidth(18);
        $sheet->getColumnDimension('H')->setWidth(22);

        $sheet->freezePane('A8');

        if ($fila > 8) {
            $sheet->setAutoFilter(
                'A7:H' . ($fila - 1)
            );
        }

        $nombre =
            'SIGECOM_Reporte_general_consumo_' .
            now()->format('Ymd_His') .
            '.xlsx';

        $this->agregarNotasExcel($spreadsheet, $request);
        $rutaTemporal =
            tempnam(
                sys_get_temp_dir(),
                'sigecom_excel_'
            );

        $writer = new Xlsx($spreadsheet);

        $writer->save($rutaTemporal);

        $spreadsheet->disconnectWorksheets();

        unset($spreadsheet);

        return response()
            ->download(
                $rutaTemporal,
                $nombre,
                [
                    'Content-Type' =>
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]
            )
            ->deleteFileAfterSend(true);    }

    public function vehiculosExcel(Request $request)
{
        $this->quitarFiltrosRetiradosPorVehiculo($request);
        $request->validate([
            'observaciones' => ['nullable', 'string', 'max:2000'],
        ]);

        $consulta = $this->consultaConsumo($request, incluirApertura: true)->whereNotNull('vehiculo_id')->with([
            'vehiculo.unidad',
            'tipoCombustible',
            'aperturaProgramatica.fuenteFinanciamiento',
            'aperturaProgramatica.organismoFinanciador',
    ]);

    $vales = $consulta
        ->orderBy('vehiculo_id')
        ->orderBy('fecha_consumo_reporte')
        ->orderBy('numero_vale')
        ->get();
    $reporte = \App\Support\ConsolidacionVehiculos::preparar($vales, $request);
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    $sheet->setTitle('Vehiculos');
    $sheet->mergeCells('A1:N1');
    $sheet->setCellValue(
        'A1',
        'SECRETARIA MUNICIPAL DE FINANZAS Y ADMINISTRACION - DIRECCION ADMINISTRATIVA'
    );

    $sheet->mergeCells('A2:N2');
    $sheet->setCellValue(
        'A2',
        'REPORTE ASIGNACION DE COMBUSTIBLE POR VEHICULO'
    );

    $sheet->mergeCells('A3:N3');
    $sheet->setCellValue(
        'A3',
        'DETALLE DE ASIGNACION DE COMBUSTIBLE'
    );
    $etiquetas = $this->etiquetasReporteVehiculos($request);
    $sheet->mergeCells('A4:N4');
    $sheet->setCellValue(
        'A4',
        'PERÍODO: ' . $etiquetas['periodo']
            . ' | ÁMBITO: ' . $etiquetas['ambito']
            . ' | COMBUSTIBLE: ' . $etiquetas['combustible']
    );
    $encabezados = [
        'N°',
        'CODIGO DE VEHICULO',
        'PLACA',
        'PRESENTACION PARTE DIARIO',
        'TIPO DE VEHICULO',
        'AP. PROGR.',
        'FF',
        'OF',
        'CANTIDAD LITROS',
        'P. U. (BS/LITRO)',
        'PRECIO TOTAL (BS)',
        'PERIODO',
        'N.º VALE',
        'COMBUSTIBLE / INSTITUCION',
        'UNIDAD',
        'CANTIDAD DE CARGAS',
    ];

    $sheet->fromArray(
        $encabezados,
        null,
        'A5'
    );
    $fila = 6;

    if ($reporte->isEmpty()) {
        $sheet->setCellValue('A' . $fila++, 'Sin registros');
    }
    foreach ($reporte as $indice => $registro) {
        ConsumoReporte::filaExcel($sheet, $fila, [
            $indice + 1, $registro->codigo, $registro->placa, $registro->parte_diario,
            $registro->tipo_vehiculo, $registro->apertura, $registro->fuente, $registro->organismo,
            $registro->litros, $registro->precio_unitario, $registro->total,
            $registro->periodo, $registro->numero_vale_formateado,
            $registro->combustible.' · '.$registro->institucion,
            $registro->unidad, $registro->cantidad_cargas,
        ], [1, 9, 10, 11, 16]);
        $fila++;
    }
    $filaTotal = $fila;

    $sheet->setCellValue(
        'H' . $filaTotal,
        'TOTAL'
    );

    $sheet->setCellValueExplicit(
        'I' . $filaTotal,
        ConsumoReporte::sumar($vales, 'cantidad_litros')
    , \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);

    $sheet->setCellValueExplicit(
        'K' . $filaTotal,
        ConsumoReporte::sumar($vales, 'total')
    , \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);
    $sheet->getStyle('A1:N1')->getFont()
        ->setBold(true)
        ->setSize(14);

    $sheet->getStyle('A2:N3')->getFont()
        ->setBold(true)
        ->setSize(12);

    $sheet->getStyle('A1:N3')
        ->getAlignment()
        ->setHorizontal(Alignment::HORIZONTAL_CENTER)
        ->setVertical(Alignment::VERTICAL_CENTER);
    $sheet->getStyle('A5:P5')->getFont()
        ->setBold(true);

    $sheet->getStyle('A5:P5')
        ->getAlignment()
        ->setHorizontal(Alignment::HORIZONTAL_CENTER)
        ->setVertical(Alignment::VERTICAL_CENTER)
        ->setWrapText(true);

    $sheet->getStyle('A5:P5')
        ->getFill()
        ->setFillType(Fill::FILL_SOLID)
        ->getStartColor()
        ->setARGB('FFEAF4EF');
    $sheet->getStyle(
        'A5:P' . $filaTotal
    )->getBorders()->getAllBorders()
        ->setBorderStyle(Border::BORDER_THIN);
    $sheet->getStyle(
        'H' . $filaTotal . ':K' . $filaTotal
    )->getFont()->setBold(true);

    $sheet->getStyle(
        'H' . $filaTotal . ':K' . $filaTotal
    )->getFill()
        ->setFillType(Fill::FILL_SOLID)
        ->getStartColor()
        ->setARGB('FFEAF4EF');
    if ($filaTotal > 6) {
        $sheet->getStyle('I6:I' . ($filaTotal - 1))->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_LITROS);
        $sheet->getStyle('J6:J' . ($filaTotal - 1))->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_PRECIO);
        $sheet->getStyle('K6:K' . ($filaTotal - 1))->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_IMPORTE);
    }

    $sheet->getStyle(
        'I' . $filaTotal
    )->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_LITROS);

    $sheet->getStyle(
        'K' . $filaTotal
    )->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_IMPORTE);
    $anchos = [
        'A' => 8,
        'B' => 18,
        'C' => 18,
        'D' => 28,
        'E' => 24,
        'F' => 16,
        'G' => 16,
        'H' => 16,
        'I' => 20,
        'J' => 20,
        'K' => 20,
        'L' => 16,
        'M' => 14,
        'N' => 20,
        'O' => 30,
        'P' => 18,
    ];

    foreach ($anchos as $columna => $ancho) {
        $sheet->getColumnDimension($columna)
            ->setWidth($ancho);
    }

    $sheet->freezePane('A6');

    $ultimaFilaDatos = max(5, $filaTotal - 1);

    $sheet->setAutoFilter(
        'A5:P' . $ultimaFilaDatos
    );
    $observaciones = trim((string) $request->input('observaciones', ''));
    if ($observaciones !== '') {
        $filaObservaciones = $filaTotal + 2;
        $sheet->mergeCells('A' . $filaObservaciones . ':N' . $filaObservaciones);
        $sheet->setCellValue('A' . $filaObservaciones, 'OBSERVACIONES: ' . $observaciones);
        $sheet->getStyle('A' . $filaObservaciones)->getAlignment()->setWrapText(true);
    }
    $nombre =
        'SIGECOM_Reporte_por_vehiculo_' .
        now()->format('Ymd_His') .
        '.xlsx';

    $tmp = tempnam(
        sys_get_temp_dir(),
        'sigecom_vehiculos_'
    );

    $writer = new Xlsx($spreadsheet);
    $writer->save($tmp);

    return response()
        ->download(
            $tmp,
            $nombre,
            [
                'Content-Type' =>
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]
        )
        ->deleteFileAfterSend(true);
}

public function vehiculosPdf(Request $request)
{
    $this->quitarFiltrosRetiradosPorVehiculo($request);
    $request->validate([
        'observaciones' => ['nullable', 'string', 'max:2000'],
    ]);

    $consulta = $this->consultaConsumo($request, incluirApertura: true)->whereNotNull('vehiculo_id')->with([
        'vehiculo.unidad',
        'tipoCombustible',
        'aperturaProgramatica.fuenteFinanciamiento',
        'aperturaProgramatica.organismoFinanciador',
    ]);


    $vales = $consulta
        ->orderBy('vehiculo_id')
        ->orderBy('fecha_consumo_reporte')
        ->orderBy('numero_vale')
        ->get();

    $reporte = \App\Support\ConsolidacionVehiculos::preparar($vales, $request);
    $totalLitros = ConsumoReporte::sumar($reporte, 'litros');
    $totalMonto = ConsumoReporte::sumar($reporte, 'total');
    $etiquetas = $this->etiquetasReporteVehiculos($request);

    $logoSacaba = null;
    $logoChapare = null;

    $logoSacabaPath = public_path('images/logo-sacaba.jpg');
    $logoChaparePath = public_path('images/logo-chapare.png');

    if (file_exists($logoSacabaPath)) {
        $logoSacaba =
            'data:image/jpeg;base64,' .
            base64_encode(
                file_get_contents($logoSacabaPath)
            );
    }

    if (file_exists($logoChaparePath)) {
        $logoChapare =
            'data:image/png;base64,' .
            base64_encode(
                file_get_contents($logoChaparePath)
            );
    }

    $observaciones = trim((string) $request->input('observaciones', ''));

    $pdf = Pdf::loadView(
        'reportes.pdf.vehiculos',
        compact(
            'reporte',
            'totalLitros',
            'totalMonto',
            'logoSacaba',
            'logoChapare',
            'observaciones',
            'etiquetas'
        )
    );

    $pdf->setPaper('letter', 'landscape');

    return $pdf->download(
        'Reporte_por_vehiculo_' .
        now()->format('Y-m-d')  .
        '.pdf'
    );
}
public function aperturasExcel(Request $request)
{
    $this->quitarFiltrosRetiradosPorApertura($request);
    $consulta = $this->consultaConsumo($request, incluirApertura: true)->with([
        'vehiculo.unidad',
        'aperturaProgramatica.fuenteFinanciamiento',
        'aperturaProgramatica.organismoFinanciador',
    ]);

    $consulta
        ->when(
            $request->filled('apertura_programatica_id'),
            fn ($q) => $q->where(
                'apertura_programatica_id',
                $request->apertura_programatica_id
            )
        );

    $vales = $consulta
        ->orderBy('apertura_programatica_id')
        ->orderBy('fecha_consumo_reporte')
        ->get();
    $reporte = ConsumoReporte::aperturas($vales);
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    $sheet->setTitle('Aperturas');
    $sheet->mergeCells('A1:J1');
    $sheet->setCellValue(
        'A1',
        'SECRETARIA MUNICIPAL DE FINANZAS Y ADMINISTRACION - DIRECCION ADMINISTRATIVA'
    );

    $sheet->mergeCells('A2:G2');
    $sheet->setCellValue(
        'A2',
        'REPORTE ASIGNACIÓN DE COMBUSTIBLE POR APERTURA PROGRAMÁTICA'
    );

    $sheet->mergeCells('A3:G3');
    $sheet->setCellValue(
        'A3',
        'DETALLE DE ASIGNACIÓN DE COMBUSTIBLE'
    );
    $encabezados = [
        'APERTURA PROGRAMÁTICA',
        'FF',
        'OF',
        'NOMBRE DE LA UNIDAD O PROYECTO',
        'CANTIDAD LITROS',
        'PRECIO UNITARIO (Bs./Litro)',
        'PRECIO TOTAL (Bs.)', 'COMBUSTIBLE', 'PERIODO', 'INSTITUCION',
    ];

    $sheet->fromArray(
        $encabezados,
        null,
        'A5'
    );
    $fila = 6;

    if ($reporte->isEmpty()) {
        $sheet->setCellValue('A' . $fila++, 'Sin registros');
    }
    foreach ($reporte as $dato) {
        ConsumoReporte::filaExcel($sheet, $fila, [$dato->apertura,
            $dato->fuente,
            $dato->organismo,
            $dato->unidad,
            $dato->litros,
            $dato->precio_unitario,
            $dato->total, $dato->combustible, $dato->periodo, $dato->institucion,
        ], [5, 6, 7]);

        $fila++;
    }
    $filaTotal = $fila;

    $sheet->setCellValue(
        'D' . $filaTotal,
        'TOTAL'
    );

    $sheet->setCellValueExplicit(
        'E' . $filaTotal,
        ConsumoReporte::sumar($reporte, 'litros')
    , \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);

    $sheet->setCellValueExplicit(
        'G' . $filaTotal,
        ConsumoReporte::sumar($reporte, 'total')
    , \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_NUMERIC);
    $sheet->getStyle('A1:J1')
        ->getFont()
        ->setBold(true)
        ->setSize(14);

    $sheet->getStyle('A2:G3')
        ->getFont()
        ->setBold(true)
        ->setSize(12);

    $sheet->getStyle('A1:J3')
        ->getAlignment()
        ->setHorizontal(Alignment::HORIZONTAL_CENTER)
        ->setVertical(Alignment::VERTICAL_CENTER);
    $sheet->getStyle('A5:G5')
        ->getFont()
        ->setBold(true);

    $sheet->getStyle('A5:G5')
        ->getAlignment()
        ->setHorizontal(Alignment::HORIZONTAL_CENTER)
        ->setVertical(Alignment::VERTICAL_CENTER)
        ->setWrapText(true);

    $sheet->getStyle('A5:G5')
        ->getFill()
        ->setFillType(Fill::FILL_SOLID)
        ->getStartColor()
        ->setARGB('FFEAF4EF');
    $sheet->getStyle(
        'A5:J' . $filaTotal
    )
        ->getBorders()
        ->getAllBorders()
        ->setBorderStyle(Border::BORDER_THIN);
    $sheet->getStyle(
        'D' . $filaTotal . ':G' . $filaTotal
    )
        ->getFont()
        ->setBold(true);

    $sheet->getStyle(
        'D' . $filaTotal . ':G' . $filaTotal
    )
        ->getFill()
        ->setFillType(Fill::FILL_SOLID)
        ->getStartColor()
        ->setARGB('FFEAF4EF');
    if ($filaTotal > 6) {
        $sheet->getStyle('E6:E' . ($filaTotal - 1))->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_LITROS);
        $sheet->getStyle('F6:F' . ($filaTotal - 1))->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_PRECIO);
        $sheet->getStyle('G6:G' . ($filaTotal - 1))->getNumberFormat()->setFormatCode(FormatoCombustible::EXCEL_IMPORTE);
    }

    $sheet->getStyle(
        'E' . $filaTotal
    )
        ->getNumberFormat()
        ->setFormatCode(FormatoCombustible::EXCEL_LITROS);

    $sheet->getStyle(
        'G' . $filaTotal
    )
        ->getNumberFormat()
        ->setFormatCode(FormatoCombustible::EXCEL_IMPORTE);
    $anchos = [
        'A' => 28,
        'B' => 12,
        'C' => 12,
        'D' => 45,
        'E' => 22,
        'F' => 25,
        'G' => 22,
        'H' => 20,
        'I' => 14,
        'J' => 16,
    ];

    foreach ($anchos as $columna => $ancho) {
        $sheet->getColumnDimension($columna)
            ->setWidth($ancho);
    }
    $sheet->freezePane('A6');

    $ultimaFilaDatos = max(
        5,
        $filaTotal - 1
    );

    $sheet->setAutoFilter(
        'A5:J' . $ultimaFilaDatos
    );
    $nombre =
        'SIGECOM_Reporte_por_apertura_' .
        now()->format('Ymd_His') .
        '.xlsx';

    $this->agregarNotasExcel($spreadsheet, $request);
    $tmp = tempnam(
        sys_get_temp_dir(),
        'sigecom_aperturas_'
    );

    $writer = new Xlsx($spreadsheet);
    $writer->save($tmp);

    return response()
        ->download(
            $tmp,
            $nombre,
            [
                'Content-Type' =>
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]
        )
        ->deleteFileAfterSend(true);
}
    public function aperturasPdf(Request $request)
{
    $this->quitarFiltrosRetiradosPorApertura($request);
    $consulta = $this->consultaConsumo($request, incluirApertura: true)->with([
        'vehiculo.unidad',
        'tipoCombustible',
        'periodo',
        'aperturaProgramatica.fuenteFinanciamiento',
        'aperturaProgramatica.organismoFinanciador',
        'estacionServicio',
    ]);
    if ($request->filled('apertura_programatica_id')) {
        $consulta->where(
            'apertura_programatica_id',
            $request->apertura_programatica_id
        );
    }


    $vales = $consulta
        ->orderBy('apertura_programatica_id')
        ->orderBy('fecha_consumo_reporte')
        ->get();

    $reporte = ConsumoReporte::aperturas($vales);

    $totalLitros = ConsumoReporte::sumar($reporte, 'litros');
    $totalMonto = ConsumoReporte::sumar($reporte, 'total');
    $textoInforme = trim((string) $request->input('texto_informe', ''));
    $notaReporte = trim((string) $request->input('nota_reporte', ''));
    $cierreReporte = trim((string) $request->input('cierre_reporte', 'Atentamente.'));

    $logoSacabaPath = public_path('images/logo-sacaba.jpg');
$logoChaparePath = public_path('images/logo-chapare.png');

$logoSacaba = file_exists($logoSacabaPath)
    ? 'data:image/jpeg;base64,' . base64_encode(file_get_contents($logoSacabaPath))
    : null;

$logoChapare = file_exists($logoChaparePath)
    ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoChaparePath))
    : null;

    $pdf = Pdf::loadView('reportes.pdf.aperturas', compact(
    'reporte',
    'totalLitros',
    'totalMonto',
    'textoInforme',
    'notaReporte',
    'cierreReporte',
    'logoSacaba',
    'logoChapare'
));
    $pdf->setPaper('letter', 'landscape');

    return $pdf->download(
        'reporte_aperturas_' . now()->format('Y-m-d') . '.pdf'
    );
}


    private function agregarNotasExcel(Spreadsheet $libro, Request $request): void
    {
        $campos = [
            'verificacion' => 'Verificación de carga GAMS',
            'observaciones' => 'Observaciones',
            'texto_superior' => 'Texto inicial',
            'texto_inferior' => 'Texto final',
            'texto_informe' => 'Texto del informe',
            'nota_reporte' => 'Nota',
            'cierre_reporte' => 'Cierre',
        ];
        $notas = array_filter($request->only(array_keys($campos)), fn ($texto) => is_string($texto) && trim($texto) !== '');
        if ($notas === []) {
            return;
        }

        $hoja = $libro->createSheet();
        $hoja->setTitle('Notas del reporte');
        $hoja->getColumnDimension('A')->setWidth(24);
        $hoja->getColumnDimension('B')->setWidth(100);
        $hoja->getStyle('B:B')->getAlignment()->setWrapText(true);
        $fila = 1;
        foreach ($notas as $campo => $texto) {
            ConsumoReporte::filaExcel($hoja, $fila++, [$campos[$campo], $texto]);
        }
        $libro->setActiveSheetIndex(0);
    }

    private function descargarExcel(Spreadsheet $spreadsheet, string $nombre, string $prefijo)
    {
        $rutaTemporal = tempnam(sys_get_temp_dir(), $prefijo);
        $writer = new Xlsx($spreadsheet);
        $writer->save($rutaTemporal);
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return response()
            ->download($rutaTemporal, $nombre, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ])
            ->deleteFileAfterSend(true);
    }

}
