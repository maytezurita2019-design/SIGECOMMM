@extends('layouts.app')
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded',()=>{
    const form=document.getElementById('solicitar-vale');
    if(!form)return;
    let enviando=false;
    form.addEventListener('submit',event=>{
        if(enviando || event.defaultPrevented){event.preventDefault();return;}
        if(!form.checkValidity())return;
        enviando=true;
        const boton=form.querySelector('button[type="submit"]');
        boton.disabled=true;boton.textContent='Enviando solicitud...';
    });
    window.addEventListener('pageshow',event=>{
        // Atrás recupera un GET nuevo, con una clave distinta para una nueva intención.
        if(event.persisted)window.location.reload();
    });
});
</script>
@endpush
@section('title','Solicitudes de vales')
@section('content')
@if($errors->any()) <div class="alert alert-danger">{{ $errors->first() }}</div> @endif
@if($personal) @include('conductores.partials.navegacion',['seccion'=>$vista==='reportes'?'consumos':$vista]) @endif
@if($personal && $vista==='solicitar')
@if(!$disponibilidadSolicitud['permitida'])
<p class="alert alert-info">{{ $disponibilidadSolicitud['mensaje'] }}</p>
@else
<div class="card"><div class="card-header">Solicitar vale</div><div class="card-body"> <form id="solicitar-vale" method="post" data-skip-submit-processing="true" action="{{ route('conductor.solicitar') }}">@csrf
<input type="hidden" name="operacion_id" value="{{ old('operacion_id', (string) \Illuminate\Support\Str::uuid()) }}">
@if($autorizaciones->isEmpty()) <p class="alert alert-info">No tienes vehículos asignados. Comunícate con el responsable de Parque Automotor</p> @endif
@if($autorizaciones->count()===1)
@php($asignacion=$autorizaciones->first())
<label for="vehiculo_asignado" class="form-label">Vehículo asignado</label>
<input type="text" id="vehiculo_asignado" class="form-control mb-3" value="{{ $asignacion->vehiculo->codigo }} · {{ $asignacion->vehiculo->placa }}" readonly>
<input type="hidden" name="autorizacion_id" value="{{ $asignacion->id }}">
@else
<label for="autorizacion_id" class="form-label">Vehículo asignado</label><select class="form-select mb-3" name="autorizacion_id" id="autorizacion_id" required @disabled($autorizaciones->isEmpty())>
@if($autorizaciones->count()!==1)<option value="">Seleccione un vehículo autorizado</option>@endif
@foreach($autorizaciones as $a)
<option value="{{ $a->id }}" @selected((string)old('autorizacion_id',$autorizaciones->count()===1?$a->id:null)===(string)$a->id)>{{ $a->vehiculo->codigo }} · {{ $a->vehiculo->placa }}</option>
@endforeach
</select>
@endif
<label class="form-label" for="kilometraje">Kilometraje / Horómetro</label>
<div class="form-text" id="formato-kilometraje">{{ \App\Models\Vehiculo::MENSAJE_KILOMETRAJE }}</div>
<input class="form-control mb-3" name="kilometraje" id="kilometraje" required maxlength="50" aria-describedby="formato-kilometraje" placeholder="Ej.: 45230 o No funciona" value="{{ old('kilometraje') }}">
<label class="form-label" for="tipo_combustible_id">Tipo de vale *</label>
<select class="form-select mb-3" name="tipo_combustible_id" id="tipo_combustible_id" required>
    <option value="">Seleccione el tipo de vale</option>
    @foreach($tiposVale as $tipo)
        @php($nombreTipo = str_contains(mb_strtoupper($tipo->nombre,'UTF-8'),'GASOLINA') ? 'Vale de gasolina' : 'Vale de diésel')
        <option value="{{ $tipo->id }}" @selected((string)old('tipo_combustible_id') === (string)$tipo->id)>{{ $nombreTipo }}</option>
    @endforeach
</select>
<button type="submit" class="btn btn-success" @disabled($autorizaciones->isEmpty())>Solicitar vale</button></form></div></div>
@endif
@endif
@if($personal && $vista!=='solicitar')
@include('conductores.partials.historial')
@endif
@endsection
