@extends('layouts.app')
@section('title','Conductor')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/sigecom-conductor-ficha.css') }}">
@endpush
@section('content')
<div class="conductor-ficha">
<header class="cf-heading">
    <div class="d-flex flex-column align-items-start gap-2">
        <x-navigation.back-link :href="route('conductores.index')" />
        <h1 class="mb-0"><span>{{ $conductor->nombre_visible }}</span></h1>
    </div>
</header>
<section class="cf-card cf-person" aria-label="Información del conductor">
    <div class="cf-avatar"><i class="bi bi-person-badge-fill" aria-hidden="true"></i></div>
    <div class="cf-person-content">
        <div class="cf-person-heading">
            <h2>{{ $conductor->nombre_visible }}</h2><span class="cf-role">Conductor</span>
            <span class="cf-status {{ $conductor->estado_cuenta ? 'cf-active' : 'cf-ended' }}">{{ $conductor->estado_cuenta_visible }}</span>
        </div>
        <dl class="cf-details">
            <div><i class="bi bi-person-vcard" aria-hidden="true"></i><div><dt>CI</dt><dd>{{ $conductor->ci }}</dd></div></div>
            <div><i class="bi bi-card-checklist" aria-hidden="true"></i><div><dt>Categoría de licencia</dt><dd>{{ $conductor->categoria_licencia ?? 'Sin registrar' }}</dd></div></div>
            <div><i class="bi bi-briefcase" aria-hidden="true"></i><div><dt>Cargo</dt><dd>{{ $conductor->cargo }}</dd></div></div>
            <div><i class="bi bi-buildings" aria-hidden="true"></i><div><dt>Unidad del vehículo</dt><dd>{{ $conductor->asignacionActiva?->vehiculo?->unidad?->nombre ?? '—' }}</dd></div></div>
            <div><i class="bi bi-telephone" aria-hidden="true"></i><div><dt>Teléfono</dt><dd>{{ $conductor->telefono_contacto ?: 'No registrado' }}</dd></div></div>
        </dl>
        @can('conductores-gestionar')
            @if($conductor->usuario?->esConductor() && $conductor->usuario->autorizacionEstadoConductor())
                <p class="cf-account mb-0">Cambio de acceso autorizado. Pendiente del Administrador de Sistemas.</p>
            @endif
        @endcan
    </div>
</section>
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
@include('conductores.partials.asignaciones')
</div>
@endsection
