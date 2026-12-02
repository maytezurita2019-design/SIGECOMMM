@extends('layouts.app')

@section('title', 'Detalle de la carga')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/sigecom-cargas.css') }}">
@endpush

@section('content')
<div class="d-flex flex-column align-items-start gap-2 mb-3">
    <x-navigation.back-link :href="$volverCargas" label="Volver al listado de cargas" />
    <h2 class="mb-0 text-success">Detalle de la carga · {{ $valeCombustible->numero_vale_visible }}</h2>
</div>

@if(session('success'))<p class="alert alert-success">{{ session('success') }}</p>@endif
@if(session('advertencia_capacidad'))<p class="alert alert-warning" role="alert">{{ session('advertencia_capacidad') }}</p>@endif
@if($errors->any())<p class="alert alert-danger">{{ $errors->first() }}</p>@endif

<div class="card shadow-sm mb-3">
    <div class="card-body">
        <dl class="row mb-0">
            <div class="col-md-4"><dt>Fecha de emisión</dt><dd>{{ $valeCombustible->fecha?->format('d/m/Y') ?? 'Sin registrar' }}</dd></div>
            <div class="col-md-4"><dt>Conductor</dt><dd>{{ $valeCombustible->conductor_nombre ?: ($valeCombustible->solicitudGams?->datos_conductor['nombre'] ?? 'Sin registrar') }}</dd></div>
            <div class="col-md-4"><dt>Vehículo y placa</dt><dd>{{ $valeCombustible->vehiculo?->codigo ?? '—' }} · {{ $valeCombustible->vehiculo?->placa ?? '—' }}</dd></div>
            <div class="col-md-4"><dt>Combustible</dt><dd>{{ $valeCombustible->tipoCombustible?->nombre ?? '—' }}</dd></div>
            <div class="col-md-4"><dt>Kilometraje u horómetro</dt><dd>{{ $valeCombustible->kilometraje ?? 'Sin registrar' }}</dd></div>
            <div class="col-md-4"><dt>Estado del vale</dt><dd>@include('vales_combustible.partials.estado', ['vale' => $valeCombustible])</dd></div>
            <div class="col-md-4">
                <dt>Estado de carga</dt>
                <dd>
                    @php
                        $estado = $valeCombustible->estado_carga_unificada;
                        [$icono, $etiqueta] = match ($estado) {
                            'INVALIDADO' => ['bi-x-circle', 'Invalidado'],
                            'VERIFICADO' => ['bi-check-lg', 'Verificada'],
                            'PENDIENTE' => ['bi-clock', $valeCombustible->consumo_verificacion === 'OBSERVADO' ? 'Observada' : 'Pendiente de verificación'],
                            default => ['bi-dash-circle', 'Sin reporte'],
                        };
                    @endphp
                    <span class="cargas-estado {{ $estado === 'INVALIDADO' ? 'text-bg-danger' : 'carga-'.strtolower($estado) }}">
                        <i class="bi {{ $icono }}" aria-hidden="true"></i> {{ $etiqueta }}
                    </span>
                </dd>
            </div>
            @if($valeCombustible->estado === 'ANULADO')
                <div class="col-md-4"><dt>Motivo de anulación</dt><dd>{{ $valeCombustible->motivo_anulacion ?? 'Sin registrar' }}</dd></div>
                <div class="col-md-4"><dt>Fecha de anulación</dt><dd>{{ $valeCombustible->fecha_anulacion?->format('d/m/Y H:i') ?? 'Sin registrar' }}</dd></div>
            @endif
        </dl>
    </div>
</div>

