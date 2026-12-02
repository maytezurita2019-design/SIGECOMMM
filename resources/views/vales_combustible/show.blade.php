@extends('layouts.app')

@section('title', 'Detalle del vale')

@section('content')

@php
    $numeroVale = $valeCombustible->numero_vale_visible;
@endphp
<div class="d-flex flex-column align-items-start gap-2 mb-4">
    @if($valeCombustible->entrega_policia_id)
        <x-navigation.back-link :href="route('entregas-policia.index')" label="Volver al listado de entregas" />
    @elseif($valeCombustible->esMunicipal())
        <x-navigation.back-link :href="$volverVale" label="Volver al listado" />
    @else
        <x-navigation.back-link :href="route('lotes-vales.index')" label="Volver a lotes y entregas" />
    @endif

    <div>
        <h2>
            Vale N.º {{ $numeroVale }}

            @if($valeCombustible->periodo_efectivo)
                · {{ $valeCombustible->periodo_efectivo->nombre }}
            @endif
        </h2>

        <p class="text-muted mb-0">
            {{ $valeCombustible->esMunicipal() ? 'Detalle del vale emitido' : 'Detalle del consumo de combustible' }}
        </p>
    </div>

</div>


<div class="card shadow-sm">

    {{-- =====================================================
         INFORMACIÓN POLICÍA
    ====================================================== --}}
    @if($valeCombustible->entrega_policia_id)

        <div class="alert alert-info m-3">

            Entrega a Policía · Estado:
            <strong>{{ $valeCombustible->estado }}</strong>.


            @if($valeCombustible->motivo_anulacion)

                <p class="mb-0 mt-2">
                    <strong>Motivo:</strong>
                    {{ $valeCombustible->motivo_anulacion }}
                </p>

            @endif

        </div>

    @endif


    <div class="card-body">

        {{-- =================================================
             ESTADO
        ================================================== --}}
        <div class="mb-3">

            <strong>Estado:</strong>

            @if($valeCombustible->estado === 'EMITIDO')

                <span class="badge bg-warning text-dark">
                    EMITIDO / PENDIENTE
                </span>

            @elseif($valeCombustible->estado === 'COMPLETADO')

                <span class="badge bg-success">
                    COMPLETADO
                </span>

            @elseif($valeCombustible->estado === 'ENTREGADO')

                <span class="badge bg-warning text-dark">
                    ENTREGADO
                </span>

            @elseif($valeCombustible->estado === 'UTILIZADO')

                <span class="badge bg-success">
                    UTILIZADO
                </span>

            @elseif($valeCombustible->estado === 'ANULADO')

                <span class="badge bg-danger">
                    ANULADO
                </span>

            @elseif($valeCombustible->estado === 'DEVUELTO')

                <span class="badge bg-secondary">
                    DEVUELTO
                </span>

            @else

                <span class="badge bg-secondary">
                    {{ $valeCombustible->estado }}
                </span>

            @endif

        </div>


        {{-- =================================================
             INFORMACIÓN DE ANULACIÓN
        ================================================== --}}
        @if($valeCombustible->estado === 'ANULADO')

            <div class="alert alert-danger">

                <strong>Motivo de anulación:</strong>

                {{ $valeCombustible->motivo_anulacion ?? 'Sin motivo registrado' }}

                @if($valeCombustible->fecha_anulacion)

                    <br>

                    <strong>Fecha:</strong>

                    {{ $valeCombustible->fecha_anulacion->format('d/m/Y H:i') }}

                @endif

            </div>

        @endif


        {{-- =================================================
             DATOS DEL VALE
        ================================================== --}}
        <div class="row">

            {{-- NÚMERO --}}
            <div class="col-md-6 mb-3">

                <strong>Número de vale</strong>

                <div>
                    {{ $numeroVale }}
                </div>

            </div>


            {{-- FECHA --}}
            <div class="col-md-6 mb-3">

                <strong>Fecha</strong>

                <div>
                    {{ $valeCombustible->fecha?->format('d/m/Y') ?? '-' }}
                </div>

            </div>


            {{-- LOTE SOLO POLICÍA --}}
            @if($valeCombustible->entrega_policia_id)

                <div class="col-md-6 mb-3">

                    <strong>Lote</strong>

                    <div>

                        @if($valeCombustible->lote_efectivo)

                            {{ $valeCombustible->lote_efectivo->numero_inicial_formateado }}

                            -

                            {{ $valeCombustible->lote_efectivo->numero_final_formateado }}

                        @else

                            -

                        @endif

                    </div>

                </div>

            @endif


            {{-- PERÍODO --}}
            @if($valeCombustible->periodo_efectivo)

                <div class="col-md-6 mb-3">

                    <strong>Período</strong>

                    <div>
                        {{ $valeCombustible->periodo_efectivo->nombre }}
                    </div>

                </div>

            @endif


            {{-- VEHÍCULO --}}
            <div class="col-md-6 mb-3">

                <strong>Vehículo</strong>

                <div>

                    @if($valeCombustible->vehiculo)

                        {{ $valeCombustible->vehiculo->codigo }}

                        @if($valeCombustible->vehiculo->placa)
                            -
                            {{ $valeCombustible->vehiculo->placa }}
                        @endif

                    @else

                        -

                    @endif

                </div>

            </div>


            @if($valeCombustible->esMunicipal())
                <div class="col-md-6 mb-3">
                    <strong>Conductor</strong>
                    <div>{{ $valeCombustible->conductor_nombre ?: '—' }}</div>
                    @if($valeCombustible->conductor_ci)<div>CI {{ $valeCombustible->conductor_ci }}</div>@endif
                </div>
                <div class="col-md-6 mb-3">
                    <strong>Unidad institucional del vehículo</strong>
                    <div>{{ $valeCombustible->vehiculo?->unidad?->nombre ?? 'Sin unidad registrada' }}</div>
                </div>
            @endif

            {{-- APERTURA PROGRAMÁTICA --}}
            <div class="col-md-6 mb-3">

                <strong>Apertura programática</strong>

                <div>
                    {{ $valeCombustible->aperturaProgramatica?->codigo ?? '-' }}
                </div>

            </div>


            {{-- COMBUSTIBLE Y ESTACIÓN --}}
            <div class="col-md-6 mb-3">

                <strong>Combustible</strong>

                <div>

                    {{ $valeCombustible->tipoCombustible?->nombre ?? 'Pendiente' }}

                </div>

            </div>

            @php
                $esDieselVale = str_contains(mb_strtoupper((string) ($valeCombustible->tipoCombustible?->nombre ?? ''), 'UTF-8'), 'DIESEL')
                    || str_contains(mb_strtoupper((string) ($valeCombustible->tipoCombustible?->nombre ?? ''), 'UTF-8'), 'DIÉSEL');
            @endphp

            @if($esDieselVale)
                <div class="col-md-6 mb-3">
                    <strong>Estación de servicio</strong>
                    <div>{{ $valeCombustible->estacionServicio?->nombre ?? '—' }}</div>
                </div>
                <div class="col-md-6 mb-3">
                    <strong>Lugar de entrega</strong>
                    <div>{{ $valeCombustible->lugar_entrega ?? '—' }}</div>
                </div>
            @else
                <div class="col-md-6 mb-3">
                    <strong>Estación de servicio</strong>
                    <div>{{ $valeCombustible->estacionServicio?->nombre ?? 'Pendiente' }}</div>
                </div>
            @endif


            @unless($valeCombustible->esMunicipal())
            {{-- CANTIDAD DE LITROS --}}
            <div class="col-md-6 mb-3">

                <strong>Cantidad de litros</strong>

                <div>

                    {{ \App\Support\FormatoCombustible::litros($valeCombustible->cantidad_litros, 'Pendiente') }}

                </div>

            </div>


            {{-- FACTURA --}}
            <div class="col-md-6 mb-3">

                <strong>Factura</strong>

                <div>
                    {{ $valeCombustible->numero_factura ?? 'Sin factura' }}
                </div>

            </div>


            {{-- PRECIO UNITARIO --}}
            <div class="col-md-3 mb-3">

                <strong>Precio unitario</strong>

                <div>

                 {{ \App\Support\FormatoCombustible::precio($valeCombustible->precio_unitario, 'Pendiente') }}
                </div>

            </div>


            {{-- TOTAL --}}
            <div class="col-md-3 mb-3">

                <strong>Total</strong>

                <div class="fs-5">

                    <strong>

                        {{ \App\Support\FormatoCombustible::importe($valeCombustible->total, 'Pendiente') }}

                    </strong>

                </div>

            </div>


            @endunless

            {{-- KILOMETRAJE --}}
            <div class="col-md-6 mb-3">

                <strong>Kilometraje / Horómetro</strong>

                <div>
                    {{ $valeCombustible->kilometraje ?? '-' }}
                </div>

            </div>

