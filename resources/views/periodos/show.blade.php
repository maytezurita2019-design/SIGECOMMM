@extends('layouts.app')

@section('title', 'Detalle del periodo')

@section('content')

<div class="d-flex flex-column align-items-start gap-2 mb-3">
    <x-navigation.back-link :href="route('periodos.index')" />
    <h2 class="mb-0">Detalle del periodo</h2>
</div>

<div class="card shadow-sm">
<div class="card-body">

<p><strong>Mes:</strong> {{ $periodo->mes }}</p>
<hr>

<p><strong>Año:</strong> {{ $periodo->anio }}</p>
<hr>

<p>
<strong>Fecha inicio:</strong>
{{ $periodo->fecha_inicio?->format('d/m/Y') }}
</p>

<hr>

<p>
<strong>Fecha fin:</strong>
{{ $periodo->fecha_fin?->format('d/m/Y') }}
</p>

<hr>

<p>
<strong>Estado:</strong>

@if($periodo->estado)
<span class="badge bg-success">Activo</span>
@else
<span class="badge bg-secondary">Inactivo</span>
@endif

</p>

@can('puede-operar')
<a href="{{ route('periodos.edit', $periodo) }}"
   class="btn btn-warning">
    <i class="bi bi-pencil me-1" aria-hidden="true"></i>
Editar
</a>
@endcan

</div>
</div>

@endsection
