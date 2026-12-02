@php
    $totalDistribucion = collect($distribucionCombustible)->sum('litros');
    $angulo = 0;
    $segmentos = [];
    foreach ($distribucionCombustible as $categoria) {
        $siguiente = $angulo + ($totalDistribucion > 0 ? $categoria['litros'] / $totalDistribucion * 360 : 0);
        $segmentos[] = $categoria['color'] . ' ' . round($angulo, 4) . 'deg ' . round($siguiente, 4) . 'deg';
        $angulo = $siguiente;
    }
@endphp
<div class="dash-distribution-panel">
    <section class="card dash-card h-100" aria-labelledby="distribucionTitulo">
        <div class="card-header dash-card-header">
            <div><h2 id="distribucionTitulo">Distribución por combustible</h2><p>Litros de {{ $nombreMesActual }} {{ $anioActual }}</p></div>
        </div>
        <div class="card-body dash-distribution-body">
            @if($totalDistribucion > 0)
                <div class="dash-donut" role="img" aria-label="Distribución de litros consumidos; valores detallados en la leyenda" style="background: conic-gradient({{ implode(', ', $segmentos) }})">
                    <div class="dash-donut-center"><strong>{{ \App\Support\FormatoCombustible::litros($totalDistribucion) }}</strong><small>Consumo del mes</small></div>
                </div>
            @else
                <div class="dash-empty-compact"><i class="bi bi-pie-chart" aria-hidden="true"></i><p>Sin consumos para distribuir este mes.</p></div>
            @endif
            <ul class="dash-fuel-legend">
                @foreach($distribucionCombustible as $codigo => $categoria)
                    <li data-fuel-series="{{ $codigo }}" data-litros="{{ $categoria['litros'] }}">
                        <span class="dash-fuel-name"><i style="background:{{ $categoria['color'] }}" aria-hidden="true"></i>{{ $categoria['nombre'] }}</span>
                        <strong>{{ \App\Support\FormatoCombustible::litros($categoria['litros']) }} <small>· {{ number_format($totalDistribucion > 0 ? $categoria['litros'] / $totalDistribucion * 100 : 0, 1, ',', '.') }}%</small></strong>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
</div>
