<form method="get" action="{{ route('entregas-policia.index') }}" class="card mb-3 ep-filtros"
      data-filtros-calendario
      data-cantidades="{{ implode(',', $cantidadesPagina) }}">
    <div class="card-body">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-md-4">
                <x-filtros.calendario-mes :mes="$filtros['mes'] ?? ''" :anio="$filtros['anio'] ?? null" />
            </div>

            <div class="col-12 col-md-4">
                <label for="ep-cantidad" class="form-label">Mostrar</label>
                <div class="ep-control-flechas">
                    <input type="text" id="ep-cantidad" class="form-control" value="{{ $porPagina }} registros" readonly>
                    <input type="hidden" name="por_pagina" value="{{ $porPagina }}">
                    <div class="ep-flechas">
                        <button type="button" data-control="ep-cantidad" data-paso="1" aria-label="Aumentar registros por página" aria-controls="ep-cantidad"><i class="bi bi-chevron-up" aria-hidden="true"></i></button>
                        <button type="button" data-control="ep-cantidad" data-paso="-1" aria-label="Disminuir registros por página" aria-controls="ep-cantidad"><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                    </div>
                </div>
            </div>

            <div class="col-12 col-md-4 ep-actions">
                <button type="submit" class="btn ep-primary"><i class="bi bi-funnel me-1" aria-hidden="true"></i> Filtrar</button>
                <a class="btn btn-outline-secondary" href="{{ route('entregas-policia.index') }}"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i> Limpiar</a>
            </div>
        </div>
    </div>
</form>
