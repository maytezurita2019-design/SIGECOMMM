@extends('layouts.app')
@section('title','Mis notificaciones')
@section('content')
<h1 class="h3 text-success">Historial de notificaciones <span class="badge bg-success">{{ $noLeidas }} avisos vigentes sin leer</span></h1>
<div class="card shadow-sm"><div class="card-body">
@forelse($notificaciones as $n)
<article class="border rounded p-3 mb-3"><div class="d-flex justify-content-between flex-wrap gap-2">
<h2 @class(['h6', 'text-warning-emphasis' => ($n['categoria'] ?? null) === 'kilometraje', 'text-success' => ($n['categoria'] ?? null) === 'pendiente'])>{{ $n['titulo'] }}</h2><span class="text-muted small">{{ $n['fecha'] }} · {{ $n['leida']?'Leída':'Sin leer' }}{{ $n['vigente']?'':' · Aviso histórico' }}</span>
</div>
@if($n['mensaje'])<p class="small mb-2">{{ $n['mensaje'] }}</p>@endif
<div class="d-flex gap-2 flex-wrap"><form method="post" action="{{ $n['abrir'] }}">@csrf<button class="btn btn-success btn-sm">Ver registro</button></form>
@if(!$n['leida'])<form method="post" action="{{ route('notificaciones.leer',$n['id']) }}">@csrf<button class="btn btn-outline-secondary btn-sm">Marcar como leída</button></form>@endif
</div></article>
@empty<p>Sin notificaciones.</p>@endforelse{{ $notificaciones->links() }}
</div></div>
@endsection
