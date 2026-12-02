<div data-audit-selector>
    <label id="{{ $id }}-etiqueta" for="{{ $id }}" class="form-label audit-label">{{ $etiqueta }}</label>
    <select id="{{ $id }}" name="{{ $parametro }}" class="form-select">
        <option value="">{{ $todos }}</option>
        @foreach($opciones as $valor => $texto)
            <option value="{{ $valor }}" @selected((string) request($parametro) === (string) $valor)
                @if(($marcarInactivos ?? false) && str_ends_with($texto, ' · Inactivo')) data-inactivo @endif>{{ $texto }}</option>
        @endforeach
    </select>
    <details class="audit-selector-control" hidden>
        <summary id="{{ $id }}-resumen" class="form-select" aria-labelledby="{{ $id }}-etiqueta {{ $id }}-resumen"></summary>
        <div class="audit-selector-panel">
            <input type="search" class="form-control" placeholder="{{ $placeholder }}"
                   aria-label="{{ $etiquetaBusqueda }}" autocomplete="off">
            <div class="audit-selector-opciones" role="group" aria-label="{{ $etiqueta }}"></div>
            <p class="small text-muted mb-0" role="status" hidden>{{ $sinResultados }}</p>
        </div>
    </details>
</div>
