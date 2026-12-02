<section class="dash-stats-grid mb-4" aria-label="Indicadores de combustible">
    @foreach([
        ['vales', 'Vales consumidos', number_format($valesMesActual, 0, ',', '.'), 'Consumos confirmados del mes', 'bi-ticket-perforated-fill', $valesMesActual],
        ['litros', 'Litros consumidos', \App\Support\FormatoCombustible::litros($litrosMesActual), 'Gasolina y diésel consumidos en el mes', 'bi-droplet-half', $litrosMesActual],
        ['importe', 'Importe consumido', \App\Support\FormatoCombustible::importe($totalMesActual), 'Importe de los consumos del mes', 'bi-cash-stack', $totalMesActual],
        ['gams', 'Pendientes GAMS', number_format($pendientes, 0, ',', '.'), 'Acumulado · emitidos por completar', 'bi-clock-history', $pendientes],
        ['policia', 'Pendientes Policía', number_format($pendientesPolicia, 0, ',', '.'), 'Acumulado · entregados sin registrar uso', 'bi-shield-check', $pendientesPolicia],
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
