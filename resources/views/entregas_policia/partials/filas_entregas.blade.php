@forelse($entregas as $e)
    <tr>
        <td data-label="Fecha de entrega" class="text-nowrap fw-semibold">{{ $e->fecha_entrega->format('d/m/Y') }}</td>
        <td data-label="Contrato">{{ $e->contrato }}</td>
        <td data-label="Rango" class="ep-range">
            @if($e->loteVale)
                {{ $e->loteVale->numero_inicial_formateado }} – {{ $e->loteVale->numero_final_formateado }}
            @else
                —
            @endif
        </td>
        <td data-label="Cantidad" class="text-end" data-cantidad-entrega="{{ $e->id }}">{{ $e->cantidad ?? 'Sin registrar' }}</td>
        <td data-label="Acciones" class="text-end">
            <div class="d-inline-flex align-items-center gap-2">
                <a class="btn btn-primary ep-accion-icono" title="Ver" aria-label="Ver" href="{{ route('entregas-policia.show', ['entregaPolicia' => $e, ...$filtros, ...request()->only('page')]) }}">
                    <i class="bi bi-eye" aria-hidden="true"></i>
                </a>
                @if($e->vales_exists)
                    <a class="btn btn-success ep-accion-icono" title="Imprimir" aria-label="Imprimir" href="{{ route('entregas-policia.imprimir', $e) }}" target="_blank" rel="noopener">
                        <i class="bi bi-printer" aria-hidden="true"></i>
                    </a>
                @endif
            </div>
        </td>
    </tr>
@empty
    <tr><td colspan="5" class="text-center text-muted py-5">No se encontraron registros</td></tr>
@endforelse
