@extends('layouts.app')
@section('title','Editar carga')
@section('content')
<h2>Editar carga · {{ $vale->numero_vale_visible }}</h2>
<p>{{ $vale->conductor_nombre }} · {{ $vale->vehiculo?->codigo }} · {{ $vale->vehiculo?->placa }}</p>
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<div class="card"><div class="card-body"><form method="post" data-capacidad-tanque="{{ $vale->vehiculo?->capacidad_tanque_litros }}" action="{{ route('cargas-conductores.update', ['vale' => $vale, ...$contexto]) }}">@csrf @method('PUT')
<input type="hidden" name="version_carga" value="{{ old('version_carga',$vale->versionCarga()) }}">
<div class="row g-3">
@foreach(['numero_factura'=>'Número de factura','fecha_carga'=>'Fecha de carga','cantidad_litros'=>'Litros','total_factura'=>'Total de factura (Bs, opcional)','kilometraje'=>'Kilometraje (opcional)'] as $campo=>$etiqueta)
@php
    $valor = match ($campo) {
        'fecha_carga' => $vale->fecha_carga?->format('Y-m-d'),
        'cantidad_litros' => \App\Support\FormatoCombustible::paraEntrada($vale->cantidad_litros),
        default => $vale->$campo,
    };
@endphp
<div class="col-md-6"><label class="form-label" for="{{ $campo }}">{{ $etiqueta }}</label><input class="form-control" id="{{ $campo }}" name="{{ $campo }}" value="{{ old($campo, $valor) }}" @if($campo==='fecha_carga') type="date" min="{{ $vale->fecha?->toDateString() }}" max="{{ today(config('app.timezone'))->toDateString() }}" @elseif(in_array($campo,['cantidad_litros','total_factura'])) inputmode="decimal" @else maxlength="50" @endif @required(!in_array($campo,['total_factura','kilometraje']))></div>
@endforeach
<div class="col-md-6">
    <label class="form-label" for="precio-registrado">Precio unitario registrado (Bs/L)</label>
    <input class="form-control" id="precio-registrado" value="{{ \App\Support\FormatoCombustible::precio($vale->precio_unitario, 'Sin registrar') }}" readonly>
</div>
</div><p class="mt-3">Si cambia la fecha, se aplica su tarifa histórica. El importe se calcula al guardar y la carga queda pendiente de verificación.</p>
<label class="form-label" for="motivo_correccion">Motivo de la corrección</label><textarea id="motivo_correccion" name="motivo_correccion" class="form-control mb-3" required maxlength="1000">{{ old('motivo_correccion') }}</textarea>
<button class="btn btn-success">Guardar carga</button> <a class="btn btn-outline-secondary" href="{{ $volverCargas }}">Cancelar</a>
</form></div></div>
@endsection

@push('scripts')
<script src="{{ asset('js/reporte-carga.js') }}" defer></script>
@endpush
