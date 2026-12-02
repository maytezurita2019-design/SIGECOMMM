@extends('layouts.app')

@section('title', 'Vehículos · SIGECOM')

@push('styles')
<style>
.vehiculos-filtros { display: flex; align-items: end; flex-wrap: wrap; gap: .5rem; }
.vehiculos-filtros .form-label { display: block; margin-bottom: .2rem; }
.vehiculos-filtros > div { min-width: 0; }
.vehiculos-filtros :is(.form-control, .form-select, .vehiculos-filtro-botones .btn) { height: 36px; min-height: 36px; }
.vehiculos-filtro-unidad { flex: 1 1 9rem; max-width: 15rem; }
.vehiculos-filtro-placa { flex: 2 1 11rem; max-width: 24rem; }
.vehiculos-filtro-botones .btn { display: inline-flex; align-items: center; white-space: nowrap; }
.vehiculos-cantidad { position: relative; width: 4.5rem; }
.vehiculos-cantidad input { appearance: textfield; padding-inline-end: 1.5rem; }
.vehiculos-cantidad input::-webkit-inner-spin-button { appearance: none; }
.vehiculos-cantidad-flechas { position: absolute; inset: 1px 1px 1px auto; display: grid; width: 1.4rem; }
.vehiculos-cantidad-flechas button { border: 0; border-radius: .25rem; padding: 0; background: transparent; color: #08712f; font-size: .65rem; line-height: 1; }
.vehiculos-cantidad-flechas button:hover { background: #e5f4e9; }
#tablaVehiculos thead th { text-align: center; vertical-align: middle; }
@media (min-width: 768px) { #tablaVehiculos tbody td { text-align: center; } }
#tablaVehiculos .vehiculos-col-acciones { width: 7.5rem; min-width: 7.5rem; }
#tablaVehiculos .acciones-vehiculo .btn {
    display: inline-flex;
    flex: 0 0 32px;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    min-height: 32px;
    padding: 0;
}
@media (max-width: 767px) { #tablaVehiculos { min-width: 0 !important; width: 100%; } }
</style>
@endpush

@section('content')




<div class="d-flex justify-content-between align-items-start gap-3 flex-wrap mb-4">

    <div>

        <div class="small text-success fw-bold text-uppercase">
            Parque automotor
        </div>

        <h1 class="page-title h2 mb-1">
            Vehículos
        </h1>

        <p class="page-subtitle mb-0">
            Consulta y administración del parque automotor institucional.
        </p>

    </div>


    @can('puede-operar')

<a href="{{ route('vehiculos.create') }}"
           class="btn btn-success">

            <i class="bi bi-plus-circle me-1"></i>
            Nuevo vehículo

        </a>
    @endcan

</div>


{{-- CONTROLES DE TABLA --}}
<div class="card mb-3">
    <div class="card-body py-2">

        <form method="get" action="{{ route('vehiculos.index') }}" class="vehiculos-filtros">

            {{-- MOSTRAR --}}
            <div>
                <label for="cantidadVehiculos" class="form-label small">Mostrar</label>
                <div class="vehiculos-cantidad" data-audit-cantidad>
                    <input type="number" id="cantidadVehiculos" name="por_pagina" class="form-control form-control-sm"
                           min="10" max="30" step="20" value="{{ $porPagina }}" readonly>
                    <div class="vehiculos-cantidad-flechas">
                        <button type="button" data-cantidad="max" aria-label="Mostrar 30 vehículos"><i class="bi bi-chevron-up" aria-hidden="true"></i></button>
                        <button type="button" data-cantidad="min" aria-label="Mostrar 10 vehículos"><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                    </div>
                </div>
            </div>

            <div class="vehiculos-filtro-unidad">
                <label for="unidad_id" class="form-label small">Unidad</label>
                <select id="unidad_id" name="unidad_id" class="form-select form-select-sm">
                    <option value="">Todas</option>
                    @foreach($unidades as $unidad)
                        <option value="{{ $unidad->id }}" @selected($unidadId == $unidad->id)>{{ $unidad->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div class="vehiculos-filtro-placa">
                <label for="buscarVehiculo" class="form-label small">Buscar por placa</label>
                <input type="search" id="buscarVehiculo" name="buscar" class="form-control form-control-sm"
                       value="{{ $buscar }}" placeholder="Ingrese la placa" maxlength="100" autocomplete="off">
            </div>
            <div class="vehiculos-filtro-botones d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-outline-success">Filtrar</button>
                <a href="{{ route('vehiculos.index') }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Limpiar</a>
            </div>
        </form>

    </div>
</div>

{{-- TABLA --}}
<div class="card">

    <div class="table-responsive">

        <table class="table table-hover align-middle mb-0 tabla-responsive-cards"
       id="tablaVehiculos">

            <thead>

                <tr>
                    <th scope="col" class="numero-fila">N.º</th>
                    <th>Código</th>
                    <th>Placa</th>
                    <th>Tipo / Marca</th>
                    <th>Capacidad tanque</th>
                    <th>Unidad</th>
                    <th>Estado</th>
                    <th class="vehiculos-col-acciones">Acciones</th>
                </tr>

            </thead>


            <tbody>

                @forelse($vehiculos as $vehiculo)

    <tr data-vehiculo>

                        <td class="numero-fila" data-label="N.º">{{ $loop->iteration }}</td>

                        {{-- CÓDIGO --}}
                        <td data-label="Código">

                            <strong>
                                {{ $vehiculo->codigo }}
                            </strong>

                        </td>


                        {{-- PLACA --}}
                        <td data-label="Placa">

                            <span class="fw-bold">
                                {{ $vehiculo->placa }}
                            </span>

                        </td>


                        {{-- TIPO / MARCA --}}
                        <td data-label="Tipo / Marca">

                            {{ $vehiculo->tipo ?: '—' }}

                            @if($vehiculo->marca)

                                <span class="text-muted">
                                    · {{ $vehiculo->marca }}
                                </span>

                            @endif

                        </td>


                        {{-- UNIDAD --}}
                        <td data-label="Capacidad tanque">{{ $vehiculo->capacidad_tanque_formateada }}</td>
                        <td data-label="Unidad">

                            {{ $vehiculo->unidad->nombre ?? 'Sin unidad' }}

                        </td>


                        {{-- ESTADO --}}
                        <td data-label="Estado">

                            <span class="badge border bg-light text-dark">

                                <i class="bi {{ $vehiculo->estado
                                    ? 'bi-check-circle'
                                    : 'bi-pause-circle' }} me-1">
                                </i>

                                {{ $vehiculo->estado
                                    ? 'Activo'
                                    : 'Inactivo' }}

                            </span>

                        </td>


                      {{-- ACCIONES --}}
<td data-label="Acciones">

    <div class="d-flex gap-1 flex-nowrap justify-content-center align-items-center acciones-vehiculo">

        {{-- VER --}}
        <a href="{{ route('vehiculos.show', $vehiculo) }}"
           class="btn btn-sm btn-info text-white"
           title="Ver vehículo"
           aria-label="Ver vehículo">

            <i class="bi bi-eye"></i>

        </a>


        @can('puede-operar')
        <a href="{{ route('vehiculos.edit',$vehiculo) }}" class="btn btn-sm btn-outline-success" title="Editar vehículo" aria-label="Editar vehículo"><i class="bi bi-pencil" aria-hidden="true"></i></a>
        @endcan
        {{-- REPORTE --}}
        <a href="{{ route(
                'reportes.vehiculos',
                ['vehiculo_id' => $vehiculo->id]
            ) }}"
           class="btn btn-sm btn-success"
           title="Reporte del vehículo"
           aria-label="Reporte del vehículo">

            <i class="bi bi-bar-chart" aria-hidden="true"></i>

        </a>

    </div>

