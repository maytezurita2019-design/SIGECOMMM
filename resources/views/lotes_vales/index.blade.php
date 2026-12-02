
@extends('layouts.app')

@section('title', 'Lotes de vales')

@section('content')

@include('vales_combustible.partials.lotes_entregas_nav')

@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="bi bi-check-circle me-2"></i>
        {{ session('success') }}

        <button type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Cerrar">
        </button>
    </div>
@endif

@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="bi bi-exclamation-triangle me-2"></i>
        {{ session('error') }}

        <button type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Cerrar">
        </button>
    </div>
@endif

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3 gestion-head">

    <h2>Lotes de vales por período</h2>

    @can('puede-operar')
<a class="btn gestion-create" title="Nuevo lote" aria-label="Nuevo lote"
       href="{{ route('lotes-vales.create') }}">
        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>
        Nuevo lote
    </a>
@endcan

</div>


<div class="card shadow-sm">

    <div class="card-body">

        <form method="GET" action="{{ route('lotes-vales.index') }}" class="mb-3 gestion-filters" data-filtros-automaticos data-filtros-calendario>
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-4 col-lg-3">
                    @php
                        $periodoCalendario = $periodosVisibles->find($periodoSeleccionado);
                    @endphp
                    <x-filtros.calendario-mes
                        etiqueta="Período"
                        :mes="$mes ?: ($periodoCalendario?->mes ?? 'todo')"
                        :anio="$anioSeleccionado"
                        :anio-minimo="1" :anio-maximo="9999" />
                </div>
                <div class="col-12 col-md-3 col-lg-2">
                    <label for="estado_lote" class="form-label">Estado</label>
                    <select name="estado_lote" id="estado_lote" class="form-select @error('estado_lote') is-invalid @enderror">
                        <option value="">Todos</option>
                        <option value="disponible" @selected(request('estado_lote') === 'disponible')>Disponible</option>
                        <option value="entregado" @selected(request('estado_lote') === 'entregado')>Entregado</option>
                    </select>
                    @error('estado_lote')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-12 col-md-5 col-lg-4">
                    <label for="numero_vale" class="form-label">Rango de vales</label>
                    <div class="input-group">
                        <span class="input-group-text bg-white text-success">
                            <i class="bi bi-search"></i>
                        </span>
                        <input
                            type="text"
                            name="numero_vale"
                            id="numero_vale"
                            class="form-control @error('numero_vale') is-invalid @enderror"
                            value="{{ request('numero_vale') }}"
                            placeholder="Ej. 000001-000020"
                        >
                        @error('numero_vale')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
                <div class="col-12 col-lg-3 d-flex flex-wrap gap-2">
                    <button type="submit" class="btn gestion-primary" title="Filtrar lotes" aria-label="Filtrar lotes">
                        <i class="bi bi-funnel me-1" aria-hidden="true"></i>Filtrar
                    </button>
                    <a href="{{ route('lotes-vales.index') }}" class="btn gestion-clear" title="Limpiar filtros" aria-label="Limpiar filtros">
                        <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>
                        Limpiar filtros
                    </a>
                </div>
            </div>
            <p id="periodos-sin-registros" class="form-text mb-0" role="status" @if($periodosVisibles->isNotEmpty()) hidden @endif>
                {{ $mes && $mes !== 'todo' ? 'No hay períodos registrados para el mes seleccionado.' : 'No hay períodos registrados para el año seleccionado.' }}
            </p>
        </form>

        <div class="table-responsive gestion-table-wrap">
        <table class="table table-hover align-middle gestion-table gestion-lotes">

            <thead class="table-light">
                <tr>
                    <th>Período</th>
                    <th>Rango</th>
                    <th>Recepción</th>
                    <th>Responsables</th>
                    <th>Cantidad</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>

            <tbody>

                @forelse($lotes as $loteVale)

                    @php
                        $entrega = $entregasPorLote->get($loteVale->id);
                        $entregado = $entrega !== null;
                    @endphp

                    <tr>

                        {{-- PERÍODO --}}
                        <td data-label="Período">
                            {{ $loteVale->periodo?->nombre ?? 'Sin período' }}
                        </td>

                        {{-- RANGO --}}
                        <td data-label="Rango">
                            <span class="gestion-range">{{ $loteVale->numero_inicial_formateado }}</span>
                            <span class="d-block text-muted">a</span>
                            <span class="gestion-range">{{ $loteVale->numero_final_formateado }}</span>
                        </td>

                        {{-- RECEPCIÓN --}}
                        <td data-label="Recepción">
                            {{ $loteVale->fecha_recepcion->format('d/m/Y') }}
                        </td>

                        {{-- RESPONSABLES --}}
                        <td data-label="Responsables">
                            <small class="d-block text-muted">Creado por</small>
                            @if($loteVale->usuario)
                                <span class="text-success fw-semibold">
                                    <i class="bi bi-person-check me-1"></i>
                                    {{ $loteVale->usuario->nombre }}
                                </span>
                            @else
                                <span class="text-muted">
                                    No registrado
                                </span>
                            @endif
                        <small class="d-block text-muted mt-1">Entregado por</small>
                            @if($entregado)
                                @if($entrega->usuario_nombre)
                                    <span class="text-success fw-semibold">
                                        <i class="bi bi-person-badge me-1"></i>
                                        {{ $entrega->usuario_nombre }}
                                    </span>
                                @else
                                    <span class="text-muted">
                                        Usuario no disponible
                                    </span>
                                @endif
                            @else
                                <span class="text-muted">
                                    Pendiente de entrega
                                </span>
                            @endif
                        </td>