@if($valeCombustible->tieneReporteCarga())
    @if($valeCombustible->esMunicipal() && $valeCombustible->tieneReporteCarga())
        <div class="card shadow-sm">
            <div class="card-header d-flex flex-wrap align-items-center gap-2">
                Consumo registrado
            </div>
            <div class="card-body">
                @if($valeCombustible->consumoInvalidado())
                    <p class="alert alert-warning">Consumo invalidado por la anulación del vale. Los datos se conservan como historial.</p>
                @endif
                @if(!$valeCombustible->consumo_verificacion && $valeCombustible->estado === 'COMPLETADO')<p class="text-muted">Registro histórico sin evidencia de verificación municipal.</p>@endif
                @if($valeCombustible->comprobante_consumo)<p><a href="{{ route('cargas-conductores.comprobante',$valeCombustible) }}">Ver fotografía privada</a> · No sustituye la factura física.</p>@endif
                <dl class="row">
                    <dt class="col-sm-4">Número de factura</dt><dd class="col-sm-8">{{ $valeCombustible->numero_factura ?: 'Sin registrar' }}</dd>
                    <dt class="col-sm-4">Fecha real de carga</dt><dd class="col-sm-8">{{ $valeCombustible->fecha_carga?->format('d/m/Y') ?? 'Sin registrar' }}</dd>
                    <dt class="col-sm-4">Litros</dt><dd class="col-sm-8">{{ \App\Support\FormatoCombustible::litros($valeCombustible->cantidad_litros) }}</dd>
                    <dt class="col-sm-4">Precio unitario histórico (Bs/L)</dt><dd class="col-sm-8">{{ \App\Support\FormatoCombustible::precio($valeCombustible->precio_unitario, 'Sin registrar') }}</dd>
                    <dt class="col-sm-4">Total calculado</dt><dd class="col-sm-8">{{ \App\Support\FormatoCombustible::importe($valeCombustible->total) }}</dd>
                    @if($valeCombustible->total_factura !== null)
                        <dt class="col-sm-4">Total impreso en factura</dt><dd class="col-sm-8">{{ \App\Support\FormatoCombustible::importe($valeCombustible->total_factura) }}</dd>
                        @if($valeCombustible->total !== null)
                            <dt class="col-sm-4">Diferencia (factura − calculado)</dt>
                            <dd class="col-sm-8">{{ \App\Support\FormatoCombustible::importe((string) \Brick\Math\BigDecimal::of($valeCombustible->total_factura)->minus($valeCombustible->total)) }}</dd>
                        @endif
                    @endif
                    <dt class="col-sm-4">Fecha y hora del registro</dt><dd class="col-sm-8">{{ ($valeCombustible->consumo_enviado_en ?? $valeCombustible->uso_registrado_en)?->format('d/m/Y H:i:s') ?? 'Sin registrar' }}</dd>
                    @if($valeCombustible->consumo_revisado_en || $valeCombustible->consumo_revisado_por)
                        <dt class="col-sm-4">Última revisión</dt>
                        <dd class="col-sm-8">
                            {{ $valeCombustible->consumo_revisado_en?->format('d/m/Y H:i:s') ?? 'Sin fecha registrada' }}
                            @if($valeCombustible->consumo_revisado_por)
                                · {{ $valeCombustible->revisorConsumo?->name ?? 'Usuario #'.$valeCombustible->consumo_revisado_por }}
                            @endif
                        </dd>
                    @endif
                </dl>
                @if($valeCombustible->consumo_observacion)
                    <p class="alert alert-warning">{{ $valeCombustible->consumo_observacion }}</p>
                @endif
                @if(auth()->user()?->can('vales-gams-operar') && (int) $valeCombustible->consumo_reportado_por !== (int) auth()->id())
                    @if($valeCombustible->reporteCompletoParaVerificar())
                    <form method="POST" action="{{ route('vales-combustible.consumo.verificar', ['valeCombustible' => $valeCombustible, ...$contexto]) }}" class="mb-3" data-skip-submit-processing="true" onsubmit="return confirm('¿Confirma que comparó este consumo con el detalle mensual y la factura de la estación y todos los datos coinciden?')">
                        @csrf
                        <button class="btn btn-success" type="submit">VERIFICAR CONSUMO</button>
                    </form>
                    @endif
                @endif
                @can('vales-gams-operar')
                    @if($valeCombustible->cargaPendienteDeVerificacion())
                        <a class="btn btn-outline-primary mt-3" href="{{ route('cargas-conductores.edit', ['vale' => $valeCombustible, ...$contexto]) }}">Corregir carga</a>
                    @endif
                @endcan
            </div>
        </div>
    @endif
