<section class="dash-stats-grid mb-4" aria-label="Indicadores de combustible">
    @foreach([
        ['vales', 'Vales consumidos', number_format($valesMesActual, 0, ',', '.'), number_format($valesGamsMesActual, 0, ',', '.').' GAMS verificados · '.number_format($valesMesActual - $valesGamsMesActual, 0, ',', '.').' Policía con uso confirmado', 'bi-ticket-perforated-fill', $valesMesActual],
        ['litros', 'Litros consumidos', \App\Support\FormatoCombustible::litros($litrosMesActual), 'Gasolina y diésel consumidos en el mes', 'bi-droplet-half', $litrosMesActual],
        ['importe', 'Importe consumido', \App\Support\FormatoCombustible::importe($totalMesActual), 'Importe de los consumos del mes', 'bi-cash-stack', $totalMesActual],
        ['gams', 'Pendientes GAMS', number_format($pendientes, 0, ',', '.'), 'Acumulado · por completar o verificar', 'bi-clock-history', $pendientes],
        ['policia', 'Entregados a Policía', number_format($entregadosPolicia, 0, ',', '.'), 'Acumulado de vales entregados a Policía', 'bi-shield-check', $entregadosPolicia],
        ['vehiculos', 'Vehículos activos', number_format($vehiculosActivos, 0, ',', '.'), 'Parque automotor activo actual', 'bi-car-front-fill', $vehiculosActivos],
    ] as [$clave, $titulo, $valor, $descripcion, $icono, $original])
        <article class="dash-stat" data-dashboard-stat="{{ $clave }}" data-raw-value="{{ $original }}">
            <div>
                <h2 class="dash-stat-label">{{ $titulo }}</h2>
                <div class="dash-stat-value">{{ $valor }}</div>
                <p class="dash-stat-description mb-0">{{ $descripcion }}</p>
            </div>
            <div class="dash-stat-icon"><i class="bi {{ $icono }}" aria-hidden="true"></i></div>
        </article>
    @endforeach
</section>
