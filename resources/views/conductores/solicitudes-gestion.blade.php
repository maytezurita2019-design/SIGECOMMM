@extends('layouts.app')
@section('title','Solicitudes de vales GAMS')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/sigecom-solicitudes-gestion.css') }}">
@endpush
@push('scripts')
<script src="{{ asset('js/solicitudes-gams.js') }}" defer></script>
@endpush
@section('content')
<div class="solicitudes-gestion">
<header><h1>Solicitudes de vales GAMS</h1><p>Gestión y aprobación de solicitudes de combustible</p></header>
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
@if(session('solicitud_aviso'))<div class="alert alert-info" role="status">{{ session('solicitud_aviso') }}</div>@endif
<form id="solicitudes-filtros" class="solicitudes-filtros" method="get" action="{{ route('solicitudes-vales.index') }}">
    <div><label for="f-estado">Estado:</label><select id="f-estado" name="estado" class="form-select"><option value="">Todos</option>@foreach(['PENDIENTE'=>'Pendiente','APROBADA'=>'Aprobada','RECHAZADA'=>'Rechazada','ATENDIDA'=>'Atendida'] as $valor=>$texto)<option value="{{ $valor }}" @selected(request('estado')===$valor)>{{ $texto }}</option>@endforeach</select></div>
    <div>
        <label for="f-conductor">Conductor:</label>
        <select id="f-conductor" name="conductor_id" class="form-select">
            <option value="">Todos los conductores</option>
            @foreach($conductoresFiltro as $c)
                @php($codigosVehiculo = $c->autorizaciones->pluck('vehiculo.codigo')->filter()->unique()->implode(', '))
                <option value="{{ $c->id }}" @selected((string)request('conductor_id')===(string)$c->id)>{{ $c->nombre_visible }} · {{ $codigosVehiculo ?: 'Sin código de vehículo' }}</option>
            @endforeach
        </select>
    </div>
    @foreach(['desde' => 'Desde', 'hasta' => 'Hasta'] as $campo => $etiqueta)
        <div>
            <label for="f-{{ $campo }}">{{ $etiqueta }}</label>
            <div class="solicitud-fecha" data-fecha>
                <div class="solicitud-fecha-campo">
                    <input class="form-control" type="date" id="f-{{ $campo }}" name="{{ $campo }}" value="{{ request($campo) }}">
                    <span class="solicitud-fecha-visible form-control" aria-hidden="true" hidden>
                        <span data-fecha-texto></span><i class="fas fa-calendar-alt"></i>
                    </span>
                </div>
            </div>
        </div>
    @endforeach
    <button class="btn btn-success" type="submit">Buscar</button>
    <a class="btn btn-outline-success" href="{{ route('solicitudes-vales.index', request()->only('por_pagina')) }}">Limpiar filtros</a>
</form>
@if(request('solicitud_id') && ($detalle=$solicitudes->first()))
<section class="solicitud-detalle" aria-labelledby="detalle-titulo">
    <div class="d-flex flex-column align-items-start gap-2 mb-3"><x-navigation.back-link :href="route('solicitudes-vales.index',request()->except('solicitud_id','page'))" label="Volver al listado de solicitudes" /><h2 id="detalle-titulo" class="mb-0">Detalle de la solicitud</h2></div>
    <p><strong>Conductor:</strong> {{ $detalle->datos_conductor['nombre'] ?? $detalle->conductor?->nombre_visible }} · <strong>CI:</strong> {{ $detalle->datos_conductor['ci'] ?? '—' }}</p>
    <p><strong>Unidad:</strong> {{ $detalle->datos_conductor['unidad'] ?? '—' }}</p>
    <p><strong>Tipo de vale solicitado:</strong> {{ $detalle->tipoCombustible?->nombre ?? 'Sin seleccionar' }}</p>
    <p><strong>Kilometraje / Horómetro:</strong> {{ $detalle->kilometraje ?? 'Sin registrar' }}</p>
    @if($detalle->observaciones)<p><strong>Observaciones:</strong> {{ $detalle->observaciones }}</p>@endif
    @if(filled($detalle->motivo_revision))
        @if($detalle->estado==='RECHAZADA')
            <small class="d-block text-muted">Motivo del rechazo: {{ $detalle->motivo_revision }}</small>
        @else
            <details class="small mt-1"><summary>Nota histórica de revisión</summary><p class="text-muted mb-0">{{ $detalle->motivo_revision }}</p><small>Nota conservada; el estado vigente es {{ $detalle->estado_etiqueta }}.</small></details>
        @endif
    @endif
    @if(auth()->user()->can('puede-operar') && $detalle->estado==='PENDIENTE')
    <form method="post" action="{{ route('solicitudes-vales.revisar',$detalle) }}">@csrf @method('PATCH')
        <label for="revision-motivo">Motivo del rechazo (obligatorio al rechazar)</label>
        <textarea class="form-control mb-3" id="revision-motivo" name="motivo" maxlength="1000">{{ old('motivo') }}</textarea>
        <button class="btn btn-success" name="decision" value="APROBADA">Aprobar</button>
        <button class="btn btn-outline-danger" name="decision" value="RECHAZADA">Rechazar</button>
    </form>
    @endif
    @if($detalle->estado==='APROBADA' || $detalle->estado==='ATENDIDA')
        @include('conductores.partials.acciones-solicitud',['s'=>$detalle])
    @endif
