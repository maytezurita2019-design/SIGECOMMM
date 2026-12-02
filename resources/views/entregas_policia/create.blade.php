@extends('layouts.app')
@section('title','Nueva entrega a Policía')
@section('content')
<div class="pol-ui">@include('entregas_policia.partials.estilo_formulario')<p class="text-muted">Entregas a Policía / Nueva entrega</p><div class="card"><div class="card-header">Registrar entrega de lote a Policía</div><div class="card-body">
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
<form method="post" action="{{ route('entregas-policia.store') }}">@csrf<input type="hidden" name="solicitud_token" value="{{ old('solicitud_token',$token) }}">
<div class="row g-3">
<p class="col-12 mb-0 text-muted">Técnico responsable: {{ auth()->user()->name }} · Fecha de entrega: {{ \Illuminate\Support\Carbon::parse($fechaEntrega)->format('d/m/Y') }}</p>
<div class="col-md-4"><label class="form-label" for="contrato">Contrato *</label><input class="form-control" id="contrato" name="contrato" list="contratos" maxlength="150" value="{{ old('contrato') }}" required><datalist id="contratos">@foreach(\App\Models\EntregaPolicia::select('contrato')->distinct()->pluck('contrato') as $contrato)<option value="{{ $contrato }}">@endforeach</datalist></div>
<div class="col-md-4"><label class="form-label" for="recibido_por">Responsable policial que recibe *</label><input class="form-control" name="recibido_por" id="recibido_por" maxlength="150" value="{{ old('recibido_por') }}" required><small>Responsable externo. Firma físicamente al recibir.</small></div>
<div class="col-md-4"><label class="form-label" for="lote">Lote municipal existente *</label><select class="form-select" id="lote" name="lote_vale_id" required><option value="">Seleccione lote</option>@foreach($lotes as $lote)<option value="{{ $lote->id }}" data-inicial="{{ $lote->numero_inicial }}" data-final="{{ $lote->numero_final }}" data-relleno="{{ $lote->relleno??6 }}" @selected(old('lote_vale_id',request('lote_vale_id'))==$lote->id)>{{ $lote->numero_inicial_formateado }} – {{ $lote->numero_final_formateado }}</option>@endforeach</select></div>
<p class="col-12 mb-0 text-muted">Serie POL-GAS<span id="resumen-lote" aria-live="polite"></span></p>
</div><div class="d-flex justify-content-end gap-2 mt-4"><a class="btn btn-secondary" href="{{ route('entregas-policia.index') }}">Cancelar</a><button class="btn btn-success" onclick="return confirm('¿Registrar esta entrega física de vales a Policía?')"><i class="bi bi-save"></i> Registrar entrega</button></div></form></div></div></div>
@endsection
@push('scripts')<script>
(() => {
    const lote = document.getElementById('lote');
    const resumen = document.getElementById('resumen-lote');
    function actualizarResumen() {
        const opcion = lote.selectedOptions[0];
        resumen.textContent = opcion?.dataset.inicial
            ? ` · ${Number(opcion.dataset.final) - Number(opcion.dataset.inicial) + 1} vales · ${opcion.textContent.trim()}`
            : '';
    }
    lote.addEventListener('change', actualizarResumen);
    actualizarResumen();
})();
</script>@endpush