@else
    <p class="alert alert-info">Este vale todavía no tiene consumo registrado.</p>
    @can('vales-gams-operar')
        @if($valeCombustible->estado === 'EMITIDO')
            <div class="card shadow-sm">
                <div class="card-body">
                    <details @if($errors->hasAny(['fecha_carga', 'cantidad_litros', 'numero_factura', 'justificacion'])) open @endif>
                        <summary class="text-success fw-semibold">Registrar carga por excepción</summary>
                        <form class="mt-3" method="POST" data-capacidad-tanque="{{ $valeCombustible->vehiculo?->capacidad_tanque_litros }}" action="{{ route('cargas-conductores.excepcion', ['vale' => $valeCombustible, ...$contexto]) }}">
                            @csrf
                            <div class="row g-3 mb-3">
                                <div class="col-sm-4">
                                    <label class="form-label" for="fecha_carga">Fecha real de carga</label>
                                    <input class="form-control" id="fecha_carga" name="fecha_carga" type="date" value="{{ old('fecha_carga') }}"
                                           min="{{ $valeCombustible->fecha?->toDateString() }}" max="{{ today(config('app.timezone'))->toDateString() }}" required>
                                </div>
                                <div class="col-sm-4">
                                    <label class="form-label" for="cantidad_litros">Litros</label>
                                    <input class="form-control" id="cantidad_litros" name="cantidad_litros" type="number" min="0.001" step="0.001" value="{{ old('cantidad_litros') }}" required>
                                </div>
                                <div class="col-sm-4">
                                    <label class="form-label" for="numero_factura">Número de factura</label>
                                    <input class="form-control" id="numero_factura" name="numero_factura" maxlength="50" value="{{ old('numero_factura') }}" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="justificacion">Justificación del registro excepcional</label>
                                    <textarea class="form-control" id="justificacion" name="justificacion" rows="3" maxlength="1000" required>{{ old('justificacion') }}</textarea>
                                </div>
                            </div>
                            <button class="btn btn-success" type="submit">Registrar carga pendiente</button>
                        </form>
                    </details>
                </div>
            </div>
        @endif
    @endcan
@endif

@can('vales-gams-operar')
    @if($valeCombustible->consumo_verificacion === 'VERIFICADO' && $valeCombustible->estado !== 'ANULADO')
        <p class="alert alert-info mt-3">Un consumo verificado requiere revisión excepcional para anular el vale.</p>
    @elseif($valeCombustible->admiteAnulacionOrdinariaGams() && (int) $valeCombustible->anio === (int) now()->year)
        <details class="card shadow-sm p-3 mt-3" @if($errors->hasAny(['motivo_anulacion', 'confirmar_sin_carga'])) open @endif>
            <summary class="text-danger fw-semibold">Anular vale</summary>
            <form class="mt-3" method="POST"
                  action="{{ route('vales-combustible.anular', ['valeCombustible' => $valeCombustible, 'origen' => 'cargas', ...$contexto]) }}"
                  onsubmit="return confirm('¿Confirma la anulación de este vale? El número no podrá reutilizarse.')">
                @csrf
                @if($valeCombustible->tieneReporteCarga())
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" id="confirmar_sin_carga" name="confirmar_sin_carga" value="1" required @checked(old('confirmar_sin_carga'))>
                        <label class="form-check-label" for="confirmar_sin_carga">Confirmo que el combustible no fue cargado realmente.</label>
                    </div>
                @endif
                <label class="form-label" for="motivo_anulacion">Motivo de anulación</label>
                <textarea class="form-control mb-3" id="motivo_anulacion" name="motivo_anulacion" rows="3" maxlength="1000" required>{{ old('motivo_anulacion') }}</textarea>
                <button class="btn btn-outline-danger" type="submit">Confirmar anulación</button>
            </form>
        </details>
    @endif
@endcan
@endsection

@push('scripts')
<script src="{{ asset('js/reporte-carga.js') }}" defer></script>
@endpush
