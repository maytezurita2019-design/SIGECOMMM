@php
    $vistaCargas = $vista === 'cargas';
    $vistaConsumos = in_array($vista, ['consumos', 'reportes'], true);
    $vistaVales = $vista === 'vales';
@endphp
@if($solicitudes->isEmpty())
<div class="card"><div class="card-body"><p class="mb-0">{{ $vista==='cargas'?'No tienes vales habilitados para reportar una carga. Cuando el técnico te asigne un vale, aparecerá aquí. Los consumos ya reportados pueden consultarse en tu historial.':'No tienes registros en esta sección del historial.' }}</p></div></div>
@else
@if($vista==='cargas')<p class="text-muted">Selecciona el vale con el que realizaste la carga para registrar los litros, la factura y el comprobante opcional.</p>@endif
<div class="card"><div class="card-body driver-records"><table @class(['table driver-history-table', 'driver-request-history' => $vista === 'solicitudes', 'driver-consumption-history' => $vistaConsumos, 'driver-voucher-history' => $vistaVales])>
<thead><tr>
    @if($vista === 'solicitudes')
        <th scope="col" class="numero-fila">N.º</th><th scope="col">Fecha de solicitud</th><th scope="col">Vehículo</th><th scope="col">Estado</th>
    @elseif($vistaConsumos)
        <th scope="col">Número de vale</th><th scope="col">Fecha de carga</th><th scope="col">Vehículo</th><th scope="col">Litros</th><th scope="col">Importe</th><th scope="col">Acción</th>
    @elseif($vistaVales)
        <th scope="col">Número de vale</th><th scope="col">Vehículo</th><th scope="col">Combustible</th><th scope="col">Estación de servicio</th>
    @else
        <th>Número de vale</th><th>Vehículo</th><th>Datos de carga</th><th>Acción</th>
    @endif
</tr></thead><tbody>
@foreach($solicitudes as $s)
<tr>
@if($vista === 'solicitudes')
    <td class="numero-fila" data-label="N.º">{{ $solicitudes->firstItem() + $loop->index }}</td>
    <td data-label="Fecha de solicitud"><strong>{{ $s->created_at?->format('d/m/Y H:i') }}</strong>@if(filled($s->motivo) && $s->motivo !== 'Solicitud de vale GAMS')<small>{{ $s->motivo }}</small>@endif</td>
    <td data-label="Vehículo">{{ $s->vehiculo?->codigo ?? '—' }} · {{ $s->vehiculo?->placa ?? '—' }}</td>
    <td data-label="Estado">@include('conductores.partials.estado-solicitud', ['estado' => $s->estado])</td>
@else
    <td data-label="Número de vale"><strong class="driver-vale-number">{{ $s->vale?->numero_vale_visible ?? 'Sin emitir' }}</strong>@if($vistaCargas)<small>{{ $s->vale?->fecha?->format('d/m/Y') }}</small>@endif</td>
    @if($vistaConsumos)
        <td data-label="Fecha de carga">{{ $s->vale?->fecha_carga?->format('d/m/Y') ?? '—' }}</td>
    @endif
    <td data-label="Vehículo"><strong>{{ $s->vehiculo?->codigo }} · {{ $s->vehiculo?->placa }}</strong>@if($vistaCargas)<small>{{ $s->tipoCombustible?->nombre }}</small>@endif</td>
    @if($vistaVales)
        <td data-label="Combustible">{{ $s->vale?->tipoCombustible?->nombre ?? '—' }}</td>
        <td data-label="Estación de servicio">{{ $s->vale?->estacionServicio?->nombre ?? '—' }}</td>
    @endif
@endif
@if($vistaConsumos)
    <td data-label="Litros">{{ \App\Support\FormatoCombustible::litros($s->vale?->cantidad_litros) }}</td>
    <td data-label="Importe">{{ \App\Support\FormatoCombustible::importe($s->vale?->total) }}</td>
@elseif($vistaCargas)
    <td data-label="Datos de carga">@if($s->vale?->fecha_carga)<strong>{{ \App\Support\FormatoCombustible::litros($s->vale->cantidad_litros) }} · {{ \App\Support\FormatoCombustible::importe($s->vale->total) }}</strong><small>{{ $s->vale->fecha_carga->format('d/m/Y') }} · Factura {{ $s->vale->numero_factura ?? 'Sin registrar' }}</small><small>Precio: {{ \App\Support\FormatoCombustible::precio($s->vale->precio_unitario) }}</small>@elseif($vistaCargas && $s->vale?->tieneReporteCarga()) Carga registrada @else Sin carga registrada @endif</td>
@endif
@if($vistaConsumos)
    <td data-label="Acción"><a class="btn btn-success" href="{{ route('cargas-conductores.show', ['vale' => $s->vale, 'ver' => 'consumo']) }}">Ver consumo</a></td>
@elseif($vistaCargas)
    @php
        $vale = $s->vale;
        $habilitado = $s->estado === 'ATENDIDA' && $vale?->esMunicipal()
            && $vale->estado === 'EMITIDO' && $vale->estacion_servicio_id;
    @endphp
    <td data-label="Acción">
        @if($habilitado && $vale->consumo_verificacion === 'OBSERVADO')
            <a class="btn btn-success" href="{{ route('cargas-conductores.show', $vale) }}">Corregir carga</a>
        @elseif($habilitado && !$vale->tieneReporteCarga())
            <a class="btn btn-success" href="{{ route('cargas-conductores.show', $vale) }}">Reportar carga</a>
        @else
            <span class="text-muted">—</span>
        @endif
    </td>
@endif
</tr>
@endforeach
</tbody></table>{{ $solicitudes->links() }}</div></div>
@endif
