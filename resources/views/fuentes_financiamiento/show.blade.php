@extends('layouts.app')

@section('title', 'Detalle de fuente')

@section('content')

<div class="d-flex flex-column align-items-start gap-2 mb-3">
    <x-navigation.back-link :href="route('fuentes-financiamiento.index')" />
    <h2 class="mb-0">Detalle de fuente de financiamiento</h2>
</div>

<div class="card shadow-sm">
<div class="card-body">


<p><strong>Código:</strong> {{ $fuenteFinanciamiento->codigo }}</p>
<hr>

<p><strong>Nombre:</strong> {{ $fuenteFinanciamiento->nombre }}</p>
<hr>

<p>
    <strong>Descripción:</strong>
    {{ $fuenteFinanciamiento->descripcion ?? 'Sin descripción' }}
</p>

<hr>

<p>
    <strong>Estado:</strong>

    @if($fuenteFinanciamiento->estado)
        <span class="badge bg-success">Activo</span>
    @else
        <span class="badge bg-secondary">Inactivo</span>
    @endif
</p>

@can('puede-operar')
<a href="{{ route('fuentes-financiamiento.edit', $fuenteFinanciamiento) }}"
   class="btn btn-warning">
    <i class="bi bi-pencil me-1" aria-hidden="true"></i>
    Editar
</a>
@endcan

</div>
</div>

@endsection
