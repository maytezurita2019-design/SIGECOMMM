@extends('layouts.app')

@section('title', 'Detalle de la entrega a Policía')

@section('content')
<div class="ep-screen">
    @include('entregas_policia.partials.estilo')
    @php($lote = $entregaPolicia->loteVale)

    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div>
            <x-navigation.back-link :href="$volver" label="Volver al listado de entregas" />
            <h1 class="mb-0 mt-2">Detalle de la entrega a Policía</h1>
        </div>
        @if($resumen['TOTAL'] > 0)
            <a class="btn ep-primary" href="{{ route('entregas-policia.imprimir', $entregaPolicia) }}" target="_blank" rel="noopener">
                <i class="bi bi-printer me-1" aria-hidden="true"></i> Imprimir
            </a>
        @endif
    </div>

    <div class="card">
        <div class="card-body">
            <dl class="ep-info mb-0">
                <div><dt>Fecha de entrega</dt><dd>{{ $entregaPolicia->fecha_entrega->format('d/m/Y') }}</dd></div>
                <div><dt>Contrato</dt><dd class="text-break">{{ $entregaPolicia->contrato }}</dd></div>
                <div><dt>Gestión</dt><dd>{{ $lote?->periodo?->anio ?? 'Sin registrar' }}</dd></div>
                <div>
                    <dt>Rango de vales</dt>
                    <dd>
                        @if($lote)
                            {{ $lote->numero_inicial_formateado }} – {{ $lote->numero_final_formateado }}
                        @else
                            Sin registrar
                        @endif
                    </dd>
                </div>
                <div><dt>Cantidad</dt><dd>{{ $entregaPolicia->cantidad ?? 'Sin registrar' }}</dd></div>
                <div><dt>Recibió</dt><dd class="text-break">{{ $entregaPolicia->recibido_por }}</dd></div>
                <div><dt>Dependencia</dt><dd>{{ $entregaPolicia->dependencia === 'POLICIA' ? 'Policía' : $entregaPolicia->dependencia }}</dd></div>
                <div><dt>Registrado por</dt><dd>{{ $entregaPolicia->usuario?->name ?? 'Sin registrar' }}</dd></div>
                @if($entregaPolicia->created_at)
                    <div><dt>Fecha de registro</dt><dd>{{ $entregaPolicia->created_at->format('d/m/Y H:i') }}</dd></div>
                @endif
            </dl>

            @if(filled($entregaPolicia->observaciones))
                <h2 class="h6 mt-3">Observaciones</h2>
                <p class="text-break mb-0">{{ $entregaPolicia->observaciones }}</p>
            @endif
            @if($resumen['TOTAL'] !== (int) $entregaPolicia->cantidad)
                <p class="alert alert-warning mt-3 mb-0">Los vales asociados no coinciden con el rango del lote.</p>
            @endif
        </div>
    </div>
</div>
@endsection
