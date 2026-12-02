@extends('layouts.app')
@section('title','Mi perfil')
@section('content')

@include('conductores.partials.navegacion',['seccion'=>'perfil'])
@if(session('password_success'))
    <div class="alert alert-success" role="status">{{ session('password_success') }}</div>
@endif
<div class="card"><div class="card-body"><dl class="row mb-0">
    <dt class="col-md-3">Nombre completo</dt><dd class="col-md-9">{{ $conductor->usuario->name }}</dd>
    <dt class="col-md-3">CI</dt><dd class="col-md-9">{{ $conductor->ci }}</dd>
    <dt class="col-md-3">Cargo</dt><dd class="col-md-9">{{ $conductor->cargo }}</dd>
    <dt class="col-md-3">Unidad del vehículo</dt><dd class="col-md-9">{{ $conductor->asignacionActiva?->vehiculo?->unidad?->nombre ?? '—' }}</dd>
    <dt class="col-md-3">Correo</dt><dd class="col-md-9">{{ $conductor->usuario->correo }}</dd>
    <dt class="col-md-3">Teléfono</dt><dd class="col-md-9">{{ $conductor->telefono_contacto ?: 'No registrado' }}</dd>
    <dt class="col-md-3">Rol</dt><dd class="col-md-9">{{ $conductor->usuario->rol->nombre_visible ?? 'Sin rol' }}</dd>
    <dt class="col-md-3">Estado</dt><dd class="col-md-9">{{ $conductor->estado_cuenta_visible }}</dd>
</dl>
    <div class="d-flex flex-wrap gap-2 mt-3">
        <a href="{{ route('password.cambio.mostrar') }}" class="btn btn-outline-primary">Cambiar contraseña</a>
    </div>
</div></div>
<div class="card"><div class="card-header">Mis vehículos autorizados</div><div class="card-body table-responsive">
    <table class="table table-striped"><thead><tr><th>Código</th><th>Placa</th><th>Desde</th><th>Disponibilidad</th></tr></thead><tbody>
    @forelse($conductor->autorizaciones->whereNull('hasta')->filter(fn($a)=>$a->desde->lte(now())) as $a)
        <tr><td>{{ $a->vehiculo->codigo }}</td><td>{{ $a->vehiculo->placa }}</td><td>{{ $a->desde->format('d/m/Y H:i') }}</td><td>{{ $a->vehiculo->estado ? 'Disponible para solicitudes' : 'Vehículo inactivo' }}</td></tr>
    @empty
        <tr><td colspan="4">Sin vehículo asignado</td></tr>
    @endforelse
    </tbody></table>
</div></div>
@endsection
