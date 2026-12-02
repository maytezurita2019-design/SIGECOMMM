<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Comprobante de carga · {{ $vale->numero_vale_visible }}</title>
    <style>
        @page { size: letter; margin: 16mm; }
        body { margin: 1rem; color: #173f32; font: 14px/1.5 system-ui, sans-serif; }
        main { max-width: 680px; margin: auto; }
        header { border-bottom: 2px solid #198754; margin-bottom: 1rem; }
        h1 { font-size: 1.5rem; margin: 0 0 .5rem; }
        table { width: 100%; border-collapse: collapse; }
        td, th { text-align: left; padding: .4rem .65rem; border-bottom: 1px solid #c5dccd; overflow-wrap: anywhere; }
        th { width: 40%; }
        tr { break-inside: avoid; }
        @media print { body { margin: 0; } button { display: none; } }
    </style>
</head>
<body>
<main>
    <header><strong>SIGECOM · GAM Sacaba</strong><h1>Comprobante de carga</h1></header>
    <table>
        <tbody>
            <tr><th scope="row">Vale relacionado</th><td>{{ $vale->numero_vale_visible }}</td></tr>
            <tr><th scope="row">Conductor</th><td>{{ $vale->conductor_nombre ?: ($vale->solicitudGams?->datos_conductor['nombre'] ?? '—') }}</td></tr>
            <tr><th scope="row">Vehículo y placa</th><td>{{ $vale->vehiculo?->codigo ?? '—' }} · {{ $vale->vehiculo?->placa ?? '—' }}</td></tr>
            <tr><th scope="row">Combustible</th><td>{{ $vale->tipoCombustible?->nombre ?? '—' }}</td></tr>
            <tr><th scope="row">Fecha de carga</th><td>{{ $vale->fecha_carga?->format('d/m/Y') ?? '—' }}</td></tr>
            <tr><th scope="row">Número de factura</th><td>{{ $vale->numero_factura ?: '—' }}</td></tr>
            <tr><th scope="row">Litros</th><td>{{ \App\Support\FormatoCombustible::litros($vale->cantidad_litros) }}</td></tr>
            <tr><th scope="row">Precio unitario histórico (Bs/L)</th><td>{{ \App\Support\FormatoCombustible::precio($vale->precio_unitario) }}</td></tr>
            <tr><th scope="row">Importe total calculado (Bs)</th><td>{{ \App\Support\FormatoCombustible::importe($vale->total) }}</td></tr>
            <tr><th scope="row">Estado de verificación</th><td>{{ $vale->estado_verificacion_carga }}</td></tr>
            <tr><th scope="row">Fecha y hora del registro</th><td>{{ ($vale->consumo_enviado_en ?? $vale->uso_registrado_en)?->format('d/m/Y H:i:s') ?? '—' }}</td></tr>
        </tbody>
    </table>
    
    <button type="button" onclick="window.print()">Imprimir comprobante de carga</button>
</main>
<script>window.addEventListener('load', () => window.print());</script>
</body>
</html>
