@extends('layouts.app')
@section('title','Mi bandeja')
@push('styles')
<style>
#solicitud-alerta { border: 0; border-radius: 16px; padding: 24px; width: min(480px, calc(100% - 32px)); background: #fff; color: #243b35; color-scheme: light; box-shadow: 0 20px 60px #0003; }
#solicitud-alerta::backdrop { background: #0006; }
#solicitud-alerta h2 { font-size: 1.25rem; margin-bottom: 16px; }
#solicitud-alerta form { display: flex; justify-content: flex-end; margin-top: 20px; }
.driver-recent a.driver-vale-etiqueta,
.driver-recent .driver-vale-pendiente {
    padding: .25rem .65rem;
    border-radius: .375rem;
    font-weight: 700;
    text-decoration: none;
    white-space: nowrap;
}
.driver-recent a.driver-vale-etiqueta { background: #dff4e5; color: #14532d; }
.driver-recent a.driver-vale-etiqueta:hover { background: #ccebd6; color: #14532d; }
.driver-recent .driver-vale-pendiente { background: #fff3cd; color: #664d03; }
.driver-recent .driver-vale-no-asignado { font-weight: 600; }
.driver-vale-pendiente .bi { font-size: .85em; margin-inline-end: .25rem; }
.driver-recent .driver-vale-sin-asignar {
    display: inline-block;
    width: fit-content;
    padding: .25rem .65rem;
    border-radius: .375rem;
    background: #eef0f2;
    color: #4b5563;
    font-size: inherit;
    font-weight: 600;
}
</style>
@endpush
@push('scripts')
@if(session('solicitud_alerta'))
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('solicitud-alerta').showModal();
});
</script>
@endif
@endpush
@section('content')
@if(session('solicitud_alerta'))
<dialog id="solicitud-alerta" aria-labelledby="solicitud-alerta-titulo" aria-describedby="solicitud-alerta-mensaje">
    <h2 id="solicitud-alerta-titulo">Solicitar vale</h2>
    <p id="solicitud-alerta-mensaje">{{ session('solicitud_alerta') }}</p>
    <form method="dialog"><button class="driver-access driver-access-primary" autofocus>Entendido</button></form>
</dialog>
@endif
<div class="driver-dashboard">
<header class="driver-heading"><div class="driver-heading-main"><span class="driver-avatar"><i class="bi bi-person-fill" aria-hidden="true"></i></span><div><h1>Mi bandeja</h1></div></div><span class="driver-role">Conductor</span></header>
<section class="driver-actions" aria-label="Acciones principales">
    <article class="driver-action"><i class="bi bi-ticket-perforated" aria-hidden="true"></i><div><h2>Solicitar vale</h2><p>Solicita un número de vale para cargar combustible</p></div><a class="driver-access driver-access-primary" href="{{ route('conductor.solicitudes',['vista'=>'solicitar']) }}">Solicitar vale</a></article>
    <article class="driver-action"><i class="bi bi-fuel-pump" aria-hidden="true"></i><div><h2>Reportar carga</h2><p>Registra los litros cargados, factura y comprobante</p></div><a class="driver-access driver-access-primary" href="{{ route('conductor.solicitudes',['vista'=>'cargas']) }}">Reportar carga</a></article>
</section>
<h2 class="driver-section-title">Mis vales y solicitudes</h2>
<section class="driver-stats" aria-label="Mis vales y solicitudes">
@foreach([
 ['pendientes','Solicitudes pendientes','bi-clipboard'],
 ['vales','Vales asignados','bi-ticket-perforated'],
 ['por_reportar','Cargas por reportar','bi-fuel-pump'],
] as [$clave,$texto,$icono])
<article class="driver-stat"><span class="driver-stat-icon"><i class="bi {{ $icono }}" aria-hidden="true"></i></span><div><strong>{{ $resumen[$clave] }}</strong><p>{{ $texto }}</p></div></article>
@endforeach
</section>
<section class="driver-recent"><header><h2>Últimas solicitudes</h2></header>
@if($ultimas->isEmpty())
<p class="driver-empty-message">Todavía no tienes solicitudes registradas.</p>
@else
<div class="driver-table-wrap"><table class="table driver-table"><thead><tr><th scope="col" class="numero-fila">N.º</th><th scope="col">Fecha</th><th scope="col">Código</th><th scope="col">Placa</th><th scope="col">Estado</th><th scope="col">Número de vale</th></tr></thead><tbody>
@foreach($ultimas as $s)
<tr><td class="numero-fila" data-label="N.º">{{ $loop->iteration }}</td><td data-label="Fecha">{{ $s->created_at?->format('d/m/Y') }}</td>
    <td data-label="Código">{{ $s->vehiculo?->codigo ?? '—' }}</td>
    <td data-label="Placa">{{ $s->vehiculo?->placa ?? '—' }}</td>
    <td data-label="Estado">@include('conductores.partials.estado-solicitud', ['estado' => $s->estado])</td>
    <td data-label="Número de vale">
        @if($s->estado === 'ATENDIDA' && $s->vale)
            <a class="driver-row-action driver-vale-etiqueta" href="{{ route('cargas-conductores.show',$s->vale) }}">{{ $s->vale->numero_vale_visible }}</a>
        @elseif($s->estado === 'APROBADA' && !$s->vale)
            <span class="driver-row-action driver-vale-pendiente"><i class="bi bi-clock" aria-hidden="true"></i>Pendiente de emisión</span>
        @elseif($s->estado === 'PENDIENTE')
            <span class="driver-vale-sin-asignar">Aún no asignado</span>
        @else
            <span class="driver-row-action driver-vale-no-asignado text-muted">No asignado</span>
        @endif
    </td>
</tr>
@endforeach
</tbody></table></div>
@endif
</section>
</div>
@endsection
