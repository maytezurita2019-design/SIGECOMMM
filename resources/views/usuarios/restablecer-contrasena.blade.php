@extends('layouts.app')

@section('content')
<div class="container-fluid">
    <div class="d-flex flex-column align-items-start gap-2 mb-3">
        <x-navigation.back-link :href="route('usuarios.show', $usuario)" label="Volver al usuario" />
        <h3 class="mb-0">Restablecer contraseña</h3>
    </div>

    <div class="card shadow-sm">
        <div class="card-body">
            <p><strong>Usuario:</strong> {{ $usuario->name }}</p>

            @isset($temporal)
                <div class="alert alert-success">
                    <p class="mb-2">Contraseña temporal. Cópiela ahora, se muestra una sola vez.</p>
                    <code class="text-break">{{ $temporal }}</code>
                </div>
            @elseif($restablecimientoDisponible)
                <form action="{{ route('usuarios.actualizar-contrasena', $usuario) }}" method="POST" class="mb-3">
                    @csrf
                    @method('PUT')

                    <button type="submit" class="btn btn-primary">Generar contraseña temporal</button>
                </form>
            @else
                <p class="text-muted">El restablecimiento requiere la migración de control de credenciales.</p>
            @endisset

        </div>
    </div>
</div>
@endsection
