@extends('layouts.app')

@section('title', $esPerfilPropio ? 'Mi perfil' : 'Detalle del usuario')

@section('content')

<div class="d-flex flex-column align-items-start gap-2 mb-4">
    <x-navigation.back-link :href="$esPerfilPropio ? route($usuario->esConductor() ? 'conductor.inicio' : 'dashboard') : route('usuarios.index')" />

    <div>
        <h2>{{ $esPerfilPropio ? 'Mi perfil' : 'Detalle del usuario' }}</h2>
        <p class="text-muted">Información registrada</p>
    </div>

</div>


@if(session('password_success'))
    <div class="alert alert-success" role="status">{{ session('password_success') }}</div>
@endif

<div class="card shadow-sm">

    <div class="card-body">


        <p>
            <strong>Nombre:</strong>
            {{ $usuario->nombre }}
            {{ $usuario->apellido }}
        </p>

        <hr>

        <p>
            <strong>Teléfono:</strong>
            {{ ($usuario->esConductor() ? $usuario->conductor?->telefono_contacto : $usuario->telefono) ?? 'No registrado' }}
        </p>

        <hr>

        <p>
            <strong>Correo:</strong>
            {{ $usuario->correo }}
        </p>

        <hr>

        <p>
            <strong>Rol:</strong>
            {{ $usuario->rol->nombre_visible ?? 'Sin rol' }}
        </p>

        <hr>

        <p @class(['mb-0' => !$esPerfilPropio])>
            <strong>Estado:</strong>

            @if($usuario->estado)

                <span class="badge bg-success">
                    Activo
                </span>

            @else

                <span class="badge bg-secondary">
                    Inactivo
                </span>

            @endif

        </p>

        @if($esPerfilPropio)
            @if(\App\Support\ActoresSistema::permite(auth()->user(), ['ADMINISTRADOR']))
                <a href="{{ route('perfil.edit') }}" class="btn btn-warning">
                    <i class="bi bi-pencil me-1"></i>
                    Editar mis datos
                </a>
            @endif
            <a href="{{ route('password.cambio.mostrar') }}" class="btn btn-outline-primary">Cambiar contraseña</a>
        @endif

    </div>

</div>

@endsection
