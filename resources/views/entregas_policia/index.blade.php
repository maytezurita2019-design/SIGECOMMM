@extends('layouts.app')
@section('title','Asignaciones a Policía')
@section('content')
<div class="ep-screen" data-entregas-live>
@include('entregas_policia.partials.estilo')
@include('vales_combustible.partials.lotes_entregas_nav')
<div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4"><div><h1><i class="bi bi-shield-check me-2" aria-hidden="true"></i>Asignaciones a Policía</h1><p class="text-muted mb-0">Entrega y seguimiento de los vales policiales.</p></div>@can('puede-operar')<a class="btn ep-primary" href="{{ route('entregas-policia.create') }}"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i> Nueva entrega a Policía</a>@endcan</div>
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
@include('entregas_policia.partials.filtros')
<p class="text-muted small mb-2" role="status" data-update-status hidden></p>
<div class="card"><div class="table-responsive">
    <table class="table ep-entregas">
        <thead><tr>
            <th scope="col">Fecha de entrega</th>
            <th scope="col">Contrato</th>
            <th scope="col">Rango</th>
            <th scope="col" class="text-end">Cantidad</th>
            <th scope="col" class="text-end">Acciones</th>
        </tr></thead>
        <tbody data-live-rows>@include('entregas_policia.partials.filas_entregas')</tbody>
    </table>
</div></div>
<div class="mt-3" data-live-pagination>
    {{ $entregas->links('conductores.partials.paginacion-solicitudes', ['etiquetaPaginacion' => 'Páginas de entregas']) }}
</div>
<noscript><p class="text-muted">Use Filtrar para actualizar los datos.</p></noscript>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/entregas-policia.js') }}" defer></script>
@endpush
