@extends('layouts.app')

@use('App\Support\EtiquetasAuditoria')

@section('title', $general ? 'Auditoría · SIGECOM' : 'Auditoría operativa · SIGECOM')
@section('plugins.Flatpickr', true)

@section('content')

{{-- =========================================================
     ENCABEZADO
========================================================= --}}

<div class="audit-header mb-4">

    <div>

        <div class="audit-section">
            <i class="bi bi-shield-lock-fill me-1"></i>
            {{ $general ? 'SEGURIDAD' : 'GESTIÓN DE COMBUSTIBLE' }}
        </div>

        <h1 class="audit-title">
            {{ $general ? 'Auditoría del sistema' : 'Auditoría operativa' }}
        </h1>

        <p class="audit-subtitle">
            Consulte quién realizó cada operación, qué registro fue afectado
            y los cambios realizados en SIGECOM.
        </p>

    </div>

    <div class="audit-header-icon">
        <i class="bi bi-clock-history"></i>
    </div>

</div>


{{-- =========================================================
     FILTROS
========================================================= --}}

@include('auditoria.partials.filtros')

{{-- =========================================================
     TABLA
========================================================= --}}

<div class="card audit-card">

    <div class="card-header audit-card-header">

        <div>

            <h2>
                <i class="bi bi-list-check me-2"></i>
                Historial de operaciones
            </h2>

            @unless($general)
                <p>
                    {{ $auditorias->total() }}
                    movimiento(s) encontrado(s)
                </p>
            @endunless

        </div>

    </div>


    <div class="table-responsive">

        <table class="table audit-table align-middle mb-0">

            <thead>

                <tr>

                    <th scope="col" class="numero-fila">N.º</th>

                    <th scope="col" class="audit-col-fecha">Fecha / hora</th>

                    <th scope="col" class="audit-col-usuario">Usuario</th>

                    <th scope="col" class="audit-col-accion">Acción</th>

                    <th scope="col">Módulo</th>

                    <th scope="col" class="text-center audit-col-detalle">
                        Detalle
                    </th>

                </tr>

            </thead>


            <tbody>

                @forelse($auditorias as $a)

                    @php

                        $accion =
                            strtoupper($a->accion ?? '');
                            $etiquetasCampos = [
    'periodo_id' => 'Período',
    'serie_vale_id' => 'Serie',
    'lote_vale_id' => 'Lote de vales',
    'unidad_id' => 'Unidad',
    'tipo_combustible_id' => 'Tipo de combustible',
    'fuente_financiamiento_id' => 'Fuente de financiamiento',
    'organismo_financiador_id' => 'Organismo financiador',
    'apertura_programatica_id' => 'Apertura programática',
    'vehiculo_id' => 'Vehículo',
    'usuario_id' => 'Usuario',
    'rol_id' => 'Rol',
    'numero_inicial' => 'Número inicial',
    'numero_final' => 'Número final',
    'numero_vale' => 'Número de vale',
    'fecha_recepcion' => 'Fecha de recepción',
    'fecha_entrega' => 'Fecha de entrega',
    'created_at' => 'Fecha de creación',
];

                        $badgeClass =
                            match (true) {

                                str_contains($accion, 'CREA'),
                                str_contains($accion, 'REGISTR')
                                    => 'audit-action-create',

                                str_contains($accion, 'MODIF'),
                                str_contains($accion, 'ACTUAL')
                                    => 'audit-action-update',

                                str_contains($accion, 'ANUL')
                                    => 'audit-action-cancel',

                                str_contains($accion, 'ELIM')
                                    => 'audit-action-delete',

                                default
                                    => 'audit-action-other',
                            };


                        $icono =
                            match (true) {

                                str_contains($accion, 'CREA'),
                                str_contains($accion, 'REGISTR')
                                    => 'bi-plus-circle-fill',

                                str_contains($accion, 'MODIF'),
                                str_contains($accion, 'ACTUAL')
                                    => 'bi-pencil-square',

                                str_contains($accion, 'ANUL')
                                    => 'bi-exclamation-circle-fill',

                                str_contains($accion, 'ELIM')
                                    => 'bi-trash-fill',

                                default
                                    => 'bi-activity',
                            };


                        $nombreUsuario =
                            $a->usuario
                                ? trim(
                                    $a->usuario->nombre . ' ' .
                                    $a->usuario->apellido
                                )
                                : 'Sistema';


                        $rolUsuario = $general ? ($a->usuario?->rol?->nombre_visible ?? 'Sistema') : null;


                        $modulo =
                            ucfirst(
                                str_replace(
                                    '_',
                                    ' ',
                                    $a->tabla ?? '—'
                                )
                            );


                        $modalId =
                            'auditoriaDetalle' . $a->id;

                    @endphp


                    <tr>
                        <td class="numero-fila">{{ $auditorias->firstItem() + $loop->index }}</td>

                        {{-- FECHA --}}

                        <td class="text-nowrap">

                            <div class="audit-date">
                                {{ $a->created_at?->format('d/m/Y') }}
                            </div>

                            <small>
                                {{ $a->created_at?->format('H:i:s') }}
                            </small>

                        </td>


                        {{-- USUARIO --}}

                        <td>

                            <div class="audit-user">

                                <div class="audit-avatar">

                                    {{ strtoupper(
                                        mb_substr(
                                            $a->usuario?->nombre
                                                ?? 'S',
                                            0,
                                            1
                                        )
                                    ) }}

                                </div>

                                <div>

                                    <strong>
                                        {{ $nombreUsuario }}
                                    </strong>

                                    @if($general)
                                        <small>{{ $rolUsuario }}</small>
                                    @endif

                                </div>

                            </div>

                        </td>


                        {{-- ACCIÓN --}}

                        <td>

                            <span class="audit-action {{ $badgeClass }}">

                                <i class="bi {{ $icono }}"></i>

                                {{ EtiquetasAuditoria::accion((string) $a->accion, $a) ?: '—' }}

                            </span>

                        </td>


                        {{-- MÓDULO --}}

                        <td>

                            <span class="audit-module">

                                <i class="bi bi-grid me-1"></i>

                                {{ $modulo }}

                            </span>

                        </td>


                        {{-- DETALLE --}}

                        <td class="text-center">

                            <button
                                type="button"
                                class="btn audit-detail-btn"
                                data-bs-toggle="modal"
                                data-bs-target="#{{ $modalId }}"
                                title="Ver detalle"
                                aria-label="Ver detalle de auditoría"
                            >
                                <i class="bi bi-eye" aria-hidden="true"></i>
                            </button>

                        </td>

                    </tr>


                   
                @empty

                    <tr>

                        <td
                            colspan="6"
                            class="text-center py-5"
                        >

                            <div class="audit-empty">

                                <i class="bi bi-shield-check"></i>

                                <strong>
                                    Aún no existen movimientos auditados
                                </strong>

                                <span>
                                    Las operaciones registradas aparecerán aquí.
                                </span>

                            </div>

                        </td>

                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

