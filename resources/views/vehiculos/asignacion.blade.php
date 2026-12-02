@extends('layouts.app')
@section('title','Asignación de conductor')
@section('content')
<div class="d-flex flex-column align-items-start gap-2 mb-3"><x-navigation.back-link :href="route('vehiculos.index')" label="Volver a vehículos" /><h1 class="h4 mb-0">Asignación de conductor</h1></div>
<div class="card shadow-sm"><div class="card-body">
<p><strong>{{ $vehiculo->codigo }} · {{ $vehiculo->placa }}</strong><br>Unidad: {{ $vehiculo->unidad?->nombre }}<br>Detalle de asignación: {{ $vehiculo->detalle_asignacion_predeterminado ?: 'No registrado' }}</p>
<p class="mb-1">Conductor actual: <strong>{{ $vehiculo->asignacionActiva?->conductor?->nombre_visible ?? 'Sin conductor asignado' }}</strong></p>
@if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
@can('puede-operar')
@if($vehiculo->estado)
<form method="POST" action="{{ route('vehiculos.asignacion.guardar',$vehiculo) }}" data-skip-submit-processing="true" onsubmit="return confirm('¿Confirmas guardar la asignación? Si cambia el conductor, se cerrará la autorización anterior y se conservará su historial.');">
@csrf
<div class="row g-3 mt-1">
<div class="col-md-6"><label for="conductor_id" class="form-label">Conductor asignado</label>
<select id="conductor_id" name="conductor_id" required class="form-select"><option value="">Seleccione un conductor activo</option>
@foreach($conductoresAsignables as $c)
<option value="{{ $c->id }}" @selected((string)old('conductor_id', $vehiculo->asignacionActiva?->conductor_id)===(string)$c->id)>{{ $c->nombre_visible }} · CI {{ $c->ci }}</option>
@endforeach</select></div>
</div><input type="hidden" name="confirmacion" value="1">
<div class="mt-3"><button class="btn btn-success">Guardar</button> <a class="btn btn-outline-secondary" href="{{ route('vehiculos.index') }}">Cancelar</a></div>
</form>
@else<p class="text-muted mt-3">Las nuevas asignaciones requieren un vehículo activo.</p>@endif
@endcan
</div></div>
<details id="historial" class="card mt-3"><summary class="card-header">Historial de asignaciones ({{ $historial->count() }})</summary><div class="card-body table-responsive"><table class="table table-sm"><thead><tr><th>Conductor</th><th>Desde</th><th>Hasta</th></tr></thead><tbody>@forelse($historial as $a)<tr><td>{{ $a->conductor->nombre_visible }}</td><td>{{ $a->desde?->format('d/m/Y H:i') }}</td><td>{{ $a->hasta?->format('d/m/Y H:i') ?? 'Activa' }}</td></tr>@empty<tr><td colspan="3">Sin asignaciones registradas.</td></tr>@endforelse</tbody></table></div></details>
@endsection
