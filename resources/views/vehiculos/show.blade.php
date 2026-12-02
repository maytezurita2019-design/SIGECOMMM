@extends('layouts.app')

@section('title', 'Detalle del vehículo')

@section('content')

<div class="d-flex flex-column align-items-start gap-2 mb-3">
    <x-navigation.back-link :href="route('vehiculos.index')" />
    <h2 class="mb-0">Detalle del vehículo</h2>
</div>

<div class="card shadow-sm">
<div class="card-body">

<p><strong>Código:</strong> {{ $vehiculo->codigo }}</p>
<hr>

<p><strong>Placa:</strong> {{ $vehiculo->placa }}</p>
<hr>
<p><strong>Capacidad del tanque (litros):</strong> {{ $vehiculo->capacidad_tanque_formateada }}</p>
<hr>

<p><strong>Tipo:</strong> {{ $vehiculo->tipo ?? '-' }}</p>
<hr>

<p><strong>Industria:</strong> {{ $vehiculo->industria ?? '-' }}</p>
<hr>

<p><strong>Marca:</strong> {{ $vehiculo->marca ?? '-' }}</p>
<hr>

<p><strong>Color:</strong> {{ $vehiculo->color ?? '-' }}</p>
<hr>

<p>
    <strong>Unidad:</strong>
    {{ $vehiculo->unidad->nombre ?? 'Sin unidad' }}
</p>

<p>
    <strong>Conductor asignado:</strong>
    {{ $vehiculo->asignacionActiva?->conductor?->nombre_visible ?? 'Sin conductor asignado' }}
</p>

<hr>

<p>
    <strong>Detalle de asignación:</strong><br>
    {{ filled($vehiculo->detalle_asignacion_predeterminado)
        ? $vehiculo->detalle_asignacion_predeterminado
        : 'Sin detalle de asignación registrado' }}
</p>

<hr>

<p>
    <strong>Estado:</strong>

    @if($vehiculo->estado)
        <span class="badge bg-success">Activo</span>
    @else
        <span class="badge bg-secondary">Inactivo</span>
    @endif
</p>

@can('puede-operar')
<a href="{{ route('vehiculos.edit', $vehiculo) }}"
   class="btn btn-warning">
    <i class="bi bi-pencil me-1" aria-hidden="true"></i>
    Editar
</a>
@endcan

</div>
</div>

@endsection
