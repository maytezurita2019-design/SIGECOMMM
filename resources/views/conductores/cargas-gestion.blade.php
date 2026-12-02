@extends('layouts.app')
@section('title','Cargas de combustible – GAMS')
@section('plugins.Flatpickr', true)
@push('styles')
<link rel="stylesheet" href="{{ asset('css/sigecom-solicitudes-gestion.css') }}">
<link rel="stylesheet" href="{{ asset('css/sigecom-cargas.css') }}">
@endpush
@push('scripts')
<script src="{{ asset('js/cargas-listado.js') }}" defer></script>
<script src="{{ asset('js/auditoria-cantidad.js') }}" defer></script>
<script src="{{ asset('js/cargas-periodo.js') }}" defer></script>
<script src="{{ asset('js/auditoria-selectores.js') }}" defer></script>
@endpush
@section('content')
<div class="solicitudes-gestion cargas-gestion">
<header class="cargas-heading flex-wrap">
    <i class="bi bi-fuel-pump" aria-hidden="true"></i>
    <div><h1>Cargas de combustible – GAMS</h1><p>Consulta de vales emitidos y gestión de sus cargas.</p></div>
</header>
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
@if(session('advertencia_capacidad'))<p class="alert alert-warning" role="alert">{{ session('advertencia_capacidad') }}</p>@endif
<form id="cargas-filtros" class="cargas-filtros" method="get" action="{{ route('cargas-conductores.index') }}" aria-label="Filtros de vales y cargas" data-skip-submit-processing="true" data-busqueda-manual>
    @foreach(\Illuminate\Support\Arr::except($contexto['consulta'], ['buscar', 'conductor', 'conductor_id', 'estado', 'mes', 'anio', 'fecha_desde', 'fecha_hasta', 'por_pagina', 'page']) as $filtro => $valor)
        <input type="hidden" name="{{ $filtro }}" value="{{ $valor }}">
    @endforeach
    <div><label for="f-buscar">Buscar vale o placa </label><input type="search" class="form-control" id="f-buscar" name="buscar" maxlength="150" placeholder="N.º de vale o placa " value="{{ request('buscar') }}"></div>
    @include('auditoria.partials.selector', [
        'id' => 'f-conductor',
        'parametro' => 'conductor_id',
        'etiqueta' => 'Conductor',
        'todos' => 'Todos',
        'opciones' => $conductoresFiltro,
        'placeholder' => 'Buscar conductor...',
        'etiquetaBusqueda' => 'Buscar conductor',
        'sinResultados' => 'No se encontraron conductores',
        'marcarInactivos' => true,
    ])
    @php
        $estadoActual = request('estado') ?: 'TODOS';
        $estadosCarga = ['TODOS' => 'Todos', 'SIN_REPORTE' => 'Sin reporte', 'PENDIENTE' => 'Pendiente de verificación', 'VERIFICADO' => 'Verificada'];
        $etiquetasAplicadas = ['REPORTADO' => 'Reportada', 'OBSERVADO' => 'Observada', 'COMPLETADO' => 'Completada', 'ANULADO' => 'Anulada'];
        if (isset($etiquetasAplicadas[$estadoActual])) {
            $estadosCarga[$estadoActual] = $etiquetasAplicadas[$estadoActual];
        }
    @endphp
    <div><label for="f-estado">Estado de carga</label><select class="form-select" id="f-estado" name="estado">@foreach($estadosCarga as $valor=>$texto)<option value="{{ $valor }}" @selected($estadoActual===$valor)>{{ $texto }}</option>@endforeach</select></div>
    <div class="cargas-periodo">
        <label for="cargas-fecha">Período de carga</label>
        <div class="input-group">
            <input class="form-control" type="text" id="cargas-fecha" placeholder="Todas las gestiones" readonly>
            <button class="btn btn-outline-secondary" type="button" data-cargas-calendario aria-label="Abrir calendario de carga">
                <i class="bi bi-calendar3" aria-hidden="true"></i>
            </button>
        </div>
        @foreach(['fecha_desde', 'fecha_hasta', 'mes', 'anio'] as $campo)
            <input type="hidden" name="{{ $campo }}" value="{{ $contexto['consulta'][$campo] ?? '' }}">
        @endforeach
    </div>
    <div class="cargas-cantidad">
        <label for="cargas-cantidad">Mostrar</label>
        <div class="cargas-cantidad-control" data-audit-cantidad>
            <input id="cargas-cantidad" name="por_pagina" class="form-control" type="number"
                   min="10" max="30" step="20" value="{{ $vales->perPage() }}" readonly>
            <div class="cargas-cantidad-flechas">
                <button type="button" data-cantidad="max" aria-label="Aumentar registros por página" aria-controls="cargas-cantidad" @disabled($vales->perPage() === 30)>
                    <i class="bi bi-chevron-up" aria-hidden="true"></i>
                </button>
                <button type="button" data-cantidad="min" aria-label="Disminuir registros por página" aria-controls="cargas-cantidad" @disabled($vales->perPage() === 10)>
                    <i class="bi bi-chevron-down" aria-hidden="true"></i>
                </button>
            </div>
        </div>
    </div>
    <div class="cargas-buscar">
        <button class="btn btn-sm btn-success" type="submit"><i class="bi bi-search me-1" aria-hidden="true"></i>Buscar</button>
        <a class="btn btn-sm btn-outline-secondary" href="{{ route('cargas-conductores.index') }}"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Limpiar</a>
    </div>
</form>
<section class="cargas-panel" aria-label="Vales emitidos y estado de sus cargas">
<div class="solicitudes-tabla-wrap"><table class="solicitudes-tabla cargas-tabla"><thead><tr>
    <th scope="col" class="cargas-col-fecha">Fecha de emisión</th>
    <th scope="col">N.º de vale</th>
    <th scope="col">Vehículo</th>
    <th scope="col" class="cargas-col-conductor">Conductor</th>
    <th scope="col">Estado del vale</th>
    <th scope="col" class="cargas-col-acciones">Acciones</th>
</tr></thead><tbody>
@forelse($vales as $v)
<tr>
    <td class="text-nowrap">{{ $v->fecha?->format('d/m/Y') ?? '—' }}</td><td class="cargas-numero">{{ $v->numero_vale_visible }}</td>
    <td>{{ $v->vehiculo?->codigo ?? '—' }}<small>{{ $v->vehiculo?->placa }}</small></td><td class="solicitud-conductor">{{ $v->conductor_nombre ?: ($v->solicitudGams?->datos_conductor['nombre'] ?? '—') }}</td>
    <td>@include('vales_combustible.partials.estado', ['vale' => $v])</td>
    <td><div class="cargas-acciones">
        <a class="btn cargas-icono cargas-accion-ver" href="{{ route('cargas-conductores.show', ['vale' => $v, ...$contexto]) }}" title="Ver detalle" aria-label="Ver detalle"><i class="bi bi-eye" aria-hidden="true"></i></a>
    </div></td>
</tr>
@empty<tr><td colspan="6">No hay vales que coincidan con los filtros.</td></tr>@endforelse
</tbody></table></div>
<footer class="solicitudes-paginacion"><span>Mostrando {{ $vales->firstItem() ?? 0 }} a {{ $vales->lastItem() ?? 0 }} de {{ $vales->total() }} registros</span>{{ $vales->onEachSide(1)->links() }}</footer>
</section>
</div>
@endsection
