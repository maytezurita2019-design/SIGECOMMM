@extends('layouts.app')

@section('title', 'Detalle del organismo')

@section('content')

<div class="d-flex flex-column align-items-start gap-2 mb-3">
    <x-navigation.back-link :href="route('organismos-financiadores.index')" />
    <h2 class="mb-0">Detalle del organismo financiador</h2>
</div>

<div class="card shadow-sm">
    <div class="card-body">

        <p>
            <strong>Código:</strong>
            {{ $organismoFinanciador->codigo }}
        </p>

        <hr>

        <p>
            <strong>Nombre:</strong>
            {{ $organismoFinanciador->nombre }}
        </p>

        <hr>

        <p>
            <strong>Estado:</strong>

            @if($organismoFinanciador->estado)
                <span class="badge bg-success">Activo</span>
            @else
                <span class="badge bg-secondary">Inactivo</span>
            @endif
        </p>

        @can('puede-operar')
<a href="{{ route('organismos-financiadores.edit', $organismoFinanciador) }}"
           class="btn btn-warning">
            <i class="bi bi-pencil me-1" aria-hidden="true"></i>
            Editar
        </a>
@endcan

    </div>
</div>

@endsection
