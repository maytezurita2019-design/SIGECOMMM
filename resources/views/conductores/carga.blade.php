@extends('layouts.app')
@php
    $puedeReportar = auth()->user()->esConductor() && $vale->estado === 'EMITIDO'
        && in_array($vale->consumo_verificacion, [null, 'OBSERVADO'], true);
    $verConsumo = request()->query('ver') === 'consumo' && $vale->tieneReporteCarga();
@endphp
@section('title', $puedeReportar && !$verConsumo ? 'Reportar carga de combustible' : 'Carga de combustible')
@section('content')
@if($puedeReportar && !$verConsumo)
    <h1 class="h3 mb-3">Reportar carga de combustible</h1>
    @include('conductores.partials.reporte-carga')
@else
@include('conductores.partials.navegacion',['seccion'=>'cargas','tituloConductor'=>'Carga · '.$vale->numero_vale_visible])
<div class="card"><div class="card-body"><p>{{ $vale->conductor_nombre }} · CI {{ $vale->conductor_ci }} · {{ $vale->conductor_cargo }}</p><p>{{ $solicitud?->datos_conductor['unidad'] ?? 'Sin unidad registrada' }} · Vehículo {{ $vale->vehiculo->codigo }} · Placa {{ $vale->vehiculo->placa }}</p><p>Estado del vale: {{ $vale->estado_funcional }} · Carga: {{ $vale->estado_verificacion_carga }}</p>
<dl class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><dt>Fecha de carga</dt><dd>{{ $vale->fecha_carga?->format('d/m/Y') ?? 'Sin registrar' }}</dd></div>
    <div class="col-6 col-lg-3"><dt>N.º de comprobante o factura</dt><dd>{{ $vale->numero_factura ?? 'Sin registrar' }}</dd></div>
    <div class="col-6 col-lg-3"><dt>Cantidad (litros)</dt><dd>{{ \App\Support\FormatoCombustible::litros($vale->cantidad_litros, 'Sin registrar') }}</dd></div>
    <div class="col-6 col-lg-3"><dt>Precio unitario</dt><dd>{{ \App\Support\FormatoCombustible::precio($vale->precio_unitario, 'Sin calcular') }}</dd></div>
    <div class="col-6 col-lg-3"><dt>Importe total</dt><dd>{{ \App\Support\FormatoCombustible::importe($vale->total, 'Sin calcular') }}</dd></div>
    <div class="col-6 col-lg-3"><dt>Combustible</dt><dd>{{ $vale->tipoCombustible?->nombre ?? '—' }}</dd></div>
    <div class="col-6 col-lg-3"><dt>Estación de servicio</dt><dd>{{ $vale->estacionServicio?->nombre ?? '—' }}</dd></div>
</dl>
@if($verConsumo && $puedeReportar && $vale->consumo_verificacion === 'OBSERVADO')
    <a class="btn btn-success mb-3" href="{{ route('cargas-conductores.show', $vale) }}">Corregir carga</a>
@endif
@if($vale->comprobante_consumo) <a href="{{ route('cargas-conductores.comprobante',$vale) }}">Descargar comprobante privado</a> @endif
@if($vale->consumo_observacion) <p class="alert alert-warning">{{ $vale->consumo_observacion }}</p> @endif
@if($errors->any()) <div class="alert alert-danger"><ul>@foreach($errors->all() as $e) <li>{{ $e }}</li> @endforeach</ul></div> @endif
@if(session('advertencia_capacidad'))<p class="alert alert-warning" role="alert">{{ session('advertencia_capacidad') }}</p>@endif
</div></div>
@endif
@endsection
