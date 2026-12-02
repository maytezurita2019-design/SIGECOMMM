@extends('layouts.app')
@section('title','Datos del conductor')
@section('content')
@can('conductores-gestionar')
<div class="d-flex flex-column align-items-start gap-2 mb-3"><x-navigation.back-link :href="route('conductores.index')" /><h2 class="mb-0">{{ $conductor->exists ? 'Editar conductor':'Registrar conductor' }}</h2></div>
<div class="card shadow-sm"><div class="card-body">
@if($errors->any())<div class="alert alert-danger"><ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>@endif
<form method="post" action="{{ $conductor->exists ? route('conductores.update',$conductor):route('conductores.store') }}">@csrf @if($conductor->exists)@method('PUT')@endif
<div class="row g-3">

@unless($registroDisponible)<div class="col-12"><div class="alert alert-warning">El registro independiente de conductores está pendiente de habilitación.</div></div>@endunless
<div class="col-md-6"><label class="form-label" for="nombre_completo">Nombre completo</label><input id="nombre_completo" name="nombre_completo" required maxlength="200" class="form-control" value="{{ old('nombre_completo',$conductor->exists ? $conductor->nombre_visible : '') }}"></div>
<div class="col-md-6"><label class="form-label" for="ci">CI</label><input id="ci" name="ci" required maxlength="20" class="form-control" value="{{ old('ci',$conductor->ci) }}"><div class="form-text">Ej.: 1234567 o 1234567-1A. No incluya lugar de expedición.</div></div>
<div class="col-md-6"><label class="form-label" for="telefono">Teléfono <span class="text-muted fw-normal">(opcional)</span></label><input id="telefono" name="telefono" type="tel" inputmode="numeric" autocomplete="tel-national" maxlength="8" pattern="[0-9]{8}" class="form-control" value="{{ old('telefono', $conductor->telefono_contacto) }}" aria-describedby="telefono-ayuda"><div id="telefono-ayuda" class="form-text">Ingrese 8 dígitos, sin espacios ni código de país.</div></div>
<div class="col-md-6">
    <label class="form-label" for="categoria_licencia">Categoría de licencia</label>
    <select id="categoria_licencia" name="categoria_licencia" class="form-select">
        <option value="">Sin registrar</option>
        @foreach(\App\Models\Conductor::CATEGORIAS_LICENCIA as $codigo => $etiqueta)
            <option value="{{ $codigo }}" @selected(old('categoria_licencia', $conductor->categoria_licencia) === $codigo)>{{ $etiqueta }}</option>
        @endforeach
    </select>
</div>
<div class="col-md-6"><label class="form-label" for="cargo">Cargo</label><input id="cargo" name="cargo" required maxlength="150" class="form-control" value="{{ old('cargo',$conductor->cargo) }}"></div>
<div class="col-md-6">
    <label class="form-label" for="vehiculo_id">Vehículo asignado</label>
    <select id="vehiculo_id" name="vehiculo_id" class="form-select">
        <option value="">{{ $vehiculoActualId ? 'Conservar asignación actual' : 'Sin asignar' }}</option>
        @foreach($vehiculos as $vehiculo)
            <option value="{{ $vehiculo->id }}" @selected(old('vehiculo_id', $vehiculoActualId) == $vehiculo->id)>{{ $vehiculo->codigo }} · {{ $vehiculo->placa }}</option>
        @endforeach
    </select>
</div>
</div><div class="mt-3"><button type="submit" class="btn btn-success" @disabled(!$registroDisponible)>Guardar</button></div></form>
</div></div>
@if($conductor->exists)
    @if($conductor->usuario?->esConductor() && !$conductor->usuario->autorizacionEstadoConductor())
        <form class="mt-3" method="post" action="{{ route('conductores.autorizar-acceso', $conductor) }}">
            @csrf
            <input type="hidden" name="estado" value="{{ (int) !$conductor->estado_cuenta }}">
            <button type="submit" class="btn btn-sm btn-outline-success">
                {{ $conductor->estado_cuenta ? 'Autorizar desactivación' : 'Autorizar activación' }}
            </button>
        </form>
    @endif
    @unless($vehiculoActualId)
        @if($conductor->estado_cuenta === false)
            <p class="text-muted mt-3">La cuenta debe estar activa para asignar un vehículo.</p>
        @else
            <details class="card p-3 mt-3" @if($errors->has('vehiculo_id')) open @endif>
                <summary class="text-success fw-semibold">Asignar vehículo</summary>
                <form class="mt-3" method="post" action="{{ route('conductores.autorizar', $conductor) }}">
                    @csrf
                    <label for="vehiculo_asignacion" class="form-label">Seleccionar vehículo</label>
                    <select class="form-select" required name="vehiculo_id" id="vehiculo_asignacion">
                        <option value="">Seleccione un vehículo</option>
                        @foreach($vehiculos as $v)<option value="{{ $v->id }}" @selected(old('vehiculo_id') == $v->id)>{{ $v->codigo }} · {{ $v->placa }}</option>@endforeach
                    </select>
                    <button class="btn btn-success mt-3" type="submit">Asignar vehículo</button>
                </form>
            </details>
        @endif
    @endunless
@endif
@endcan
@endsection
