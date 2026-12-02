@extends('layouts.app')

@section('title', 'Detalle del rol')

@section('content')

<div class="d-flex flex-column align-items-start gap-2 mb-4">
    <x-navigation.back-link :href="route('roles.index')" />

    <div>
        <h2>Detalle del rol</h2>
        <p class="text-muted mb-0">
            Información registrada
        </p>
    </div>

</div>

<div class="card shadow-sm">

    <div class="card-body">

        <div class="row mb-3">

            <div class="col-md-3">
                <strong>Nombre</strong>
            </div>

            <div class="col-md-9">
                {{ $rol->nombre_visible }}
                @if(strtoupper(trim($rol->nombre)) === 'TECNICO_II')
                    <small class="text-muted">Legado · no seleccionable</small>
                @endif
            </div>

        </div>

        <hr>

        <div class="row mb-3">

            <div class="col-md-3">
                <strong>Descripción</strong>
            </div>

            <div class="col-md-9">
                {{ $rol->descripcion ?? 'Sin descripción' }}
            </div>

        </div>

        <hr>

        <div class="row mb-3">

            <div class="col-md-3">
                <strong>Estado</strong>
            </div>

            <div class="col-md-9">

                @if($rol->estado)

                    <span class="badge bg-success">
                        Activo
                    </span>

                @else

                    <span class="badge bg-secondary">
                        Inactivo
                    </span>

                @endif

            </div>

        </div>

        <hr>

        <h3 class="h5">Permisos de acceso</h3>
        @if($accesos)
            <p class="text-muted">Rutas autenticadas habilitadas para este perfil. Cada operación puede aplicar validaciones adicionales.</p>
            <ul class="mb-0">
                @foreach($accesos as $acceso)
                    <li><code>{{ $acceso }}</code></li>
                @endforeach
            </ul>
        @else
            <p class="text-muted mb-0">Este rol no tiene acceso a rutas autenticadas.</p>
        @endif

    </div>

</div>

@endsection