</div>


        </table>

    </div>

</div>


{{-- =========================================================
     MODALES DE AUDITORÍA
========================================================= --}}

@foreach($auditorias as $a)

@php
    $accionModal = EtiquetasAuditoria::accion((string) $a->accion, $a);

    $nombreUsuarioModal = $a->usuario
        ? trim($a->usuario->nombre . ' ' . $a->usuario->apellido)
        : 'Sistema';

    $rolUsuarioModal = $general ? ($a->usuario?->rol?->nombre_visible ?? 'Sistema') : null;

    $moduloModal = ucfirst(
        str_replace('_', ' ', $a->tabla ?? '—')
    );

    $modalId = 'auditoriaDetalle' . $a->id;

    $etiquetasCampos = [
        'periodo_id' => 'Período',
        'serie_vale_id' => 'Serie',
        'lote_vale_id' => 'Lote de vales',
        'unidad_id' => 'Unidad',
        'tipo_combustible_id' => 'Tipo de combustible',
        'fuente_financiamiento_id' => 'Fuente de financiamiento',
        'organismo_financiador_id' => 'Organismo financiador',
        'apertura_programatica_id' => 'Apertura programática',
        'vehiculo_id' => 'Vehículo',
        'usuario_id' => 'Usuario',
        'rol_id' => 'Rol',
        'numero_inicial' => 'Número inicial',
        'numero_final' => 'Número final',
        'numero_vale' => 'Número de vale',
        'fecha_recepcion' => 'Fecha de recepción',
        'fecha_entrega' => 'Fecha de entrega',
        'created_at' => 'Fecha de creación',
        'updated_at' => 'Fecha de actualización',
        'estado' => 'Estado',
    ];
