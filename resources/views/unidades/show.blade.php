@extends('layouts.app')

@section('title', 'Detalle de unidad')

@section('content')

<div class="d-flex flex-column align-items-start gap-2 mb-3">
    <x-navigation.back-link :href="route('unidades.index')" />
    <h2 class="mb-0">Detalle de unidad</h2>
</div>

<div class="card shadow-sm">
<div class="card-body">


<p>
<strong>Nombre:</strong>
{{ $unidad->nombre }}
</p>

<hr>

<p>
<strong>Sigla:</strong>
{{ $unidad->sigla ?? '-' }}
</p>

<hr>

<p>
<strong>Tipo:</strong>
{{ $unidad->tipo ?? '-' }}
</p>

<hr>

<p>
<strong>Descripción:</strong>
{{ $unidad->descripcion ?? 'Sin descripción' }}
</p>

<hr>

<p>
<strong>Estado:</strong>

@if($unidad->estado)
<span class="badge bg-success">Activo</span>
@else
<span class="badge bg-secondary">Inactivo</span>
@endif

</p>

@can('puede-operar')
<a href="{{ route('unidades.edit', $unidad) }}"
class="btn btn-warning">
<i class="bi bi-pencil me-1" aria-hidden="true"></i>
Editar
</a>
@endcan

</div>
</div>

<div class="card shadow-sm mt-3">
    <div class="card-header"><h3 class="h5 mb-0">Vehículos de la unidad</h3></div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th scope="col">Código</th><th scope="col">Placa</th><th scope="col">Conductor asignado</th></tr></thead>
            <tbody>
                @forelse($vehiculos as $vehiculo)
                    <tr>
                        <td><a href="{{ route('vehiculos.show', $vehiculo) }}">{{ $vehiculo->codigo }}</a></td>
                        <td>{{ $vehiculo->placa }}</td>
                        <td>{{ $vehiculo->asignacionActiva?->conductor?->nombre_visible ?? 'Sin conductor asignado' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3">No hay vehículos en esta unidad.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection
