@extends(request()->boolean('fragment') ? 'reportes.layouts.fragmento' : 'layouts.app')
@include('reportes.partials.auto-print')

@section('title', 'Reporte por apertura programática')

@push('styles')
<style>
    .reporte-card {
        border: 1px solid #d6e2da;
        border-radius: 12px;
        background: #ffffff;
    }

    .reporte-titulo {
        color: #174c2b;
        font-weight: 700;
    }

    .resumen-card {
        border: 1px solid #d6e2da;
        border-radius: 10px;
        background: #f8fbf9;
        padding: 16px;
        height: 100%;
    }

    .resumen-card small {
        color: #6c757d;
    }

    .resumen-card h4 {
        color: #174c2b;
        margin: 5px 0 0;
        font-weight: 700;
    }

    .btn-verde {
        background: #198754;
        border-color: #198754;
        color: white;
    }

    .btn-verde:hover {
        background: #157347;
        color: white;
    }

    /* REPORTE INSTITUCIONAL */
    .documento-reporte {
        background: #ffffff;
        border: 1px solid #d6e2da;
        border-radius: 12px;
        padding: 25px;
    }

    .encabezado-reporte {
        height: 2.5cm;
        min-height: 2.5cm;
        position: relative;
        display: flex;
        align-items: center;
        justify-content: center;
        border-bottom: 2px solid #174c2b;
        margin-bottom: 12px;
        padding: 0 1.8cm 0 3.8cm;
    }

    .sig-report .logo-sacaba,
    .sig-report .logo-chapare {
        position: absolute;
        top: 50%;
        width: auto;
        height: auto;
        object-fit: contain;
        transform: translateY(-50%);
    }

    .sig-report .logo-sacaba {
        left: 0;
        max-width: 3.5cm;
        max-height: 1.2cm;
        object-position: left center;
    }

    .sig-report .logo-chapare {
        right: 0;
        max-width: 1.4cm;
        max-height: 1.4cm;
    }

.encabezado-centro {
    width: 100%;
    text-align: center;
    color: #1f2937;
    line-height: 1.3;
}

.encabezado-centro .secretaria {
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
}

