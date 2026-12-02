@extends('layouts.app')

@section('title', 'Roles')


@push('styles')

<style>

    /* TABLA DE ROLES */

    .tabla-roles {
        table-layout: fixed;
        width: 100%;
        min-width: 620px;
        border-collapse: collapse;
    }


    /* DIVISIONES DE LAS CELDAS */

    .tabla-roles th,
    .tabla-roles td {
        border: 1px solid #d6e2da !important;
        padding: .45rem .65rem;
        vertical-align: middle;
        overflow-wrap: anywhere;
    }


    /* ENCABEZADO VERDE CLARO */

    .tabla-roles thead th {
        background-color: #eaf7ee !important;
        color: #174c2b;
        font-weight: 700;
    }


    /* FILAS */

    .tabla-roles tbody td {
        background-color: #ffffff;
    }


    /* AL PASAR EL MOUSE */

    .tabla-roles tbody tr:hover td {
        background-color: #f3faf5;
    }


    /* ANCHO DE COLUMNAS */

    .tabla-roles th:nth-child(1),
    .tabla-roles td:nth-child(1) {
        width: 7%;
    }

    .tabla-roles th:nth-child(2),
    .tabla-roles td:nth-child(2) {
        width: 22%;
    }

    .tabla-roles th:nth-child(3),
    .tabla-roles td:nth-child(3) {
        width: 43%;
    }

    .tabla-roles th:nth-child(4),
    .tabla-roles td:nth-child(4) {
        width: 12%;
        text-align: center;
    }

    .tabla-roles th:nth-child(5),
    .tabla-roles td:nth-child(5) {
        width: 16%;
        text-align: center;
    }

    .tabla-roles .rol-accion {
        --bs-btn-color: #fff;
        --bs-btn-bg: var(--rol-accion-fondo);
        --bs-btn-border-color: var(--rol-accion-fondo);
        --bs-btn-hover-color: #fff;
        --bs-btn-hover-bg: var(--rol-accion-fondo);
        --bs-btn-hover-border-color: var(--rol-accion-fondo);
        --bs-btn-active-color: #fff;
        --bs-btn-active-bg: var(--rol-accion-fondo);
        --bs-btn-active-border-color: var(--rol-accion-fondo);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 34px;
        height: 34px;
        padding: 0;
        border-radius: .4rem;
    }

    .tabla-roles .rol-ver { --rol-accion-fondo: #087b9f; }
    .tabla-roles .rol-editar { --rol-accion-fondo: #aa4a05; }
    .tabla-roles .rol-accion:focus-visible { outline: 2px solid #174c2b; outline-offset: 2px; }

</style>

@endpush


@section('content')

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">

    <div>

        <h2 class="mb-1">
            Roles
        </h2>

        <p class="text-muted mb-0">
            Administración de roles del sistema
        </p>

    </div>


    @can('administrador')
        <a href="{{ route('roles.create') }}" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nuevo rol
        </a>
    @endcan
</div>

<div class="card shadow-sm">

    <div class="card-body">

        <div class="table-responsive">


            <table class="table table-bordered table-hover align-middle tabla-roles">


                <!-- ENCABEZADO -->

                <thead>

                    <tr>

                        <th scope="col" class="numero-fila">N.º</th>

                        <th>Nombre</th>

                        <th>Descripción</th>

                        <th>Estado</th>

                        <th>Acciones</th>

                    </tr>

                </thead>


                <!-- DATOS -->

                <tbody>

                    @forelse($roles as $rol)

                        <tr>


                            <td class="numero-fila">{{ $loop->iteration }}</td>


                            <!-- NOMBRE -->

                            <td>

                                <strong>
                                    {{ $rol->nombre_visible }}
                                    @if(strtoupper(trim($rol->nombre)) === 'TECNICO_II')
                                        <small class="text-muted">Legado · no seleccionable</small>
                                    @endif
                                </strong>

                            </td>


                            <!-- DESCRIPCIÓN -->

                            <td>

                                {{ $rol->descripcion ?? 'Sin descripción' }}

                            </td>


                            <!-- ESTADO -->

                            <td>

                                @if($rol->estado)

                                    <span class="badge bg-success">
                                        Activo
                                    </span>

                                @else

                                    <span class="badge bg-secondary">
                                        Inactivo
                                    </span>

                                @endif

                            </td>


                            <!-- ACCIONES -->

                            <td>
                                <div class="d-inline-flex align-items-center gap-1">
                                    <a href="{{ route('roles.show', $rol) }}" class="btn btn-sm rol-accion rol-ver" title="Ver rol" aria-label="Ver rol">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                    </a>
                                    @can('administrador')
                                        <a href="{{ route('roles.edit', $rol) }}" class="btn btn-sm rol-accion rol-editar" title="Editar rol" aria-label="Editar rol">
                                            <i class="bi bi-pencil" aria-hidden="true"></i>
                                        </a>
                                    @endcan
                                </div>
                            </td>


                        </tr>


                    @empty

                        <tr>

                            <td colspan="5"
                                class="text-center py-4 text-muted">

                                <i class="bi bi-inbox fs-3 d-block mb-2"></i>

                                No existen roles registrados.

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

    </div>

</div>

@endsection