</section>
@endif
<div class="solicitudes-tamano">
    <label for="f-por-pagina">Mostrar</label>
    <select class="form-select" id="f-por-pagina" name="por_pagina" form="solicitudes-filtros" aria-describedby="solicitudes-tamano-unidad">
        @foreach([10, 30, 50, 100] as $cantidad)
            <option value="{{ $cantidad }}" @selected($solicitudes->perPage() === $cantidad)>{{ $cantidad }}</option>
        @endforeach
    </select>
    <span id="solicitudes-tamano-unidad">registros</span>
</div>
<div class="solicitudes-tabla-wrap"><table class="solicitudes-tabla solicitudes-tabla-listado">
<colgroup>
    <col class="col-numero">
    <col class="col-fecha">
    <col class="col-conductor">
    <col class="col-vehiculo">
    <col class="col-estado">
    <col class="col-vale">
    <col class="col-acciones">
</colgroup>
<thead><tr><th scope="col" class="numero-fila">N.º</th><th scope="col">Fecha y hora</th><th scope="col">Conductor</th><th scope="col">Vehículo</th><th scope="col">Estado</th><th scope="col">Vale emitido</th><th scope="col">Acciones</th></tr></thead><tbody>
@forelse($solicitudes as $s)
<tr>
    <td class="numero-fila">{{ $solicitudes->firstItem() + $loop->index }}</td><td class="text-nowrap">{{ $s->created_at?->timezone('America/La_Paz')->format('d/m/Y H:i') }}</td>
    <td class="solicitud-conductor"><strong>{{ $s->datos_conductor['nombre'] ?? $s->conductor?->nombre_visible }}</strong></td>
    <td>{{ $s->vehiculo?->codigo }} - {{ $s->vehiculo?->placa }}</td>
    <td><span class="solicitud-estado estado-{{ strtolower($s->estado) }}">{{ $s->estado_etiqueta }}</span>@if($s->estado==='RECHAZADA')<small>{{ $s->motivo_revision }}</small>@endif</td>
    <td>
        @if($s->vale)
            <a class="solicitud-vale" href="{{ route('solicitudes-vales.vale', ['valeCombustible' => $s->vale, ...$filtrosSolicitudes]) }}">{{ $s->vale->numero_vale_visible }}</a>
        @else
            <span class="text-muted">Sin emitir</span>
        @endif
    </td>
    <td class="solicitud-acciones">@include('conductores.partials.acciones-solicitud',['s'=>$s])</td>
</tr>
@empty<tr><td colspan="7">No se encontraron solicitudes con estos filtros.</td></tr>@endforelse
</tbody></table></div>
<footer class="solicitudes-paginacion">
    <span>Mostrando {{ $solicitudes->firstItem() ?? 0 }} a {{ $solicitudes->lastItem() ?? 0 }} de {{ $solicitudes->total() }} solicitudes</span>
    {{ $solicitudes->onEachSide(1)->links('conductores.partials.paginacion-solicitudes') }}
</footer>
</div>
@endsection