@endphp

<div
    class="modal fade"
    id="{{ $modalId }}"
    tabindex="-1"
    aria-labelledby="{{ $modalId }}Label"
    aria-hidden="true"
>
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">

        <div class="modal-content audit-modal">

            {{-- ENCABEZADO --}}
            <div class="modal-header">

                <div>
                    <div class="audit-modal-small">
                        DETALLE DE AUDITORÍA
                    </div>

                    <h5
                        class="modal-title"
                        id="{{ $modalId }}Label"
                    >
                        Detalle del movimiento
                    </h5>
                </div>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal"
                    aria-label="Cerrar"
                ></button>

            </div>

            <div class="modal-body">

                {{-- RESUMEN --}}
                <div class="row g-3 mb-4">

                    <div class="col-md-6">
                        <div class="audit-info-box">

                            <span>Usuario</span>

                            <strong>
                                {{ $nombreUsuarioModal }}
                            </strong>

                            @if($general)
                                <small>{{ $rolUsuarioModal }}</small>
                            @endif

                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="audit-info-box">

                            <span>Fecha y hora</span>

                            <strong>
                                {{ $a->created_at?->format('d/m/Y H:i:s') }}
                            </strong>

                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="audit-info-box">

                            <span>Acción</span>

                            <strong>
                                {{ $accionModal ?: '—' }}
                            </strong>

                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="audit-info-box">

                            <span>Módulo</span>

                            <strong>
                                {{ $moduloModal }}
                            </strong>

                        </div>
                    </div>

                    <div class="col-md-4">
                        <div class="audit-info-box">
                            <span>Registro afectado</span>
                            <strong>{{ $a->registro_id ? '#'.$a->registro_id : '—' }}</strong>
                        </div>
                    </div>

                </div>

                {{-- DESCRIPCIÓN --}}
                @if($general)
                <div class="audit-modal-section">

                    <h6>
                        <i class="bi bi-card-text me-2"></i>
                        Descripción
                    </h6>

                    <div class="audit-description-box">
                        {{ EtiquetasAuditoria::descripcion($a) ?? 'No se registró una descripción adicional.' }}
                    </div>

                </div>
                @endif

                {{-- CAMBIOS --}}
                @if(!empty($a->datos_anteriores) || !empty($a->datos_nuevos))

                    <div class="audit-modal-section">

                        <h6>
                            <i class="bi bi-arrow-left-right me-2"></i>
                            Cambios registrados
                        </h6>

                        <div class="row g-3">

                            {{-- ANTES --}}
                            <div class="col-md-6">

                                <div class="audit-change audit-before">

                                    <div class="audit-change-title">
                                        <i class="bi bi-clock-history me-1"></i>
                                        Antes
                                    </div>

                                    @if(!empty($a->datos_anteriores))

                                        <div class="table-responsive">

                                            <table class="table table-sm mb-0">
                                                <tbody>

                                                @foreach($a->datos_anteriores as $campo => $valor)

                                                    <tr>

                                                        <td class="audit-field">
                                                            {{ $etiquetasCampos[$campo]
                                                                ?? ucfirst(str_replace('_', ' ', $campo)) }}
                                                        </td>

                                                        <td>
                                                            @if(is_array($valor))

                                                                {{ json_encode(
                                                                    $valor,
                                                                    JSON_UNESCAPED_UNICODE
                                                                ) }}

                                                            @elseif(is_bool($valor))

                                                                {{ $valor ? 'Sí' : 'No' }}

                                                            @else

                                                                {{ $valor === null || $valor === ''
                                                                    ? '—'
                                                                    : $valor }}

                                                            @endif
                                                        </td>

                                                    </tr>

                                                @endforeach

                                                </tbody>
                                            </table>

                                        </div>

                                    @else

                                        <div class="audit-no-data">
                                            Sin datos anteriores.
                                        </div>

                                    @endif

                                </div>

                            </div>

                            {{-- DESPUÉS --}}
                            <div class="col-md-6">

                                <div class="audit-change audit-after">

                                    <div class="audit-change-title">
                                        <i class="bi bi-check-circle me-1"></i>
                                        Después
                                    </div>

                                    @if(!empty($a->datos_nuevos))

                                        <div class="table-responsive">

                                            <table class="table table-sm mb-0">
                                                <tbody>

                                                @foreach($a->datos_nuevos as $campo => $valor)

                                                    <tr>

                                                        <td class="audit-field">
                                                            {{ $etiquetasCampos[$campo]
                                                                ?? ucfirst(str_replace('_', ' ', $campo)) }}
                                                        </td>

                                                        <td>
                                                            @if(is_array($valor))

                                                                {{ json_encode(
                                                                    $valor,
                                                                    JSON_UNESCAPED_UNICODE
                                                                ) }}

                                                            @elseif(is_bool($valor))

                                                                {{ $valor ? 'Sí' : 'No' }}

                                                            @else

                                                                {{ $valor === null || $valor === ''
                                                                    ? '—'
                                                                    : $valor }}

                                                            @endif
                                                        </td>

                                                    </tr>

                                                @endforeach

                                                </tbody>
                                            </table>

                                        </div>

                                    @else

                                        <div class="audit-no-data">
                                            Sin datos nuevos.
                                        </div>

                                    @endif

                                </div>

                            </div>

                        </div>

                    </div>

                @endif

                {{-- INFORMACIÓN TÉCNICA --}}
                @if($general)
                <div class="audit-modal-section mb-0">

                    <h6>
                        <i class="bi bi-pc-display me-2"></i>
                        Información técnica
                    </h6>

                    <div class="audit-technical">

                        <div>
                            <span>Dirección IP</span>

                            <strong>
                                {{ $a->ip ?: 'No registrada' }}
                            </strong>
                        </div>

                    </div>

                </div>
                @endif

            </div>

            <div class="modal-footer">

                <button
                    type="button"
                    class="btn btn-secondary"
                    data-bs-dismiss="modal"
                >
                    <i class="bi bi-x-lg me-1"></i>
                    Cerrar
                </button>

            </div>

        </div>

    </div>