{{-- CANTIDAD TOTAL DE VALES DEL LOTE --}}
<td data-label="Cantidad">
    <span class="fw-semibold">
        {{ $loteVale->numero_final - $loteVale->numero_inicial + 1 }}
    </span>
</td>


                        {{-- ESTADO --}}
                        <td data-label="Estado">
                            @if($entregado)

                                <span class="badge bg-primary">
                                    <i class="bi bi-shield-check me-1"></i>
                                    Entregado
                                </span>

                            @else

                                <span class="badge bg-success">
                                    <i class="bi bi-check-circle me-1"></i>
                                    Disponible
                                </span>

                            @endif
                        </td>

                        {{-- ACCIONES --}}
                        <td data-label="Acciones">

                            <div class="d-flex flex-wrap gap-1 gestion-actions">

                                {{-- VER --}}
                                <a
                                    href="{{ route('lotes-vales.show', $loteVale) }}"
                                    class="btn gestion-icon gestion-view gestion-lote-detalle"
                                    title="Ver lote"
                                    aria-label="Ver lote"
                                >
                                    <i class="bi bi-eye" aria-hidden="true"></i>
                                </a>

                                @can('puede-operar')
                                {{-- EDITAR --}}
                                @if($entregado)
                                    <button
                                        type="button"
                                        class="btn gestion-icon gestion-unavailable"
                                        title="No se puede editar porque este lote ya fue entregado a la Policía"
                                        aria-label="Edición bloqueada: lote entregado a Policía"
                                        disabled
                                    >
                                        <i class="bi bi-pen" aria-hidden="true"></i>
                                    </button>
                                @else
                                    @can('puede-operar')
<a
                                        href="{{ route('lotes-vales.edit', $loteVale) }}"
                                        class="btn gestion-icon gestion-edit"
                                        title="Editar lote"
                                        aria-label="Editar lote"
                                    >
                                        <i class="bi bi-pen" aria-hidden="true"></i>
                                    </a>
@endcan
                                @endif

                                {{-- ELIMINAR --}}
                                @if($entregado)
                                    <button
                                        type="button"
                                        class="btn gestion-icon gestion-unavailable"
                                        title="No se puede eliminar porque este lote ya fue entregado a la Policía"
                                        aria-label="Eliminación bloqueada: lote entregado a Policía"
                                        disabled
                                    >
                                        <i class="bi bi-trash" aria-hidden="true"></i>
                                    </button>
                                @else
                                    @can('puede-operar')
<form
                                        method="POST"
                                        action="{{ route('lotes-vales.destroy', $loteVale) }}"
                                        class="d-inline"
                                        onsubmit="return confirm('¿Está seguro de eliminar este lote?');"
                                    >
                                        @csrf
                                        @method('DELETE')

                                        <button
                                            type="submit"
                                            class="btn gestion-icon gestion-delete"
                                            title="Eliminar lote"
                                            aria-label="Eliminar lote"
                                        >
                                            <i class="bi bi-trash" aria-hidden="true"></i>
                                        </button>
                                    </form>
@endcan
                                @endif

                                @endcan
                            </div>

                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="7" class="text-center">
                            No se encontraron registros.
                        </td>
                    </tr>

                @endforelse

            </tbody>

        </table>
        </div>

    </div>

</div>

@endsection

