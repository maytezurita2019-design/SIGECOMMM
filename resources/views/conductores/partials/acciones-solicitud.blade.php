
<div class="d-flex gap-2 flex-wrap align-items-center">
@if($s->estado==='ATENDIDA' && $s->vale)

    <!-- IMPRIMIR: VERDE -->
    <a class="btn btn-sm"
       style="background-color:#198754 !important; border-color:#198754 !important; color:#ffffff !important;"
       href="{{ route('vales-combustible.imprimir',$s->vale) }}"
       target="_blank" rel="noopener"
       title="Imprimir vale" aria-label="Imprimir vale">
        <i class="bi bi-printer" style="color:#ffffff !important;" aria-hidden="true"></i>
    </a>

@else



    @can('vales-gams-operar')
    @if($s->estado==='PENDIENTE')

        <form method="post" action="{{ route('solicitudes-vales.revisar',$s) }}" class="m-0">
            @csrf
            @method('PATCH')
            <button class="btn btn-sm btn-success" name="decision" value="APROBADA">Aprobar</button>
        </form>

        <button type="button" class="btn btn-sm btn-outline-danger"
                onclick="document.getElementById('rechazar-{{ $s->id }}').showModal()">
            Rechazar
        </button>

        <dialog id="rechazar-{{ $s->id }}" class="solicitud-rechazo" aria-labelledby="rechazar-titulo-{{ $s->id }}">
            <h2 id="rechazar-titulo-{{ $s->id }}" class="h5">Rechazar solicitud</h2>
            <form method="post" action="{{ route('solicitudes-vales.revisar',$s) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="decision" value="RECHAZADA">
                <label for="rechazar-motivo-{{ $s->id }}">Motivo del rechazo</label>
                <textarea class="form-control my-3" id="rechazar-motivo-{{ $s->id }}" name="motivo" required maxlength="1000">{{ old('motivo') }}</textarea>
                <button class="btn btn-danger" type="submit">Rechazar</button>
                <button class="btn btn-outline-secondary" type="button" onclick="this.closest('dialog').close()">Cancelar</button>
            </form>
        </dialog>

    @elseif($s->impedimentoEmision() === null)

        <a class="btn btn-sm btn-success"
           href="{{ route('vales-combustible.create',['solicitud_id'=>$s->id]) }}">
            <i class="bi bi-ticket-perforated" aria-hidden="true"></i> Emitir vale
        </a>

    @endif
    @endcan
@endif
</div>

