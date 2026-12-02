@extends('layouts.app')

@section('title', 'Detalle de estación')

@section('content')

<div class="d-flex flex-column align-items-start gap-2 mb-3">
    <x-navigation.back-link :href="route('estaciones-servicio.index')" />
    <h2 class="mb-0">Detalle de estación de servicio</h2>
</div>

<div class="card shadow-sm">
    <div class="card-body">

        <p>
            <strong>Nombre:</strong>
            {{ $estacionServicio->nombre }}
        </p>

        <hr>

        <p>
            <strong>Dirección:</strong>
            {{ $estacionServicio->direccion ?? '-' }}
        </p>

        <hr>

        <p>
            <strong>Teléfono:</strong>
            {{ $estacionServicio->telefono ?? '-' }}
        </p>

        <hr>

        <p>
            <strong>Estado:</strong>

            @if($estacionServicio->estado)
                <span class="badge bg-success">
                    Activo
                </span>
            @else
                <span class="badge bg-secondary">
                    Inactivo
                </span>
            @endif
        </p>

        @can('puede-operar')
<a href="{{ route('estaciones-servicio.edit', $estacionServicio) }}"
           class="btn btn-warning">
            <i class="bi bi-pencil me-1"></i>
            Editar
        </a>
@endcan

    </div>
</div>

@endsection
