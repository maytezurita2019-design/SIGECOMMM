@php($asignacionActual = $conductor->asignacionActiva)
<div role="region" aria-label="Vehículos autorizados e historial">
<section class="cf-card cf-assigned" aria-labelledby="cf-asignado">
    <h2 class="cf-card-title" id="cf-asignado"><i class="bi bi-car-front-fill" aria-hidden="true"></i>Vehículo asignado</h2>
    <div class="cf-assigned-body">
        @if($asignacionActual)
            <dl class="cf-vehicle-details">
                <div><dt>Código:</dt><dd>{{ $asignacionActual->vehiculo->codigo }}</dd></div>
                <div><dt>Placa:</dt><dd>{{ $asignacionActual->vehiculo->placa }}</dd></div>
            </dl>
        @else
            <p class="cf-empty">Sin vehículo asignado</p>
        @endif
    </div>
</section>
<section class="cf-card" aria-labelledby="cf-historial">
    <h2 class="cf-card-title" id="cf-historial"><i class="bi bi-clock-history" aria-hidden="true"></i>Historial de asignaciones</h2>
    <div class="cf-history-body">
        <table class="table cf-history-table">
            <thead><tr><th scope="col" class="numero-fila">N.º</th><th scope="col">Vehículo</th><th scope="col">Fecha de asignación</th><th scope="col">Fecha de finalización</th><th scope="col">Estado</th></tr></thead>
            <tbody>
            @forelse($conductor->autorizaciones as $a)
                <tr>
                    <td class="numero-fila">{{ $loop->iteration }}</td>
                    <td><strong>{{ $a->vehiculo->codigo }} · {{ $a->vehiculo->placa }}</strong></td>
                    <td><time datetime="{{ $a->desde?->toIso8601String() }}">{{ $a->desde?->format('d/m/Y H:i:s') }}</time></td>
                    <td>@if($a->hasta)<time datetime="{{ $a->hasta->toIso8601String() }}">{{ $a->hasta->format('d/m/Y H:i:s') }}</time>@else — @endif</td>
                    <td><span class="cf-status {{ $a->hasta ? 'cf-ended' : 'cf-active' }}"><i class="bi {{ $a->hasta ? 'bi-clock' : 'bi-check-circle' }}" aria-hidden="true"></i>{{ $a->hasta ? 'Finalizada' : 'Vigente' }}</span></td>
                </tr>
            @empty<tr><td colspan="5" class="cf-empty">Sin asignaciones.</td></tr>@endforelse
            </tbody>
        </table>
    </div>
</section>
</div>
