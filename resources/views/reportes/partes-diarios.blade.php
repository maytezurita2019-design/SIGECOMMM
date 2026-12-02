@extends('layouts.app')
@section('title', 'Seguimiento de partes diarios')
@include('reportes.partials.impresion-carta')
@section('content')
<div class="sig-report">
<h1 class="h3">Seguimiento de partes diarios</h1>
<form method="GET" class="row g-2 mb-3">
    <div class="col-md-3"><label class="form-label" for="fechaReporteParte">Fecha</label><input id="fechaReporteParte" class="form-control" type="date" name="fecha_seguimiento" value="{{ request('fecha_seguimiento', now()->toDateString()) }}" max="{{ now()->toDateString() }}"></div>
    <div class="col-md-3"><label class="form-label" for="estadoReporteParte">Estado</label><select id="estadoReporteParte" class="form-select" name="estado"><option value="">Todos</option>@foreach(['ENTREGADO','PENDIENTE','SIN ACTIVIDAD','NO DETERMINADO'] as $estado)<option @selected(request('estado') === $estado)>{{ $estado }}</option>@endforeach</select></div>
    @if(request('vehiculo_id'))<input type="hidden" name="vehiculo_id" value="{{ request('vehiculo_id') }}">@endif
    <div class="col-md-6 d-flex align-items-end"><button class="btn btn-success">Consultar</button></div>
</form>
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<p>Los días sin información se muestran como NO DETERMINADO. No se presume actividad ni obligación de entrega.</p>
<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Código</th><th>Placa</th><th>Unidad</th><th>Estado</th><th>KM inicial</th><th>KM final</th><th>Observación</th></tr></thead><tbody>
@forelse($filas as $fila)<tr><td>{{ $fila->codigo }}</td><td>{{ $fila->placa }}</td><td>{{ $fila->unidad?->nombre }}</td><td>{{ $fila->estado_parte }}</td><td>{{ $fila->km_inicial }}</td><td>{{ $fila->km_final }}</td><td>{{ $fila->observacion_parte }}</td></tr>@empty<tr><td colspan="7">Sin resultados.</td></tr>@endforelse
</tbody></table></div>{{ $filas->links() }}
</div>
@endsection
