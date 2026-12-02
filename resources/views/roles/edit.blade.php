@extends('layouts.app')

@section('title', 'Editar rol')

@section('content')

<div class="mb-4">
    <h2>Editar rol</h2>
    <p class="text-muted">Modificar información del rol</p>
</div>

<div class="card shadow-sm">
    <div class="card-body">

        @if ($errors->any())
            <div class="alert alert-danger">
                <ul class="mb-0">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @can('administrador')
        <form action="{{ route('roles.update', $rol) }}" method="POST">

            @csrf
            @method('PUT')

            <div class="mb-3">

                <label for="nombre" class="form-label">
                    Nombre
                </label>

                <input
                    type="text"
                    id="nombre"
                    class="form-control"
                    value="{{ $rol->nombre }}"
                    readonly>

            </div>

            <div class="mb-3">

                <label for="descripcion" class="form-label">
                    Descripción
                </label>

                <textarea
                    name="descripcion"
                    id="descripcion"
                    class="form-control"
                    maxlength="255"
                    rows="3">{{ old('descripcion', $rol->descripcion) }}</textarea>

            </div>

            <div class="mb-4">

                <label for="estado" class="form-label">
                    Estado
                </label>

                <select
                    name="estado"
                    data-estado-actual="{{ (int) $rol->estado }}"
                    id="estado"
                    class="form-select"
                    required>

                    <option
                        value="1"
                        @selected(in_array(old('estado', (int) $rol->estado), [1, '1', true], true))>
                        ACTIVO
                    </option>

                    <option
                        value="0"
                        @selected(in_array(old('estado', (int) $rol->estado), [0, '0', false], true))>
                        INACTIVO
                    </option>

                </select>

            </div>

            <div class="d-flex gap-2">

                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-save me-1"></i>
                    Guardar cambios
                </button>

                <a href="{{ route('roles.index') }}"
                   class="btn btn-secondary">
                    <i class="bi bi-x-lg me-1" aria-hidden="true"></i>
                    Cancelar
                </a>

            </div>

        </form>
        @endcan

    </div>
</div>

@endsection
