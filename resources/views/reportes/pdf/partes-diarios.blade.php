<!doctype html><html lang="es"><head><meta charset="utf-8"><title>Seguimiento de partes diarios</title><style>@page {size:letter landscape;margin:10mm}body{font-family:DejaVu Sans,sans-serif;font-size:10px}table{border-collapse:collapse;width:100%}td,th{border:1px solid #bbb;padding:5px;overflow-wrap:break-word}th{background:#eee}</style>@include('reportes.partials.pdf-carta')
</head><body>
<h1>Seguimiento de partes diarios</h1><p>Fecha: {{ \Carbon\Carbon::parse($fecha)->format('d/m/Y') }} · Generado: {{ now()->format('d/m/Y H:i') }}</p>
<p>NO DETERMINADO indica que no hay información suficiente para afirmar actividad o falta de entrega.</p>
<table><thead><tr><th>Código</th><th>Placa</th><th>Unidad</th><th>Estado</th><th>KM inicial</th><th>KM final</th><th>Observación</th></tr></thead><tbody>
@forelse($filas as $fila)<tr><td>{{ $fila->codigo }}</td><td>{{ $fila->placa }}</td><td>{{ $fila->unidad?->nombre }}</td><td>{{ $fila->estado_parte }}</td><td>{{ $fila->km_inicial }}</td><td>{{ $fila->km_final }}</td><td>{{ $fila->observacion_parte }}</td></tr>@empty<tr><td colspan="7">Sin registros</td></tr>@endforelse
</tbody></table></body></html>
