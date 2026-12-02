@extends('layouts.app')
@section('title','Registro de partes diarios por vehículo')
@push('scripts')
<script src="{{ asset('js/partes-diarios-mensual.js') }}" defer></script>
@endpush
@section('content')
<style>
@media(max-width:575.98px){
 table.pm-tabla,.pm-tabla tbody{display:block;width:100%;min-width:0!important;max-width:100%}.pm-tabla thead{display:none}
 .pm-tabla tbody tr{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);border:1px solid #cfe3d8;border-radius:.5rem;padding:.35rem;margin-bottom:.75rem}
 .pm-tabla tbody td{display:block;border:0;min-width:0;white-space:normal;overflow-wrap:anywhere;padding:.4rem}
 .pm-tabla td[data-label]::before{content:attr(data-label);display:block;font-size:.75rem;color:#52675b;margin-bottom:.2rem}
 .pm-tabla tbody td:last-child{grid-column:1/-1}.pm-tabla select{width:100%}
}
</style>
<h1 class="h3 mb-3">Registro de partes diarios por vehículo</h1>
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form id="partes-consulta" method="get" class="card mb-3" data-skip-submit-processing="true"><div class="card-body row g-2 align-items-end">
<div class="col-sm-6 col-md-3"><label class="form-label" for="anio">Gestión</label><input class="form-control" id="anio" name="anio" type="number" min="2000" max="2100" value="{{ $filtros['anio'] }}" autocomplete="off" required></div>
<div class="col-sm-6 col-md-3"><label class="form-label" for="mes">Mes</label><select class="form-select" id="mes" name="mes">@foreach(range(1,12) as $m)<option value="{{ $m }}" @selected((int)$filtros['mes']===$m)>{{ \Carbon\Carbon::create(2026,$m,1)->locale('es')->translatedFormat('F') }}</option>@endforeach</select></div>
<div class="col-sm col-md"><label class="form-label" for="buscar">Código o placa</label><input class="form-control" id="buscar" name="buscar" value="{{ $filtros['buscar']??'' }}" maxlength="100" placeholder="Buscar vehículo"></div>
<div class="col-sm-auto d-flex gap-2">
    <button class="btn btn-success" type="submit">Consultar</button>
    <a id="partes-limpiar" class="btn btn-outline-secondary" href="{{ route('partes-diarios.index') }}">
        <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Limpiar
    </a>
</div>
</div></form>
<div class="card"><div class="card-body">
<p class="small text-muted">Solo vehículos GAMS con cargas registradas durante el mes seleccionado. PENDIENTE significa que aún no se registró una respuesta.</p>
@can('puede-operar')
<form id="partes-mensuales" method="post" action="{{ route('partes-diarios.store') }}" data-skip-submit-processing="true"
      data-mes="{{ \Carbon\Carbon::create(2026, $filtros['mes'], 1)->locale('es')->translatedFormat('F') }}">
@csrf
@foreach(['anio','mes','buscar'] as $campo)<input type="hidden" name="{{ $campo }}" value="{{ $filtros[$campo]??'' }}">@endforeach<input type="hidden" name="page" value="{{ $vehiculos->currentPage() }}">
@endcan
<div class="table-responsive"><table class="table table-sm align-middle pm-tabla"><thead><tr><th>Código del vehículo</th><th>Placa</th><th>Cargas del mes</th><th>Presentación de parte diario</th></tr></thead><tbody>
@forelse($vehiculos as $v)
@php($estado=\App\Services\PartesMensuales::estado($partes,$v->id,sprintf('%04d-%02d',$filtros['anio'],$filtros['mes'])))
<tr><td data-label="Código">{{ $v->codigo }}</td><td data-label="Placa">{{ $v->placa }}</td><td data-label="Cargas del mes">{{ $v->cargas_mes }}</td><td data-label="Presentación de parte diario">
    @can('puede-operar')
        <select class="form-select form-select-sm" aria-label="Presentación {{ $v->codigo }}"
                data-vehiculo="{{ $v->id }}" data-codigo="{{ $v->codigo }}" data-placa="{{ $v->placa }}"
                data-estado="{{ $estado }}">
            <option value="" @selected($estado==='PENDIENTE') @disabled($estado!=='PENDIENTE')>PENDIENTE</option>
            <option value="1" @selected($estado==='SÍ')>SÍ</option>
            <option value="0" @selected($estado==='NO')>NO</option>
        </select>
    @else
        {{ $estado }}
    @endcan
</td></tr>
@empty<tr><td colspan="4">No hay vehículos GAMS con cargas registradas en este período.</td></tr>@endforelse
</tbody></table></div>
@can('puede-operar')
    @if($vehiculos->isNotEmpty())
        <button id="partes-guardar" class="btn btn-success" type="submit" disabled>Guardar cambios</button>
    @endif
    </form>
    @if($vehiculos->isNotEmpty())
        <dialog id="partes-confirmacion" class="border rounded p-3 text-body bg-body"
                style="width: min(36rem, calc(100% - 2rem)); max-height: 85vh"
                aria-labelledby="partes-confirmacion-titulo">
            <h2 id="partes-confirmacion-titulo" class="h5">Confirmar cambios de presentación</h2>
            <p>Mes <strong id="partes-confirmacion-mes"></strong> · Gestión <strong>{{ $filtros['anio'] }}</strong></p>
            <ul id="partes-confirmacion-lista"></ul>
            <form method="dialog" class="d-flex flex-wrap justify-content-end gap-2" data-skip-submit-processing="true">
                <button class="btn btn-outline-secondary" type="submit" value="cancelar" autofocus>Cancelar</button>
                <button class="btn btn-success" type="button" id="partes-confirmar">Confirmar registro</button>
            </form>
        </dialog>
    @endif
@endcan
<div class="mt-3">{{ $vehiculos->links() }}</div>
</div></div>
@endsection