</td>
                @empty

                    <tr>

                        <td colspan="8"
                            class="text-center text-muted py-5">

                            <i class="bi bi-car-front fs-2 d-block mb-2"></i>

                            @if(($buscar ?? '') !== '')
                                No se encontraron vehículos con esa búsqueda.
                            @else
                                No hay vehículos registrados.
                            @endif

                        </td>

                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>


  {{-- PARTE INFERIOR --}}
<div class="card-footer bg-white">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

        <div id="infoVehiculos"
             class="small text-muted">
        </div>

        <ul id="paginacionVehiculos"
            class="pagination pagination-sm mb-0">
        </ul>

    </div>

</div>

@endsection
@push('scripts')
<script src="{{ asset('js/auditoria-cantidad.js') }}" defer></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const selector =
        document.getElementById('cantidadVehiculos');

    const filas = [
        ...document.querySelectorAll(
            '#tablaVehiculos tbody tr[data-vehiculo]'
        )
    ];

    const info =
        document.getElementById('infoVehiculos');

    const paginacion =
        document.getElementById('paginacionVehiculos');

    let paginaActual = 1;


    function mostrarPagina() {

        const cantidad =
            parseInt(selector.value);

        const total =
            filas.length;

        const totalPaginas =
            Math.max(1, Math.ceil(total / cantidad));

        if (paginaActual > totalPaginas) {
            paginaActual = totalPaginas;
        }

        const inicio =
            (paginaActual - 1) * cantidad;

        const fin =
            inicio + cantidad;


        // OCULTAR TODAS
        filas.forEach(function (fila) {

            fila.classList.add('d-none');

        });


        // MOSTRAR PÁGINA ACTUAL
        filas
            .slice(inicio, fin)
            .forEach(function (fila, indice) {

                fila.classList.remove('d-none');
                fila.querySelector('.numero-fila').textContent = inicio + indice + 1;

            });


        // INFORMACIÓN
        if (total === 0) {

            info.textContent =
                'No se encontraron vehículos.';

        } else {

            info.textContent =
                'Mostrando ' +
                (inicio + 1) +
                ' a ' +
                Math.min(fin, total) +
                ' de ' +
                total +
                ' vehículos';
        }


        crearPaginacion(totalPaginas);
    }


    function crearPaginacion(totalPaginas) {

        paginacion.innerHTML = '';

        if (totalPaginas <= 1) {
            return;
        }


        // ANTERIOR
        agregarBoton(
            '‹ Anterior',
            paginaActual - 1,
            paginaActual === 1
        );


        // SOLO 3 NÚMEROS
        let inicio =
            Math.max(1, paginaActual - 1);

        let fin =
            Math.min(totalPaginas, inicio + 2);

        inicio =
            Math.max(1, fin - 2);


        for (let pagina = inicio; pagina <= fin; pagina++) {

            agregarBoton(
                pagina,
                pagina,
                false,
                pagina === paginaActual
            );
        }


        // SIGUIENTE
        agregarBoton(
            'Siguiente ›',
            paginaActual + 1,
            paginaActual === totalPaginas
        );
    }


    function agregarBoton(
        texto,
        pagina,
        deshabilitado = false,
        activo = false
    ) {

        const li =
            document.createElement('li');

        li.className =
            'page-item' +
            (deshabilitado ? ' disabled' : '') +
            (activo ? ' active' : '');


        const boton =
            document.createElement('button');

        boton.type = 'button';
        boton.className = 'page-link';
        boton.textContent = texto;


        if (!deshabilitado) {

            boton.addEventListener('click', function () {

                paginaActual = pagina;

                mostrarPagina();

            });
        }


        li.appendChild(boton);

        paginacion.appendChild(li);
    }


    // CAMBIAR 10 / 30
    selector.addEventListener('change', function () {

        paginaActual = 1;

        mostrarPagina();

    });


    // CARGA INICIAL
    mostrarPagina();

});
</script>

@endpush
