@extends('layouts.app')

@section('title', 'Detalle del combustible')

@section('content')

<div class="d-flex flex-column align-items-start gap-2 mb-3">
    <x-navigation.back-link :href="route('tipos-combustible.index')" />
    <h2 class="mb-0">Detalle del tipo de combustible</h2>
</div>

<div class="card shadow-sm">
    <div class="card-body">


        <p><strong>Nombre:</strong> {{ $tipoCombustible->nombre }}</p>
        <hr>

        <p>
            <strong>Unidad de medida:</strong>
            {{ $tipoCombustible->unidad_medida }}
        </p>
        <hr>

        <p>
            <strong>Estado:</strong>

            @if($tipoCombustible->estado)
                <span class="badge bg-success">Activo</span>
            @else
                <span class="badge bg-secondary">Inactivo</span>
            @endif
        </p>

        @can('puede-operar')
<a href="{{ route('tipos-combustible.edit', $tipoCombustible) }}"
           class="btn btn-warning">
            <i class="bi bi-pencil me-1" aria-hidden="true"></i>
            Editar
        </a>
@endcan

    </div>
</div>

@endsection