</div>

@endforeach


{{-- PAGINACIÓN --}}

@if($auditorias->hasPages())

    <div class="mt-3">
        {{ $auditorias->links($general ? 'auditoria.partials.paginacion' : null) }}
    </div>

@endif

@endsection


@push('styles')

<style>

    .audit-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
    }

    .audit-section {
        color: #08712f;
        font-size: 11px;
        font-weight: 800;
        letter-spacing: .7px;
    }

    .audit-title {
        margin: 3px 0;
        color: #1f3c2b;
        font-size: 28px;
        font-weight: 800;
    }

    .audit-subtitle {
        margin: 0;
        color: #748078;
        font-size: 13px;
    }

    .audit-header-icon {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 48px;
        height: 48px;
        color: #08712f;
        background: #eaf7ef;
        border-radius: 12px;
        font-size: 22px;
    }

    .audit-card {
        border: 1px solid #e4eae6 !important;
        border-radius: 12px !important;
        box-shadow: 0 2px 8px rgba(0,0,0,.04) !important;
        overflow: hidden;
    }

    .audit-card-header {
        padding: 14px 18px;
        background: #fff !important;
        border-bottom: 1px solid #edf0ee !important;
    }

    .audit-card-header h2 {
        margin: 0;
        color: #304238;
        font-size: 14px;
        font-weight: 800;
    }

    .audit-card-header p {
        margin: 3px 0 0;
        color: #909990;
        font-size: 10px;
    }

    .audit-filtros .audit-card-header { padding: .55rem .85rem; }
    .audit-filtros .card-body { padding: .65rem .85rem; }
    .audit-filtros { overflow: visible; }
    .audit-filtros .audit-card-header { border-radius: 12px 12px 0 0; }
    .audit-filtros .form-label { margin-bottom: .2rem; }
    .audit-selector-control { position: relative; }
    .audit-selector-control summary {
        cursor: pointer;
        list-style: none;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .audit-selector-control summary::-webkit-details-marker { display: none; }
    .audit-selector-panel {
        position: absolute;
        z-index: 5;
        inset-block-start: calc(100% + .25rem);
        inset-inline-start: 0;
        width: min(max(100%, 15rem), calc(100vw - 3rem));
        display: flex;
        flex-direction: column;
        max-height: 250px;
        padding: .45rem;
        border: 1px solid #dce9e0;
        border-radius: .6rem;
        background: #fff;
        box-shadow: 0 .25rem .85rem #173f3222;
    }
    .audit-selector-panel input { flex-shrink: 0; }
    .audit-selector-opciones { min-height: 0; overflow-y: auto; margin-top: .25rem; }
    .audit-selector-opciones button {
        display: block;
        width: 100%;
        padding: .35rem .5rem;
        border: 0;
        border-radius: .3rem;
        background: transparent;
        color: #243b2c;
        text-align: start;
        overflow-wrap: anywhere;
    }
    .audit-selector-opciones button[hidden] { display: none; }
    .audit-selector-opciones button:hover,
    .audit-selector-opciones button[aria-pressed="true"] { background: #e5f4e9; color: #075c36; }
    .audit-filtros-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: .5rem;
        align-items: end;
    }
    @media (min-width: 1200px) {
        .audit-filtros-grid { grid-template-columns: repeat(2, minmax(0, 1fr)) minmax(16rem, 1.5fr) auto; }
    }
    .audit-filtros :is(.form-control, .form-select, .btn) {
        min-height: 36px;
        padding-block: .3rem;
    }
    .audit-rango { grid-column: 1 / -1; min-width: 0; }
    @media (min-width: 768px) {
        .audit-rango { grid-column: auto; }
    }
    .audit-rango-respaldo:not([hidden]) { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
    .audit-rango .audit-rango-abrir { color: #08712f; background: #f8fbf9; }
    .audit-rango .audit-rango-abrir:hover { background: #e5f4e9; }
    .audit-rango input[readonly] { cursor: pointer; background: #fff; min-width: 0; }
    .audit-filtros-sistema .card-body { container-type: inline-size; }
    .audit-filtros-sistema .audit-filtros-grid { grid-template-columns: minmax(0, 1fr); }
    .audit-filtros-sistema .audit-filtros-grid > [data-audit-selector],
    .audit-filtros-sistema .audit-rango,
    .audit-filtros-sistema .audit-filtros-acciones { grid-column: 1 / -1; }
    .audit-cantidad-control { position: relative; width: 4.5rem; }
    .audit-cantidad-control .form-control {
        appearance: textfield;
        background: #fff;
        padding-inline: .65rem 1.65rem;
    }
    .audit-cantidad-control input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
    .audit-cantidad-flechas {
        display: grid;
        position: absolute;
        inset-block: 1px;
        inset-inline-end: 1px;
        width: 1.4rem;
    }
    .audit-cantidad-flechas button {
        border: 0;
        border-radius: .3rem;
        padding: 0;
        background: transparent;
        color: #08712f;
        font-size: .65rem;
        line-height: 1;
    }
    .audit-cantidad-flechas button:hover { background: #e5f4e9; }
    .audit-cantidad-flechas button:focus-visible { outline: 2px solid #08712f; outline-offset: -2px; }
    .audit-filtros-sistema .audit-rango input[readonly] { padding-inline: .55rem; }
    @container (min-width: 28rem) {
        .audit-filtros-sistema .audit-filtros-grid { grid-template-columns: repeat(2, minmax(0, 1fr)) 4.5rem; }
        .audit-filtros-sistema .audit-filtros-grid > [data-audit-selector] { grid-column: auto; }
        .audit-filtros-sistema .audit-filtros-grid > [data-audit-selector]:nth-child(2),
        .audit-filtros-sistema .audit-rango { grid-column: span 2; }
    }
    @container (min-width: 45rem) {
        .audit-filtros-sistema .audit-filtros-grid {
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) minmax(15rem, 1.4fr) 4.5rem auto;
        }
        .audit-filtros-sistema .audit-filtros-grid > [data-audit-selector]:nth-child(2),
        .audit-filtros-sistema .audit-rango,
        .audit-filtros-sistema .audit-filtros-acciones { grid-column: auto; }
        .audit-filtros-sistema .audit-filtros-acciones { flex-wrap: nowrap !important; }
    }
    .flatpickr-calendar.audit-calendario .flatpickr-current-month {
        display: flex;
        justify-content: center;
        align-items: baseline;
        gap: .35rem;
    }
    .flatpickr-calendar.audit-calendario .flatpickr-monthDropdown-months {
        -webkit-appearance: none;
        appearance: none;
        margin: 0;
        padding: 0;
    }
    .flatpickr-calendar.audit-calendario .flatpickr-monthDropdown-months:focus-visible {
        outline: 2px solid #08712f;
        outline-offset: 1px;
    }
    .flatpickr-calendar.audit-calendario .flatpickr-day {
        color: #243b2c;
        cursor: pointer;
    }
    .flatpickr-calendar.audit-calendario .flatpickr-day:is(.flatpickr-disabled, .notAllowed) {
        color: #6c757d;
        background: transparent;
        cursor: not-allowed;
    }
    .flatpickr-calendar.audit-calendario .flatpickr-day:is(.selected, .startRange, .endRange):not(.flatpickr-disabled, .notAllowed) {
        background: #08712f;
        border-color: #08712f;
        color: #fff;
    }
    .flatpickr-calendar.audit-calendario .flatpickr-day.inRange {
        background: #e5f4e9;
        border-color: #e5f4e9;
        box-shadow: -5px 0 0 #e5f4e9, 5px 0 0 #e5f4e9;
    }
    .audit-calendario-anual {
        display: block;
        width: calc(100% - 1rem);
        margin: .3rem .5rem .5rem;
        padding: .35rem;
        border: 1px solid #08712f;
        border-radius: .35rem;
        background: #08712f;
        color: #fff;
        font-weight: 600;
    }
    .audit-calendario-anual:hover { background: #065827; }
    .audit-calendario-anual:focus-visible { outline: 2px solid #08712f; outline-offset: 2px; }

    .audit-label {
        color: #667269;
        font-size: 10px;
        font-weight: 800;
        text-transform: uppercase;
    }

    .audit-table thead th {
        padding: .65rem .6rem;
        color: #526159;
        background: #eef7f1;
        border-bottom: 1px solid #dce9e0;
        font-size: 10px;
        font-weight: 800;
        text-transform: uppercase;
        overflow-wrap: anywhere;
    }

    .audit-table tbody td {
        padding: .65rem .6rem;
        color: #3d4941;
        border-bottom: 1px solid #eff2f0;
        font-size: 11px;
        vertical-align: middle;
        overflow-wrap: anywhere;
    }

    .audit-table .audit-col-fecha { width: 15%; }
    .audit-table .audit-col-usuario { width: 26%; }
    .audit-table .audit-col-accion { width: 30%; }
    .audit-table .audit-col-detalle { width: 1%; }

    .audit-date {
        font-weight: 700;
    }

    .audit-table td > small {
        color: #8b948d;
    }

    .audit-user {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .audit-avatar {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 31px;
        height: 31px;
        flex-shrink: 0;
        color: #08712f;
        background: #e9f7ee;
        border-radius: 50%;
        font-size: 11px;
        font-weight: 800;
    }

    .audit-user strong,
    .audit-user small {
        display: block;
    }

    .audit-user strong {
        font-size: 11px;
    }

    .audit-user small {
        color: #929a94;
        font-size: 9px;
    }

    .audit-action {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 5px 8px;
        border-radius: 20px;
        font-size: 9px;
        font-weight: 800;
    }

    .audit-action-create {
        color: #166534;
        background: #e9f7ee;
    }

    .audit-action-update {
        color: #1d4ed8;
        background: #eaf2ff;
    }

    .audit-action-cancel {
        color: #92400e;
        background: #fff4dd;
    }

    .audit-action-delete {
        color: #b42318;
        background: #feeceb;
    }

    .audit-action-other {
        color: #5b6470;
        background: #f0f2f4;
    }

    .audit-detail-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 31px;
        height: 31px;
        padding: 0;
        color: #08712f;
        background: #fff;
        border: 1px solid #cfe3d6;
        border-radius: 7px;
    }

    .audit-detail-btn:hover {
        color: #fff;
        background: #08712f;
        border-color: #08712f;
    }

    .audit-modal {
        border: 0;
        border-radius: 12px;
    }

    .audit-modal-small {
        color: #08712f;
        font-size: 9px;
        font-weight: 800;
        letter-spacing: .6px;
    }

    .audit-info-box {
        height: 100%;
        padding: 11px 13px;
        background: #f8faf9;
        border: 1px solid #e8ece9;
        border-radius: 8px;
    }

    .audit-info-box span,
    .audit-info-box small {
        display: block;
    }

    .audit-info-box span {
        margin-bottom: 3px;
        color: #89928b;
        font-size: 9px;
        font-weight: 800;
        text-transform: uppercase;
    }

    .audit-info-box strong {
        color: #34443a;
        font-size: 12px;
    }

    .audit-info-box small {
        margin-top: 2px;
        color: #8c958e;
        font-size: 9px;
    }

    .audit-modal-section {
        margin-bottom: 22px;
    }

    .audit-modal-section h6 {
        margin-bottom: 10px;
        color: #314339;
        font-size: 12px;
        font-weight: 800;
    }

    .audit-description-box {
        padding: 12px 14px;
        color: #58655c;
        background: #f8faf9;
        border-left: 3px solid #08712f;
        border-radius: 6px;
        font-size: 11px;
    }

    .audit-change {
        height: 100%;
        overflow: hidden;
        border: 1px solid #e4e8e5;
        border-radius: 8px;
    }

    .audit-change-title {
        padding: 9px 11px;
        font-size: 10px;
        font-weight: 800;
    }

    .audit-before .audit-change-title {
        color: #92400e;
        background: #fff7e7;
    }

    .audit-after .audit-change-title {
        color: #166534;
        background: #ecf8f0;
    }

    .audit-change td {
        padding: 7px 10px;
        font-size: 10px;
    }

    .audit-field {
        width: 42%;
        color: #78837b;
        font-weight: 700;
    }

    .audit-no-data {
        padding: 20px;
        color: #929a94;
        text-align: center;
        font-size: 10px;
    }

    .audit-technical {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
    }

    .audit-technical > div {
        min-width: 180px;
        padding: 9px 12px;
        background: #f8faf9;
        border-radius: 7px;
    }

    .audit-technical span,
    .audit-technical strong {
        display: block;
    }

    .audit-technical span {
        color: #8a938c;
        font-size: 9px;
    }

    .audit-technical strong {
        margin-top: 2px;
        color: #455249;
        font-size: 10px;
    }

    .audit-empty {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 5px;
        color: #8c958e;
    }

    .audit-empty i {
        margin-bottom: 4px;
        color: #8eb39a;
        font-size: 30px;
    }

    .audit-empty strong {
        color: #536058;
        font-size: 12px;
    }

    .audit-empty span {
        font-size: 10px;
    }

    @media (max-width: 767.98px) {
        .audit-table :is(th, td) { padding-inline: .35rem; }
        .audit-user { gap: .25rem; }
        .audit-user .audit-avatar { display: none; }

        .audit-header-icon {
            display: none;
        }

        .audit-title {
            font-size: 23px;
        }

        .audit-technical {
            display: block;
        }

        .audit-technical > div {
            margin-bottom: 7px;
        }
    }

</style>

@endpush
@push('scripts')
<script src="{{ asset('js/auditoria-rango.js') }}" defer></script>
<script src="{{ asset('js/auditoria-selectores.js') }}" defer></script>
@if($general)
    <script src="{{ asset('js/auditoria-cantidad.js') }}" defer></script>
@endif
@endpush
