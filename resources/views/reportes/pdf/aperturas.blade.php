<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">

    <title>
        Reporte por Apertura Programática
    </title>

    <style>
        @page {
            size: letter landscape;
            margin: 0.8cm;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
            color: #222;
        }

        .encabezado {
            position: relative;
            height: 2.4cm;
            border-bottom: 2px solid #174c2b;
            margin-bottom: 8px;
        }

        .logo-sacaba {
            position: absolute;
            left: 0;
            top: 0.6cm;
            max-width: 3.5cm;
            max-height: 1.2cm;
            width: auto;
            height: auto;
            object-fit: contain;
            object-position: left center;
        }

        .logo-chapare {
            position: absolute;
            right: 0;
            top: 0.5cm;
            max-width: 1.4cm;
            max-height: 1.4cm;
            width: auto;
            height: auto;
            object-fit: contain;
        }

        .encabezado-centro {
            margin-left: 3.8cm;
            margin-right: 1.8cm;
            padding-top: 0.65cm;
            text-align: center;
        }

        .secretaria {
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
        }

        .direccion {
            margin-top: 5px;
            font-size: 10px;
            font-weight: bold;
            text-transform: uppercase;
        }

        .fecha {
            text-align: right;
            margin-bottom: 8px;
        }

        .titulo {
            text-align: center;
            font-size: 13px;
            font-weight: bold;
            text-transform: uppercase;
            margin-top: 6px;
        }

        .subtitulo {
            text-align: center;
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
            margin-top: 5px;
            margin-bottom: 10px;
        }

        .detalle {
            font-weight: bold;
            margin-bottom: 6px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        th {
            background: #eaf7ee;
            color: #174c2b;
            font-weight: bold;
            text-align: center;
            vertical-align: middle;
            border: 1px solid #777;
            padding: 4px 3px;
            font-size: 9px;
        }

        td {
            border: 1px solid #777;
            padding: 4px 3px;
            vertical-align: middle;
            font-size: 9px;
        }

        .centro {
            text-align: center;
        }

        .numero {
            text-align: right;
        }

        .total td {
            font-weight: bold;
            background: #f2f2f2;
        }

        .texto {
            margin-top: 20px;
            line-height: 1.6;
            text-align: justify;
        }

        .nota {
            margin-top: 12px;
            line-height: 1.6;
            text-align: justify;
        }

        .cierre {
            margin-top: 22px;
        }

        body.reporte-apertura-policia .encabezado {
            height: 2.5cm;
            margin-bottom: 8px;
        }

        body.reporte-apertura-policia .logo-sacaba {
            max-width: 3.5cm;
            max-height: 1.2cm;
        }

        body.reporte-apertura-policia .logo-chapare {
            max-width: 1.4cm;
            max-height: 1.4cm;
        }

        body.reporte-apertura-policia .encabezado-centro {
            margin-left: 3.8cm;
            margin-right: 1.8cm;
        }

        body.reporte-apertura-policia .secretaria {
            font-size: 11px;
        }

        body.reporte-apertura-policia .direccion {
            font-size: 10px;
        }

        body.reporte-apertura-policia .titulo {
            margin-top: 6px;
            font-size: 13px;
        }

        body.reporte-apertura-policia .subtitulo {
            margin-bottom: 10px;
            font-size: 11px;
        }

        body.reporte-apertura-policia th,
        body.reporte-apertura-policia td {
            padding: 4px 3px;
            font-size: 9px;
        }
    </style>
@include('reportes.partials.pdf-carta')
</head>

<body class="{{ request('ambito') === 'policia' ? 'reporte-apertura-policia' : '' }}">

    <div class="encabezado">
@if($logoSacaba)
    <img
        src="{{ $logoSacaba }}"
    class="logo-sacaba"
    alt="Gobierno Autónomo Municipal de Sacaba">
@endif

@if($logoChapare)
    <img
        src="{{ $logoChapare }}"
    class="logo-chapare"
    alt="Provincia Chapare">
@endif

        <div class="encabezado-centro">

            <div class="secretaria">
                Secretaría Municipal de Finanzas y Administración
            </div>

            <div class="direccion">
                Dirección Administrativa
            </div>

        </div>

    </div>


    <div class="fecha">
        Sacaba,
        {{ now()->locale('es')->translatedFormat('d \d\e F \d\e Y') }}
    </div>


    <div class="titulo">
        Ref.: Reporte asignación de combustible por apertura programática
    </div>

    <div class="subtitulo">
        Detalle de asignación de combustible
    </div>


    <div class="detalle">
        Detalle de asignación:
    </div>


    <table>

        <thead>
            <tr>

                <th style="width:12%">
                    APERTURA PROGRAMÁTICA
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
                    CANTIDAD LITROS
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

                    <td class="numero">
                        {{ \App\Support\FormatoCombustible::importe($fila->total, 'No registrado') }}
                    </td>

                <td>{{ $fila->combustible }}</td><td>{{ $fila->periodo }}</td><td>{{ $fila->institucion }}</td></tr>

            @empty

                <tr>
                    <td colspan="10" class="centro">
                        Sin registros para los filtros seleccionados.
                    </td>
                </tr>

            @endforelse


            @if($reporte->count() > 0)

                <tr class="total">

                    <td colspan="4" class="numero">
                        TOTAL
                    </td>

                    <td class="numero">
                        {{ \App\Support\FormatoCombustible::litros($totalLitros, 'No registrado') }}
                    </td>

                    {{-- PRECIO UNITARIO NO SE SUMA --}}
                    <td></td>

                    <td class="numero">
                        {{ \App\Support\FormatoCombustible::importe($totalMonto, 'No registrado') }}
                    </td>

                <td colspan="3"></td></tr>

            @endif

        </tbody>

    </table>


    @if($textoInforme !== '')
        <div class="texto">
            {{ $textoInforme }}
        </div>
    @endif


    @if($notaReporte !== '')
        <div class="nota">
            <strong>NOTA:</strong>
            {{ $notaReporte }}
        </div>
    @endif


    @if($cierreReporte !== '')
        <div class="cierre">
            {{ $cierreReporte }}
        </div>
    @endif

@include('reportes.partials.observaciones')
@include('reportes.partials.revision')
</body>
</html>
