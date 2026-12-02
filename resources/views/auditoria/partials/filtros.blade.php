<div class="card audit-card audit-filtros {{ $general ? 'audit-filtros-sistema' : '' }} mb-3">
    @unless($general)
        <div class="card-header audit-card-header">
            <h2><i class="bi bi-funnel me-1" aria-hidden="true"></i> Filtros de auditoría</h2>
        </div>
    @endunless
    <div class="card-body">
        <form method="GET" action="{{ route('auditoria.index') }}">
            <div class="audit-filtros-grid">
                @php
                    $nombreUsuario = fn ($usuario) => trim($usuario->nombre.' '.$usuario->apellido);
                    $claveNombre = fn ($usuario) => mb_strtolower($nombreUsuario($usuario));
                    $frecuencias = $usuarios->countBy($claveNombre);
                    $opcionesUsuario = $usuarios->mapWithKeys(fn ($usuario) => [
                        $usuario->id => $nombreUsuario($usuario)
                            .($frecuencias[$claveNombre($usuario)] > 1 ? ' · #'.$usuario->id : '')
                            .(!$usuario->estado ? ' · Inactivo' : ''),
                    ]);
                    $opcionesModulo = $tablas->mapWithKeys(fn ($tabla) => [
                        $tabla => ucfirst(str_replace('_', ' ', $tabla)),
                    ])->sort(SORT_NATURAL | SORT_FLAG_CASE);
                @endphp
                @include('auditoria.partials.selector', [
                    'id' => 'audit-usuario', 'parametro' => 'usuario_id', 'etiqueta' => 'Usuario',
                    'todos' => 'Todos', 'placeholder' => 'Buscar por nombre',
                    'etiquetaBusqueda' => 'Buscar usuario por nombre', 'sinResultados' => 'No se encontraron usuarios.',
                    'opciones' => $opcionesUsuario,
                ])
                @include('auditoria.partials.selector', [
                    'id' => 'audit-tabla', 'parametro' => 'tabla', 'etiqueta' => 'Módulo',
                    'todos' => 'Todos los módulos', 'placeholder' => 'Buscar módulo',
                    'etiquetaBusqueda' => 'Buscar módulo por nombre', 'sinResultados' => 'No se encontraron módulos.',
                    'opciones' => $opcionesModulo,
                ])
                <div class="audit-rango" data-audit-rango>
                    <div data-rango-control hidden>
                        <label for="audit-rango-fechas" class="form-label audit-label">Rango de fechas</label>
                        <div class="input-group">
                            <button type="button" class="btn btn-outline-secondary audit-rango-abrir" data-rango-abrir
                                    title="Abrir calendario" aria-label="Abrir calendario">
                                <i class="bi bi-calendar3" aria-hidden="true"></i>
                            </button>
                            <input id="audit-rango-fechas" class="form-control" type="text" readonly
                                   placeholder="dd/mm/aaaa - dd/mm/aaaa" aria-describedby="audit-rango-indicacion">
                            @unless($general)
                                <button type="button" class="btn btn-outline-secondary" data-rango-limpiar
                                        title="Limpiar rango" aria-label="Limpiar rango" disabled>
                                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                                </button>
                            @endunless
                        </div>
                        <span class="visually-hidden" id="audit-rango-indicacion" aria-live="polite"></span>
                    </div>
                    <div data-rango-respaldo class="audit-rango-respaldo">
                        @foreach(['fecha_desde' => 'Fecha desde', 'fecha_hasta' => 'Fecha hasta'] as $campo => $etiqueta)
                            <div>
                                <label for="{{ $campo }}" class="form-label audit-label">{{ $etiqueta }}</label>
                                <input id="{{ $campo }}" type="date" name="{{ $campo }}" value="{{ old($campo, request($campo)) }}"
                                       class="form-control @error($campo) is-invalid @enderror"
                                       lang="es-BO">
                            </div>
                        @endforeach
                    </div>
                    @foreach(['fecha_desde', 'fecha_hasta'] as $campo)
                        @error($campo)
                            <div class="small text-danger">{{ $message }}</div>
                        @enderror
                    @endforeach
                </div>
                @if($general)
                    <div class="audit-cantidad">
                        <label for="audit-por-pagina" class="form-label audit-label">Mostrar</label>
                        <div class="audit-cantidad-control" data-audit-cantidad>
                            <input id="audit-por-pagina" name="por_pagina" class="form-control" type="number"
                                   min="{{ min($cantidadesPagina) }}" max="{{ max($cantidadesPagina) }}"
                                   step="{{ max($cantidadesPagina) - min($cantidadesPagina) }}" value="{{ $porPagina }}" readonly>
                            <div class="audit-cantidad-flechas">
                                <button type="button" data-cantidad="max" aria-label="Aumentar registros por página" aria-controls="audit-por-pagina">
                                    <i class="bi bi-chevron-up" aria-hidden="true"></i>
                                </button>
                                <button type="button" data-cantidad="min" aria-label="Disminuir registros por página" aria-controls="audit-por-pagina">
                                    <i class="bi bi-chevron-down" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                @endif
                <div class="audit-filtros-acciones d-flex flex-wrap gap-2">
                    <button type="submit" class="btn btn-success"><i class="bi bi-search me-1" aria-hidden="true"></i> Buscar</button>
                    <a href="{{ route('auditoria.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i> Limpiar</a>
                </div>
            </div>
        </form>
    </div>
</div>
