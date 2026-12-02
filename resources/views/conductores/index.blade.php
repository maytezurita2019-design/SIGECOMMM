@extends('layouts.app')
@section('title','Conductores')
@push('styles')
<style>
    .conductores-col-acciones { width: 6rem; min-width: 6rem; }
    .conductores-acciones .btn {
        display: inline-flex;
        flex: 0 0 2.25rem;
        align-items: center;
        justify-content: center;
        width: 2.25rem;
        height: 2.25rem;
        min-height: 0;
        padding: 0;
    }
    .conductores-acciones .conductores-editar {
        --bs-btn-color: #fff;
        --bs-btn-bg: #b45309;
        --bs-btn-border-color: #b45309;
        --bs-btn-hover-color: #fff;
        --bs-btn-hover-bg: #92400e;
        --bs-btn-hover-border-color: #92400e;
    }
</style>
@endpush
@section('content')
<div class="d-flex justify-content-between mb-3"><h2>Conductores</h2>@can('conductores-gestionar')<a class="btn btn-success" href="{{ route('conductores.create') }}">Registrar conductor</a>@endcan</div>
<div class="card shadow-sm"><div class="card-body">
<form class="d-flex gap-2 mb-3" method="get"><label class="visually-hidden" for="buscar">Buscar</label><input class="form-control" id="buscar" name="buscar" value="{{ request('buscar') }}" placeholder="Nombre, CI, cargo, vehículo o unidad" maxlength="150"><button class="btn btn-success">Buscar</button></form>
<div class="table-responsive"><table class="table table-striped w-100">
<thead>
    <tr>
        <th scope="col" class="numero-fila">N.º</th>
        <th scope="col" style="width: 28%">Conductor</th>
        <th scope="col" class="text-nowrap" style="width: 1%">CI</th>
        <th scope="col">Cargo</th>
        <th scope="col">Vehículo asignado</th>
        <th scope="col">Unidad del vehículo</th>
        <th scope="col" class="text-nowrap" style="width: 1%">Estado</th>
        <th scope="col" class="conductores-col-acciones text-center">Acciones</th>
    </tr>
</thead><tbody>
@forelse($conductores as $c)
    @php($vehiculoAsignado = $c->asignacionActiva?->vehiculo)
    <tr>
        <td class="numero-fila">{{ $conductores->firstItem() + $loop->index }}</td>
        <td>{{ $c->nombre_visible }}</td>
        <td class="text-nowrap">{{ $c->ci }}</td>
        <td>{{ $c->cargo }}</td>
        <td>{{ $vehiculoAsignado ? $vehiculoAsignado->codigo.' · '.$vehiculoAsignado->placa : 'Sin vehículo asignado' }}</td>
        <td>{{ $vehiculoAsignado?->unidad?->nombre ?? '—' }}</td>
        <td>{{ $c->estado_cuenta_visible }}</td>
        <td class="text-center align-middle">
            <div class="conductores-acciones d-flex flex-nowrap justify-content-center align-items-center gap-1">
                <a class="btn btn-sm btn-success" href="{{ route('conductores.show', $c) }}"
                   title="Ver conductor" aria-label="Ver conductor">
                    <i class="bi bi-eye fs-6" aria-hidden="true"></i>
                </a>
                @can('conductores-gestionar')
                    <a class="btn btn-sm conductores-editar" href="{{ route('conductores.edit', $c) }}"
                       title="Editar conductor" aria-label="Editar conductor">
                        <i class="bi bi-pencil fs-6" aria-hidden="true"></i>
                    </a>
                @endcan
            </div>
        </td>
    </tr>
@empty
    <tr><td colspan="8">No existen conductores para esta búsqueda.</td></tr>
@endforelse
</tbody></table></div>{{ $conductores->links() }}</div></div>
@endsection
