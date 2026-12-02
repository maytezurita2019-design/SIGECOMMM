@extends('layouts.app')

@section('title', 'Detalle de apertura')

@section('content')

<div class="d-flex flex-column align-items-start gap-2 mb-3">
    <x-navigation.back-link :href="route('aperturas-programaticas.index')" />
    <h2 class="mb-0">Detalle de apertura programática</h2>
</div>

<div class="card shadow-sm">
<div class="card-body">

<p>
<strong>Código:</strong>
{{ $aperturaProgramatica->codigo }}
</p>

<hr>

<p>
<strong>Fuente de financiamiento:</strong>
{{ $aperturaProgramatica->fuenteFinanciamiento->codigo ?? '' }}
-
{{ $aperturaProgramatica->fuenteFinanciamiento->nombre ?? '-' }}
</p>

<hr>

<p>
<strong>Organismo financiador:</strong>
{{ $aperturaProgramatica->organismoFinanciador->codigo ?? '' }}
-
{{ $aperturaProgramatica->organismoFinanciador->nombre ?? '-' }}
</p>

<hr>

<p>
<strong>Estado:</strong>

@if($aperturaProgramatica->estado)
<span class="badge bg-success">Activo</span>
@else
<span class="badge bg-secondary">Inactivo</span>
@endif
</p>

@can('puede-operar')
<a href="{{ route('aperturas-programaticas.edit', $aperturaProgramatica) }}"
   class="btn btn-warning">
    <i class="bi bi-pencil me-1" aria-hidden="true"></i>
Editar
</a>
@endcan

</div>
</div>

@endsection