.encabezado-centro .direccion {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    margin-top: 4px;
}

    .fecha-reporte {
        text-align: right;
        font-size: 10px;
        margin-bottom: 10px;
    }

    .titulo-documento {
        text-align: center;
        font-weight: 700;
        font-size: 13px;
        text-transform: uppercase;
        margin: 8px 0 5px;
    }

    .subtitulo-documento {
        text-align: center;
        font-weight: 600;
        font-size: 11px;
        text-transform: uppercase;
        margin-bottom: 12px;
    }

    .detalle-asignacion {
        font-weight: 700;
        margin-bottom: 8px;
    }

    .tabla-reporte {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
        margin-bottom: 15px;
    }

    .tabla-reporte th {
        background: #eaf7ee;
        color: #174c2b;
        font-weight: 700;
        border: 1px solid #9ca3af;
        vertical-align: middle;
        text-align: center;
        padding: 8px 6px;
        font-size: 12px;
    }

    .tabla-reporte td {
        border: 1px solid #9ca3af;
        vertical-align: middle;
        padding: 8px 6px;
        font-size: 12px;
    }

    .tabla-reporte tbody tr:hover td {
        background: #f3faf5;
    }

    .tabla-reporte .numero {
        text-align: right;
        white-space: nowrap;
    }

    .tabla-reporte .centro {
        text-align: center;
    }

    .fila-total td {
        font-weight: 700;
        background: #f1f5f2;
    }

    .texto-inferior {
        margin-top: 22px;
        font-size: 12px;
        line-height: 1.6;
        text-align: justify;
    }

    .nota-reporte {
        margin-top: 14px;
        font-size: 12px;
    }

    .atentamente {
        margin-top: 25px;
        font-size: 12px;
    }

    .sig-report.reporte-apertura-policia .encabezado-reporte {
        height: 2.5cm;
        min-height: 2.5cm;
        margin-bottom: 10px;
        padding: 0 1.8cm 0 3.8cm;
    }

    .sig-report.reporte-apertura-policia .logo-sacaba {
        width: auto !important;
        height: auto !important;
        max-width: 3.5cm !important;
        max-height: 1.2cm !important;
    }

    .sig-report.reporte-apertura-policia .logo-chapare {
        width: auto !important;
        height: auto !important;
        max-width: 1.4cm !important;
        max-height: 1.4cm !important;
    }

    .sig-report.reporte-apertura-policia .encabezado-centro .secretaria {
        font-size: 12px;
    }

    .sig-report.reporte-apertura-policia .encabezado-centro .direccion {
        font-size: 11px;
    }

    .sig-report.reporte-apertura-policia .fecha-reporte {
        margin-bottom: 8px;
        font-size: 10px;
    }

    .sig-report.reporte-apertura-policia .titulo-documento {
        margin-top: 6px;
        font-size: 13px;
    }

    .sig-report.reporte-apertura-policia .subtitulo-documento {
        margin-bottom: 10px;
        font-size: 11px;
    }

    .sig-report.reporte-apertura-policia .tabla-reporte th,
    .sig-report.reporte-apertura-policia .tabla-reporte td {
        padding: 5px 4px;
        font-size: 10px;
    }

    @media print {

        @page {
            size: Letter landscape;
            margin: 0.8cm;
        }

        .no-print,
        .menu-lateral,
        .barra-superior {
            display: none !important;
        }

        .pagina {
            margin-left: 0 !important;
        }

        .contenido,
        .container-fluid {
            padding: 0 !important;
            margin: 0 !important;
            max-width: none !important;
            width: 100% !important;
        }

        body {
            background: #ffffff !important;
            font-size: 10px;
        }

        .documento-reporte {
            border: none !important;
            border-radius: 0 !important;
            padding: 0 !important;
            box-shadow: none !important;
        }

        .encabezado-reporte {
            height: 2.5cm;
            min-height: 2.5cm;
        }

        .sig-report.reporte-apertura-policia .encabezado-reporte {
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .sig-report.reporte-apertura-policia .logo-sacaba {
            max-width: 3.5cm !important;
            max-height: 1.2cm !important;
        }

        .sig-report.reporte-apertura-policia .logo-chapare {
            max-width: 1.4cm !important;
            max-height: 1.4cm !important;
        }

        .tabla-reporte {
            width: 100% !important;
            table-layout: fixed;
        }

        .tabla-reporte th,
        .tabla-reporte td {
            padding: 5px 4px !important;
            font-size: 9px !important;
            white-space: normal !important;
            word-break: normal;
        }

        .tabla-reporte thead {
            display: table-header-group;
        }

        .tabla-reporte tr {
            page-break-inside: avoid;
        }

        .texto-inferior,
        .nota-reporte,
        .atentamente {
            font-size: 10px;
        }
    }
</style>
@endpush

@include('reportes.partials.impresion-carta')
@section('content')
<div class="sig-report {{ request('ambito') === 'policia' ? 'reporte-apertura-policia' : '' }}">
@include('reportes.partials.observaciones')
@include('reportes.partials.revision')

<div class="d-flex justify-content-end gap-2 flex-wrap mb-3 no-print">


    <a href="{{ route('reportes.aperturas.excel', request()->query()) }}"
       class="btn btn-outline-success">
        <i class="bi bi-file-earmark-excel me-1"></i>
        Excel
    </a>

    <button type="button"
            onclick="window.print()"
            class="btn btn-outline-success">
        <i class="bi bi-printer me-1"></i>
        Imprimir
    </button>

    <button type="button"
        class="btn btn-danger"
        onclick="exportarPdf()">
    <i class="bi bi-file-earmark-pdf me-1"></i>
    Exportar PDF
</button>

</div>

<div class="container-fluid">

    {{-- TÍTULO DE LA PANTALLA --}}
    <div class="mb-4 no-print">

        <h3 class="reporte-titulo mb-1">
            <i class="bi bi-diagram-3 me-2"></i>
            Reporte por apertura programática
        </h3>

        <p class="text-muted mb-0">
            Consulta el consumo de combustible registrado por apertura programática.
        </p>

    </div>


    @unless(request()->boolean('fragment') || request()->boolean('imprimir'))
        <a class="btn btn-outline-success mb-3 no-print"
           href="{{ route('reportes.index', ['seleccionar' => 'apertura'] + request()->only(['tipo_combustible_id', 'periodicidad', 'mes', 'anio', 'fecha_inicio', 'fecha_fin', 'apertura_programatica_id'])) }}">
            Modificar filtros
        </a>
    @endunless


    {{-- RESUMEN EN PANTALLA --}}
    <div class="row g-3 mb-4 no-print">

        <div class="col-md-3">
            <div class="resumen-card">
                <small>Vehículos atendidos</small>
                <h4>
                    {{ \App\Support\FormatoCombustible::decimal($totalVehiculos, 0) }}
                </h4>
            </div>
        </div>

        <div class="col-md-3">
            <div class="resumen-card">
                <small>Vales utilizados</small>
                <h4>
                    {{ \App\Support\FormatoCombustible::decimal($totalVales, 0) }}
                </h4>
            </div>
        </div>

        <div class="col-md-3">
            <div class="resumen-card">
                <small>Total de litros</small>
                <h4>
                    {{ \App\Support\FormatoCombustible::litros($totalLitros, 'No registrado') }}
                </h4>
            </div>
        </div>

        <div class="col-md-3">
            <div class="resumen-card">
                <small>Monto total</small>
                <h4>
                    {{ \App\Support\FormatoCombustible::importe($totalMonto, 'No registrado') }}
                </h4>
            </div>
        </div>

    </div>

   {{-- TEXTOS PERSONALIZABLES DEL REPORTE --}}
<div class="card reporte-card shadow-sm mb-4 no-print">
    <div class="card-body">

        <h5 class="reporte-titulo mb-3">
            <i class="bi bi-pencil-square me-2"></i>
            Texto del documento
        </h5>

        <div class="mb-3">
            <label class="form-label fw-semibold">
                Texto del informe
            </label>

            <textarea
                id="textoInformeInput"
                class="form-control"
                rows="3"
                placeholder="Escriba el texto que acompañará al reporte..."
                oninput="actualizarTextosReporte()">{{ request('texto_informe', '') }}</textarea>
        </div>

        <div class="mb-3">
            <label class="form-label fw-semibold">
                Nota
            </label>

            <textarea
                id="notaReporteInput"
                class="form-control"
                rows="2"
                placeholder="Escriba una nota si corresponde..."
                oninput="actualizarTextosReporte()">{{ request('nota_reporte', '') }}</textarea>

            <small class="text-muted">
                Opcional. Si se deja vacío, no aparecerá en el documento.
            </small>
        </div>

        <div>
            <label class="form-label fw-semibold">
                Cierre
            </label>

            <input
                type="text"
                id="cierreReporteInput"
                class="form-control"
                value="{{ request('cierre_reporte', 'Atentamente.') }}"
                oninput="actualizarTextosReporte()">
        </div>

    </div>
</div>

        {{-- ENCABEZADO INSTITUCIONAL --}}
        <div class="encabezado-reporte">

           <img
    src="{{ asset('images/logo-sacaba.jpg') }}"
    class="logo-sacaba"
    alt="Gobierno Autónomo Municipal de Sacaba"
>

<img
    src="{{ asset('images/logo-chapare.png') }}"
    class="logo-chapare"
    alt="Provincia Chapare"
>

            <div class="encabezado-centro">

                <div class="secretaria">
                    Secretaría Municipal de Finanzas y Administración
                </div>

                <div class="direccion">
                    Dirección Administrativa
                </div>

            </div>

        </div>


        {{-- FECHA --}}
        <div class="fecha-reporte">

            Sacaba,
            {{ now()->locale('es')->translatedFormat('d \d\e F \d\e Y') }}

        </div>


        {{-- TÍTULO --}}
        <div class="titulo-documento">
            Ref.: Reporte asignación de combustible por apertura programática
        </div>

       <div class="subtitulo-documento">
    Detalle de asignación de combustible
</div>


        <div class="detalle-asignacion">
            Detalle de asignación:
        </div>


        {{-- TABLA OFICIAL --}}
        <div class="table-responsive sig-report-scroll" tabindex="0" role="region" aria-label="Resultados del reporte">

            <table class="tabla-reporte">

                <thead>

                    <tr>

                        <th style="width:12%">
                            APERTURA<br>
                            PROGRAMÁTICA
                        </th>

                        <th style="width:4%">
                            FF
                        </th>

                        <th style="width:4%">
                            OF
                        </th>

                        <th style="width:18%">
                            NOMBRE DE LA UNIDAD O PROYECTO
                        </th>

                        <th style="width:15%">
                            CANTIDAD<br>
                            LITROS
                        </th>

                        <th style="width:11%">
                            PRECIO UNITARIO<br>
                            (Bs./Litro)
                        </th>

                        <th style="width:10%">
                            PRECIO TOTAL<br>
                            (Bs.)
                        </th>

                    <th style="width:10%">COMBUSTIBLE</th><th style="width:8%">PERÍODO</th><th style="width:8%">INSTITUCIÓN</th></tr>

                </thead>


                <tbody>

                    @forelse($reporte as $fila)

                        <tr>

                            <td class="centro">
                                {{ $fila->apertura }}
                            </td>

                            <td class="centro">
                                {{ $fila->fuente }}
                            </td>

                            <td class="centro">
                                {{ $fila->organismo }}
                            </td>

                            <td>
                                {{ $fila->unidad }}
                            </td>

                            <td class="numero">
                                {{ \App\Support\FormatoCombustible::litros($fila->litros, 'No registrado') }}
                            </td>

                            <td class="numero">
                                {{ \App\Support\FormatoCombustible::precio($fila->precio_unitario, 'No registrado') }}
                            </td>

                            <td class="numero fw-semibold">
                                {{ \App\Support\FormatoCombustible::importe($fila->total, 'No registrado') }}
                            </td>

                        <td>{{ $fila->combustible }}</td><td>{{ $fila->periodo }}</td><td>{{ $fila->institucion }}</td></tr>

                    @empty

                        <tr>

                            <td colspan="10"
                                class="text-center text-muted py-4">

                                No existen registros para los filtros seleccionados.

                            </td>

                        </tr>

                    @endforelse


                    @if($reporte->count() > 0)

                        <tr class="fila-total">

                            <td colspan="4"
                                class="text-end">

                                TOTAL

                            </td>

                            <td class="numero">

                                {{ \App\Support\FormatoCombustible::litros($totalLitros, 'No registrado') }}

                            </td>

                            <td></td>

                            <td class="numero">

                                {{ \App\Support\FormatoCombustible::importe($totalMonto, 'No registrado') }}

                            </td>

                        <td colspan="3"></td></tr>

                    @endif

                </tbody>

            </table>

        </div>


      {{-- TEXTO PERSONALIZADO DEL DOCUMENTO --}}
<div
    id="textoInformeDocumento"
    class="texto-inferior"
    style="display: none;">
</div>

<div
    id="notaReporteDocumento"
    class="nota-reporte"
    style="display: none;">

    <strong>NOTA:</strong>
    <span id="notaReporteTexto"></span>

</div>

<div
    id="cierreReporteDocumento"
    class="atentamente">

    Atentamente.

</div>

    </div>

</div>

<script>
function actualizarTextosReporte() {

    const texto = document
        .getElementById('textoInformeInput')
        .value
        .trim();

    const nota = document
        .getElementById('notaReporteInput')
        .value
        .trim();

    const cierre = document
        .getElementById('cierreReporteInput')
        .value
        .trim();


    // TEXTO DEL INFORME
    const textoDocumento =
        document.getElementById('textoInformeDocumento');

    if (texto !== '') {

        textoDocumento.textContent = texto;
        textoDocumento.style.display = 'block';

    } else {

        textoDocumento.textContent = '';
        textoDocumento.style.display = 'none';

    }


    // NOTA
    const notaDocumento =
        document.getElementById('notaReporteDocumento');

    const notaTexto =
        document.getElementById('notaReporteTexto');

    if (nota !== '') {

        notaTexto.textContent = nota;
        notaDocumento.style.display = 'block';

    } else {

        notaTexto.textContent = '';
        notaDocumento.style.display = 'none';

    }


    // CIERRE
    const cierreDocumento =
        document.getElementById('cierreReporteDocumento');

    if (cierre !== '') {

        cierreDocumento.textContent = cierre;
        cierreDocumento.style.display = 'block';

    } else {

        cierreDocumento.textContent = '';
        cierreDocumento.style.display = 'none';

    }
}

document.addEventListener('DOMContentLoaded', function () {
    actualizarTextosReporte();
});
</script>

<script>
function exportarPdf() {

    const params = new URLSearchParams({{ \Illuminate\Support\Js::from(request()->only([
        'periodicidad', 'mes', 'anio', 'tipo_combustible_id', 'fecha_inicio', 'fecha_fin', 'apertura_programatica_id',
    ])) }});


    // TEXTOS PERSONALIZADOS
    const textoInforme =
        document.getElementById('textoInformeInput')?.value ?? '';

    const notaReporte =
        document.getElementById('notaReporteInput')?.value ?? '';

    const cierreReporte =
        document.getElementById('cierreReporteInput')?.value ?? '';


    params.append('texto_informe', textoInforme);
    params.append('nota_reporte', notaReporte);
    params.append('cierre_reporte', cierreReporte);


    // GENERAR PDF
    const url =
        "{{ route('reportes.aperturas.pdf') }}"
        + '?'
        + params.toString();

    window.location.href = url;
}
</script>

@endsection
