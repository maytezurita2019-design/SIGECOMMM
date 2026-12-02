@extends('layouts.app')

@section('title', $esPerfilPropio ? 'Editar mis datos' : 'Editar usuario')

@section('content')

<h2>{{ $esPerfilPropio ? 'Editar mis datos' : 'Editar usuario' }}</h2>

<div class="card shadow-sm">
    <div class="card-body">

        @if($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ $esPerfilPropio ? route('perfil.update') : route('usuarios.update', $usuario) }}" method="POST">

            @csrf
            @method('PUT')

            <div class="row">
                @php($modoConductor = !$esPerfilPropio && \App\Support\ActoresSistema::normalizarRol($roles->firstWhere('id', old('rol_id', $usuario->rol_id))?->nombre) === 'CONDUCTOR')
                @unless($esPerfilPropio)
                    @include('usuarios.partials.ficha-conductor', ['conductorActualId' => $usuario->conductor?->id])
                @endunless

                @unless($esPerfilPropio && $usuario->esConductor())
                <div class="col-md-6 mb-3" data-solo-rol-general @if($modoConductor) hidden @endif>
                    <label class="form-label">Nombre *</label>

                    <input type="text"
                           name="nombre"
                           class="form-control"
                           value="{{ old('nombre', $usuario->nombre) }}"
                           @disabled($modoConductor) @required(!$modoConductor)>
                </div>

                <div class="col-md-6 mb-3" data-solo-rol-general @if($modoConductor) hidden @endif>
                    <label class="form-label">Apellido *</label>

                    <input type="text"
                           name="apellido"
                           class="form-control"
                           value="{{ old('apellido', $usuario->apellido) }}"
                           @disabled($modoConductor) @required(!$modoConductor)>
                </div>
                @endunless

                <div class="col-md-6 mb-3" data-solo-rol-general @if($modoConductor) hidden @endif>
                    <label class="form-label">Teléfono{{ $esPerfilPropio ? '' : ' *' }}</label>

                    <input type="tel"
                           name="telefono"
                           class="form-control"
                           value="{{ old('telefono', $usuario->telefono) }}"
                           maxlength="{{ $esPerfilPropio && $usuario->esConductor() ? 8 : 20 }}"
                           placeholder="Ej.: 71234567"
                           @disabled($modoConductor) @required(!$esPerfilPropio && !$modoConductor)>
                </div>

                <div class="col-md-6 mb-3">
                    <label class="form-label">Correo *</label>

                    <input type="email"
                           name="correo"
                           class="form-control"
                           value="{{ old('correo', $usuario->correo) }}"
                           required>
                </div>

                @unless($esPerfilPropio)
                <div class="col-md-6 mb-3">
                    <label class="form-label">Rol *</label>

                    <select name="rol_id"
                            class="form-select"
                            required>

                        @foreach($roles as $rol)

                            <option value="{{ $rol->id }}"
                                data-conductor="{{ \App\Support\ActoresSistema::normalizarRol($rol->nombre) === 'CONDUCTOR' ? '1' : '0' }}"
                                {{ old('rol_id', $usuario->rol_id) == $rol->id || (!old('rol_id') && \App\Support\ActoresSistema::normalizarRol($usuario->rol?->nombre) === 'TECNICO' && \App\Support\ActoresSistema::normalizarRol($rol->nombre) === 'TECNICO') ? 'selected' : '' }}>
                                {{ $rol->nombre_visible }}
                            </option>

                        @endforeach

                    </select>
                </div>

                <div class="col-md-6 mb-3">
                    <label for="estado" class="form-label">ESTADO *</label>

                    <select id="estado"
                            name="estado"
                            data-estado-actual="{{ (int) $usuario->estado }}"
                            class="form-select"
                            required>

                        <option value="1"
                            @selected(in_array(old('estado', $usuario->estado), ['1', 1, true], true))>
                            ACTIVO
                        </option>

                        <option value="0"
                            @selected(in_array(old('estado', $usuario->estado), ['0', 0, false], true))>
                            INACTIVO
                        </option>

                    </select>
                    @if($requiereAutorizacion && $autorizacionAcceso)
                        <div class="form-text">
                            Cambio de estado autorizado por el Técnico I.
                        </div>
                    @endif
                </div>
                @endunless

            </div>

            @unless($esPerfilPropio)
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="contrasena" class="form-label">Nueva contraseña</label>
                    <input id="contrasena" name="contrasena" type="password" class="form-control"
                           autocomplete="new-password" minlength="8" @disabled(!$restablecimientoDisponible)>
                    @error('contrasena')
                        <div class="text-danger">{{ $message }}</div>
                    @enderror
                </div>
                <div class="col-md-6 mb-3">
                    <label for="contrasena_confirmation" class="form-label">Confirmar nueva contraseña</label>
                    <input id="contrasena_confirmation" name="contrasena_confirmation" type="password" class="form-control"
                           autocomplete="new-password" minlength="8" @disabled(!$restablecimientoDisponible)>
                    @error('contrasena_confirmation')
                        <div class="text-danger">{{ $message }}</div>
                    @enderror
                </div>
            </div>

            @unless($restablecimientoDisponible)
                <p class="text-muted">El cambio de contraseña requiere la migración de control de credenciales.</p>
            @endunless

            @endunless

            <button type="submit"
                    class="btn btn-primary">
                <i class="bi bi-save me-1"></i>
                {{ $esPerfilPropio ? 'Actualizar' : 'Guardar' }}
            </button>

            <a href="{{ $esPerfilPropio ? route('perfil.show') : route('usuarios.index') }}"
               class="btn btn-secondary">
                <i class="bi bi-x-lg me-1" aria-hidden="true"></i>
                Cancelar
            </a>

        </form>

    </div>
</div>

@endsection