{{-- RESPONSABLE DEL REGISTRO DE USO --}}
<div class="col-md-6 mb-3">

    <strong>
        {{ $valeCombustible->entrega_policia_id
            ? 'Uso registrado por'
            : 'Emitido por' }}
    </strong>

    <div>
        @if($valeCombustible->entrega_policia_id)

            {{ $valeCombustible->usuarioRegistroUso?->nombre ?? 'Pendiente' }}
            {{ $valeCombustible->usuarioRegistroUso?->apellido ?? '' }}

        @else

            {{ $valeCombustible->usuario?->nombre ?? '-' }}
            {{ $valeCombustible->usuario?->apellido ?? '' }}
            <div class="text-muted small mt-1">
                Emitido el: {{ $valeCombustible->created_at?->format('d/m/Y H:i') ?? '—' }}
            </div>

        @endif
    </div>

</div>


            {{-- OBSERVACIÓN --}}
            <div class="col-12 mb-3">

                <strong>Observación</strong>

                <div>
                    {{ $valeCombustible->observacion ?: 'Sin observación' }}
                </div>

            </div>

        </div>


        <hr>


        @if($valeCombustible->esMunicipal())
            @php
                $puedeAnular = auth()->user()->can('vales-gams-operar') && $valeCombustible->estado === 'EMITIDO'
                    && (int) $valeCombustible->anio === (int) now()->year
                    && !$valeCombustible->tieneReporteCarga() && !$valeCombustible->uso_registrado_en;
            @endphp
            <div class="d-flex gap-2 flex-wrap">
                @if(in_array($valeCombustible->estado, ['EMITIDO', 'COMPLETADO'], true))
                    <a class="btn btn-outline-success" href="{{ route('vales-combustible.imprimir', $valeCombustible) }}" target="_blank" rel="noopener">
                        <i class="bi bi-printer" aria-hidden="true"></i> Imprimir vale
                    </a>
                @endif
                @if($puedeAnular)
                    <a href="#anular-vale" class="btn btn-outline-danger">Anular vale</a>
                @endif
            </div>

            @if($puedeAnular)
                <form id="anular-vale" method="POST" class="border rounded p-3 mt-4"
                      action="{{ route('vales-combustible.anular', $parametrosAnulacion) }}"
                      onsubmit="return confirm('¿Confirma la anulación de este vale? El número no podrá reutilizarse.')">
                    @csrf
                    <label for="motivo_anulacion" class="form-label">Motivo de anulación</label>
                    <textarea id="motivo_anulacion" name="motivo_anulacion" class="form-control mb-3" rows="3" maxlength="1000" required>{{ old('motivo_anulacion') }}</textarea>
                    @error('motivo_anulacion')<p class="text-danger">{{ $message }}</p>@enderror
                    <button type="submit" class="btn btn-danger">Confirmar anulación</button>
                </form>
            @endif
        @else
            <div class="d-flex gap-2 flex-wrap">
                <a href="{{ route('entregas-policia.index') }}" class="btn btn-outline-success">Entrega a Policía</a>
                <a target="_blank" rel="noopener" href="{{ route('vales-combustible.imprimir', $valeCombustible) }}" class="btn btn-outline-primary">Imprimir</a>
            </div>
        @endif

    </div>

</div>

@endsection
