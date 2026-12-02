@php
    // Respaldo del gráfico existente cuando Chart.js no carga: usa exactamente los mismos datos.
    $serieDiaria = array_values($consumoDiario);
    $escalaDiaria = max(1, (float) collect($serieDiaria)->max('litros'));
    $puntosDiarios = [];
    foreach ($serieDiaria as $indiceDia => $datoDiario) {
        $xDia = 44 + $indiceDia / max(1, count($serieDiaria) - 1) * 550;
        $yDia = 170 - (float) $datoDiario['litros'] / $escalaDiaria * 140;
        $puntosDiarios[] = round($xDia, 2) . ',' . round($yDia, 2);
    }
@endphp
<svg class="dash-daily-fallback" viewBox="0 0 640 210" role="img" aria-label="Litros consumidos por día de {{ $nombreMesActual }} {{ $anioActual }}; detalles en el calendario">
    <title>Consumo diario del mes en litros</title>
    <path d="M44 30 H594 M44 100 H594 M44 170 H594" stroke="#e2ece5" fill="none"/>
    <text x="38" y="34" text-anchor="end">{{ \App\Support\FormatoCombustible::decimal($escalaDiaria) }}</text>
    <text x="38" y="174" text-anchor="end">{{ \App\Support\FormatoCombustible::decimal(0) }}</text>
    <polygon points="44,170 {{ implode(' ', $puntosDiarios) }} 594,170" fill="#087f5b" opacity=".10"/>
    <polyline points="{{ implode(' ', $puntosDiarios) }}" stroke="#087f5b" stroke-width="2.5" fill="none"/>
    <text x="44" y="194" text-anchor="middle">1</text>
    <text x="594" y="194" text-anchor="middle">{{ count($serieDiaria) }}</text>
    <text x="320" y="194" text-anchor="middle">Días del mes</text>
</svg>
