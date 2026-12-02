
@extends('layouts.app')

@section('title', 'Series correlativas')

@section('content')
@php
    $rolActual = \App\Support\ActoresSistema::nombre(auth()->user());
    $puedeModificarSeries = auth()->user()->can('series-configurar');
    $nombresSeries = [
        'GAMS-GAS' => 'GAMS – Gasolina',
        'GAMS-DIE' => 'GAMS – Diésel',
        'POL-GAS' => 'Policía – Gasolina',
    ];
    $subtitulosSeries = [
        'GAMS-GAS' => 'Vales de uso interno (GAM Sacaba)',
        'GAMS-DIE' => 'Vales de uso interno (GAM Sacaba)',
        'POL-GAS' => 'Vales por lotes (Entrega a Policía)',
    ];
    $ordenSeries = ['GAMS-GAS' => 0, 'GAMS-DIE' => 1, 'POL-GAS' => 2];
    $seriesOrdenadas = collect($series)->sortBy(fn ($s) => $ordenSeries[$s->codigo_serie] ?? 99)->values();
    $puedeIniciarGestion = $puedeModificarSeries && !$gestionBloqueada;
@endphp

<style>
    .sc-wrap { --sc-verde: #075c36; --sc-verde-oscuro: #173f32; --sc-borde: #e1eae5; }
    .sc-titulo { color: #173f32; font-weight: 750; letter-spacing: -.4px; }
    .sc-panel { background: #fff; border: 1px solid var(--sc-borde); border-radius: 13px; box-shadow: 0 5px 16px rgba(16, 64, 42, .06); }
    .sc-barra { padding: 13px 17px; background: #f8faf9; border: 1px solid var(--sc-borde); border-radius: 12px; }
    .sc-serie { border-left: 4px solid #13884b; height: 100%; padding: 20px; }
    .sc-icono { display: inline-flex; align-items: center; justify-content: center; width: 47px; height: 47px; border-radius: 12px; background: #e5f7eb; color: #08743d; font-size: 23px; flex-shrink: 0; }
    .sc-numero { color: #075c36; font-size: clamp(1.2rem, 2vw, 1.65rem); font-weight: 750; font-variant-numeric: tabular-nums; letter-spacing: .3px; }
    .sc-estado { background: #d6f4df; color: #145c32; font-size: .78rem; padding: 5px 9px; border-radius: 9px; font-weight: 700; }
    .sc-estado-pendiente { background: #fff0c7; color: #79520c; }
    .sc-tabla thead th { background: #075c36; color: white; font-weight: 600; padding: .65rem .75rem; white-space: nowrap; }
    .sc-tabla tbody td { padding: .55rem .75rem; vertical-align: middle; }
    .sc-tabla tbody tr:last-child td { border-bottom: 0; }
    .sc-codigo { background: #d7f5df; color: #145c32; font-weight: 700; padding: 5px 8px; border-radius: 7px; white-space: nowrap; }
    .sc-info { background: #edf9f0; border: 1px solid #d5eedc; border-radius: 12px; padding: 18px; }
    .sc-modal-head { background: #173f32; color: white; }
    .sc-modal-head .btn-close { filter: invert(1) grayscale(100%); }
    .sc-small { font-size: .85rem; }
    .sc-btn { background: #087a40; border-color: #087a40; color: #fff; }
    .sc-btn:hover { background: #056534; border-color: #056534; color: #fff; }
    .sc-number { appearance: auto !important; -moz-appearance: auto !important; }
    .sc-number::-webkit-inner-spin-button, .sc-number::-webkit-outer-spin-button { -webkit-appearance: auto !important; display: block !important; opacity: 1; margin: 0; }
    .sc-gestion { display: inline-flex; width: 115px; position: relative; }
    .sc-gestion input { padding-inline-end: 30px; appearance: textfield; }
    .sc-gestion input::-webkit-inner-spin-button { appearance: none; }
    .sc-gestion-flechas { position: absolute; inset-block: 1px; inset-inline-end: 1px; display: grid; width: 26px; }
    .sc-gestion-flechas button { padding: 0; border: 0; background: transparent; color: #173f32; font-size: .7rem; line-height: 1; }
    .sc-gestion-flechas button:hover { background: #e5f7eb; }
    .sc-step { min-width: 46px; min-height: 44px; font-size: 1.4rem; font-weight: 700; }
    .sc-detalle dd { overflow-wrap: anywhere; }
    @media (max-width: 575.98px) { .sc-serie { padding: 15px; } .sc-numero { font-size: 1.2rem; } }
</style>

<div class="sc-wrap">
    <header class="d-flex align-items-center gap-3 mb-3">
        <i class="bi bi-layers fs-2 text-success" aria-hidden="true"></i>
        <h1 class="h3 sc-titulo mb-0">Series correlativas</h1>
    </header>

    @if(session('success'))
        <div class="alert alert-success" role="alert">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger" role="alert">
            <strong>Revise los datos ingresados:</strong>
            <ul class="mb-0 mt-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="sc-barra d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
        <form method="GET" action="{{ route('series-correlativas.index') }}" class="d-flex align-items-center flex-wrap gap-2">
            <label for="anio" class="fw-semibold mb-0"><i class="bi bi-calendar3 me-1 text-success"></i> Gestión:</label>
            <div class="sc-gestion" data-selector-gestion>
                <input id="anio" name="anio" type="number" min="2020" max="2100" step="1" value="{{ $anio }}" class="form-control" readonly>
                <div class="sc-gestion-flechas">
                    <button type="button" data-cambio-gestion="1" aria-label="Aumentar año" aria-controls="anio"><i class="bi bi-chevron-up" aria-hidden="true"></i></button>
                    <button type="button" data-cambio-gestion="-1" aria-label="Disminuir año" aria-controls="anio"><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
                </div>
            </div>
            <button class="btn btn-outline-success" type="submit">Ver</button>
        </form>
        <div class="d-flex flex-wrap gap-2">
           
            @if($puedeModificarSeries)
                <button class="btn sc-btn" type="button" data-bs-toggle="modal" data-bs-target="#iniciarAnioModal">
                    <i class="bi bi-plus-lg me-1"></i> Iniciar nueva gestión
                </button>
            @endif
        </div>
    </div>

    @if($puedeModificarSeries && !$gestionBloqueada && $seriesAnioActual < 3)
        <div class="alert alert-warning d-flex align-items-center justify-content-between flex-wrap gap-2">
            <span><i class="bi bi-exclamation-triangle me-1"></i> La gestión {{ now()->year }} aún no tiene sus tres series configuradas.</span>
            <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#iniciarAnioModal">Configurar gestión</button>
        </div>
    @endif

    <div class="row g-3 mb-4">
        @forelse($seriesOrdenadas as $serie)
            <div class="col-xl-4 col-md-6">
                <div class="sc-panel sc-serie">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                        <div class="d-flex align-items-center gap-2">
                            <span class="sc-icono"><i class="bi {{ $serie->codigo_serie === 'POL-GAS' ? 'bi-layers' : 'bi-fuel-pump-fill' }}" aria-hidden="true"></i></span>
                            <div>
                                <h2 class="h6 fw-bold mb-1">{{ $nombresSeries[$serie->codigo_serie] ?? $serie->codigo_serie }}</h2>
                                <div class="text-muted sc-small">{{ $subtitulosSeries[$serie->codigo_serie] ?? $serie->tipoSerie?->institucion }}</div>
                            </div>
                        </div>
                        <span class="sc-estado {{ $serie->estado === 'ACTIVA' ? '' : 'sc-estado-pendiente' }}">{{ $serie->estado === 'ACTIVA' ? 'Activa' : 'Cerrada' }}{{ $serie->anio < now()->year ? ' · Historial' : '' }}</span>
                    </div>
                    <hr class="my-3">
                    <div class="row text-center g-2">
                        <div class="col-6 border-end">
                            <div class="text-muted sc-small mb-1">Último número</div>
                            <div class="sc-numero">{{ $serie->ultimo_formateado }}</div>
                        </div>
                        <div class="col-6">
                            <div class="text-muted sc-small mb-1">Siguiente número</div>
                            <div class="sc-numero">{{ $serie->proximo_formateado ?? '—' }}</div>
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12"><div class="alert alert-info mb-0">No hay series registradas para la gestión {{ $anio }}.</div></div>
        @endforelse
    </div>

    <div class="row g-3">
        <div class="col-xl-8">
            <div class="sc-panel overflow-hidden">
                <div class="p-3 d-flex justify-content-between align-items-center">
                    <h2 class="h5 fw-bold mb-0"><i class="bi bi-list-ul me-2 text-success"></i> Detalle de series</h2>
                    <span class="text-muted small">Gestión {{ $anio }}</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover sc-tabla mb-0">
                        <thead><tr><th scope="col">Serie</th><th scope="col">Último número</th><th scope="col">Siguiente número</th><th scope="col">Estado</th><th scope="col">Acciones</th></tr></thead>
                        <tbody>
                            @forelse($seriesOrdenadas as $serie)
                                <tr>
                                    <td><span class="sc-codigo">{{ $serie->codigo_serie }}</span></td>
                                    <td class="fw-semibold text-nowrap">{{ $serie->ultimo_formateado }}</td>
                                    <td class="fw-semibold text-nowrap">{{ $serie->proximo_formateado ?? 'Límite alcanzado' }}</td>
                                    <td><span class="sc-estado {{ $serie->estado === 'ACTIVA' ? '' : 'sc-estado-pendiente' }}">{{ $serie->estado === 'ACTIVA' ? 'Activa' : 'Cerrada' }}{{ $serie->anio < now()->year ? ' · Historial' : '' }}</span></td>
                                    <td class="text-nowrap">
                                        <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#detalleSerie{{ $serie->id }}"><i class="bi bi-eye me-1"></i> Ver</button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-4">No hay series para esta gestión.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <aside class="sc-info h-100">
                <h2 class="h6 fw-bold mb-3"><i class="bi bi-info-circle-fill me-1 text-success"></i> Información</h2>
                <p class="small mb-2"><strong>GAMS:</strong> Gasolina y Diésel usan numeraciones independientes, sin depender de lotes.</p>
                <p class="small mb-2"><strong>Policía:</strong> Numeración por lotes y rangos autorizados.</p>
                <p class="small mb-0">Las nuevas series anuales conservan el historial de gestiones anteriores.</p>
            </aside>
        </div>
    </div>
</div>

{{-- Historial: navegación por gestión usando la ruta existente, sin agregar rutas nuevas. --}}
<div class="modal fade" id="historialSeriesModal" tabindex="-1" aria-labelledby="historialSeriesTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header sc-modal-head"><h2 class="modal-title fs-5" id="historialSeriesTitulo"><i class="bi bi-clock-history me-2"></i> Historial de gestiones</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <form method="GET" action="{{ route('series-correlativas.index') }}">
                <div class="modal-body">
                    <p class="text-muted">Seleccione una gestión para consultar las series registradas.</p>
                    <label class="form-label" for="anioHistorial">Año de gestión</label>
                    <input type="number" id="anioHistorial" name="anio" min="2020" max="2100" step="1" value="{{ $anio }}" class="form-control sc-number" data-anio-filtro inputmode="none" autocomplete="off" required>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn sc-btn">Consultar</button></div>
            </form>
        </div>
    </div>
</div>

@foreach($seriesOrdenadas as $serie)
    <div class="modal fade" id="detalleSerie{{ $serie->id }}" tabindex="-1" aria-labelledby="detalleTitulo{{ $serie->id }}" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
            <div class="modal-header sc-modal-head"><h2 class="modal-title fs-5" id="detalleTitulo{{ $serie->id }}">{{ $nombresSeries[$serie->codigo_serie] ?? $serie->codigo_serie }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body">
                <dl class="row mb-0 sc-detalle">
                    <dt class="col-6">Código</dt><dd class="col-6">{{ $serie->codigo_serie }}</dd>
                    <dt class="col-6">Descripción</dt><dd class="col-6">{{ $nombresSeries[$serie->codigo_serie] ?? $serie->codigo_serie }}</dd>
                    <dt class="col-6">Gestión</dt><dd class="col-6">{{ $serie->anio }}</dd>
                    <dt class="col-6">Estado</dt><dd class="col-6">{{ $serie->estado === 'ACTIVA' ? 'ACTIVA' : 'CERRADA' }}</dd>
                    <dt class="col-6">Fecha de creación</dt><dd class="col-6">{{ $serie->fecha_creacion?->format('d/m/Y H:i') ?? 'No registrada' }}</dd>
                    <dt class="col-6">Fecha de cierre</dt><dd class="col-6">{{ $serie->fecha_cierre?->format('d/m/Y H:i') ?? 'Aún activa, sin cierre' }}</dd>
                    <dt class="col-6">Motivo de la gestión</dt><dd class="col-6">{{ $serie->motivo_gestion ?? 'No registrado en el historial' }}</dd>
                    <dt class="col-6">Número inicial</dt><dd class="col-6">{{ str_pad((string) $serie->numero_inicial, \App\Models\NumeracionVale::relleno($serie->codigo_serie, (int) $serie->anio), '0', STR_PAD_LEFT) }}</dd>
                    <dt class="col-6">Relleno</dt><dd class="col-6">{{ \App\Models\NumeracionVale::relleno($serie->codigo_serie, (int) $serie->anio) }} dígitos</dd>
                    <dt class="col-6">Último número</dt><dd class="col-6 fw-bold">{{ $serie->ultimo_formateado }}</dd>
                    <dt class="col-6">Siguiente número</dt><dd class="col-6 fw-bold">{{ $serie->proximo_formateado ?? 'Límite alcanzado' }}</dd>
                    <dt class="col-6">Total de vales emitidos en esta serie</dt><dd class="col-6">{{ $serie->vales_count }}</dd>
                    <dt class="col-6">Creado por</dt><dd class="col-6">{{ $serie->creador?->name ?? 'No registrado en el historial' }}</dd>
                </dl>
                @if($serie->anio < now()->year)
                    <p class="small text-muted mt-2">Gestión anterior: disponible solo para consulta.</p>
                @elseif($serie->estado === 'ACTIVA')
                    <div class="alert alert-success small mb-0 mt-2">Esta serie está activa. Su numeración avanza mediante las operaciones autorizadas.</div>
                @endif
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button></div>
        </div></div>
    </div>
@endforeach

@if($puedeModificarSeries)
<div class="modal fade" id="iniciarAnioModal" tabindex="-1" aria-labelledby="iniciarAnioTitulo" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
        <form method="POST" action="{{ route('series-correlativas.iniciar-anio') }}" id="iniciarAnioForm" class="sc-modal-form">
            @csrf
            <div class="modal-header sc-modal-head"><h2 class="modal-title fs-5" id="iniciarAnioTitulo"><i class="bi bi-calendar-plus me-2"></i> Iniciar nueva gestión</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
            <div class="modal-body">
                <div id="avisoGestion" class="alert alert-warning small" role="status"></div>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="nuevoAnio" class="form-label fw-semibold">Año de gestión <span class="text-danger">*</span></label>
                        <div class="input-group">
                            <button type="button" class="btn btn-outline-success sc-step" data-step-target="nuevoAnio" data-step="-1" aria-label="Disminuir año">−</button>
                            <input id="nuevoAnio" name="anio" type="number" min="2020" max="2100" step="1" class="form-control sc-number @error('anio') is-invalid @enderror" value="{{ old('anio', $anioInicioSugerido) }}" required>
                            <button type="button" class="btn btn-outline-success sc-step" data-step-target="nuevoAnio" data-step="1" aria-label="Aumentar año">+</button>
                        </div>
                        @error('anio')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-md-8 d-flex align-items-end"><div class="sc-info w-100 py-2 small"><i class="bi bi-info-circle-fill me-1 text-success"></i> El inicio y relleno se pueden ajustar aquí hasta el primer movimiento. Después quedan bloqueados por el año.</div></div>
                    @foreach(['gams_gas' => 'GAMS-GAS', 'gams_die' => 'GAMS-DIE', 'pol_gas' => 'POL-GAS'] as $campo => $codigo)
                    @php($config = $configuracionActual->get($codigo))
                    <div class="col-md-4">
                        <div class="fw-semibold mb-2">{{ $codigo }}</div>
                        <label for="primer_{{ $campo }}" class="form-label">Número inicial</label>
                        <input id="primer_{{ $campo }}" name="primer_{{ $campo }}" type="number" min="1" max="999999999999999" step="1" inputmode="numeric" class="form-control sc-number inicio-serie @error('primer_'.$campo) is-invalid @enderror" data-campo="{{ $campo }}" value="{{ old('primer_'.$campo, $config?->numero_inicial ?? 1) }}" required @disabled($gestionBloqueada)>
                        @error('primer_'.$campo)<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <label for="relleno_{{ $campo }}" class="form-label mt-2">Relleno</label>
                        <input id="relleno_{{ $campo }}" name="relleno_{{ $campo }}" type="number" min="1" max="15" step="1" class="form-control sc-number relleno-serie @error('relleno_'.$campo) is-invalid @enderror" data-campo="{{ $campo }}" value="{{ old('relleno_'.$campo, $config?->relleno ?? 6) }}" required @disabled($gestionBloqueada)>
                        @error('relleno_'.$campo)<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="small mt-2">Vista previa: <output id="preview_{{ $campo }}" class="fw-bold" aria-live="polite"></output></div>
                    </div>
                    @endforeach
                    <div class="col-12">
                        <label for="motivoInicioAnio" class="form-label fw-semibold">Motivo de la gestión <span class="text-danger">*</span></label>
                        <textarea id="motivoInicioAnio" name="motivo" rows="2" maxlength="1000" class="form-control @error('motivo') is-invalid @enderror" placeholder="Ej.: Inicio de gestión anual" required>{{ old('motivo') }}</textarea>
                        @error('motivo')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12">
                        <label for="confirmacionInicioAnio" class="form-label fw-semibold">Confirmación: escriba <strong id="textoConfirmacionInicioAnio">INICIAR {{ old('anio', $anioInicioSugerido) }}</strong></label>
                        <input id="confirmacionInicioAnio" name="confirmacion" type="text" class="form-control @error('confirmacion') is-invalid @enderror" value="{{ old('confirmacion') }}" autocomplete="off" required>
                        @error('confirmacion')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button id="guardarGestion" type="submit" class="btn sc-btn" @unless($puedeIniciarGestion) disabled @endunless><i class="bi bi-check2 me-1"></i> Iniciar gestión</button>
            </div>
        </form>
    </div></div>
</div>
@endif

<script>
document.addEventListener('DOMContentLoaded', () => {
    const selectorGestion = document.querySelector('[data-selector-gestion]');
    const anioConsulta = selectorGestion.querySelector('input');

    selectorGestion.querySelectorAll('[data-cambio-gestion]').forEach(flecha => {
        flecha.addEventListener('click', () => {
            const destino = anioConsulta.valueAsNumber + Number(flecha.dataset.cambioGestion);
            if (destino >= Number(anioConsulta.min) && destino <= Number(anioConsulta.max)) {
                anioConsulta.value = String(destino);
            }
        });
    });

    const configuraciones = @json($configuracionesPorAnio);
    const anioActual = {{ (int) now()->year }};
    const campos = ['gams_gas', 'gams_die', 'pol_gas'];
    const codigos = {gams_gas: 'GAMS-GAS', gams_die: 'GAMS-DIE', pol_gas: 'POL-GAS'};
    function previsualizar(campo) {
        const inicio = document.getElementById(`primer_${campo}`);
        const relleno = Number(document.getElementById(`relleno_${campo}`).value);
        const salida = document.getElementById(`preview_${campo}`);
        const texto = inicio.value.replace(/^0+/, '') || '0';
        const valido = /^[0-9]{1,15}$/.test(inicio.value) && texto !== '0'
            && Number.isInteger(relleno) && relleno >= 1 && relleno <= 15;
        salida.textContent = valido ? texto.padStart(relleno, '0') : 'Revise el inicio y relleno';
        inicio.setCustomValidity(valido ? '' : 'Ingrese un número inicial entero positivo.');
    }
    document.querySelectorAll('.inicio-serie, .relleno-serie').forEach(campo => {
        campo.addEventListener('input', () => previsualizar(campo.dataset.campo));
        previsualizar(campo.dataset.campo);
    });
    const nuevoAnio = document.getElementById('nuevoAnio');
    const confirmacion = document.getElementById('textoConfirmacionInicioAnio');
    function actualizarGestion(cargar = true) {
        if (!nuevoAnio) return;
        const anio = Number(nuevoAnio.value);
        const valido = Number.isInteger(anio) && anio >= 2020 && anio <= 2100;
        nuevoAnio.setCustomValidity(valido ? '' : 'El año debe ser un entero entre 2020 y 2100.');
        const config = configuraciones[anio];
        const bloqueada = Boolean(config?.bloqueada) || anio < anioActual;
        campos.forEach(campo => {
            const inicio = document.getElementById(`primer_${campo}`);
            const relleno = document.getElementById(`relleno_${campo}`);
            if (cargar) {
                inicio.value = config?.series?.[codigos[campo]]?.inicio ?? 1;
                relleno.value = config?.series?.[codigos[campo]]?.relleno ?? 6;
            }
            inicio.disabled = relleno.disabled = bloqueada || !valido;
            previsualizar(campo);
        });
        document.getElementById('guardarGestion').disabled = !valido || bloqueada || anio !== anioActual;
        const aviso = document.getElementById('avisoGestion');
        aviso.textContent = !valido ? 'El año debe estar entre 2020 y 2100.'
            : bloqueada ? 'Esta gestión está bloqueada. Su inicio y relleno se conservan como historial.'
            : anio !== anioActual ? `Puede previsualizar esta gestión. Solo podrá iniciarla cuando llegue el año ${anio}.`
            : 'Elija el inicio y relleno de cada serie. Se bloquearán con el primer movimiento.';
        if (confirmacion) confirmacion.textContent = `INICIAR ${nuevoAnio.value || '____'}`;
    }
    nuevoAnio?.addEventListener('input', () => actualizarGestion());
    document.querySelectorAll('[data-step-target]').forEach(boton => {
        boton.addEventListener('click', () => {
            const input = document.getElementById(boton.dataset.stepTarget);
            if (input.disabled || input.readOnly) return;
            const minimo = Number(input.min), maximo = Number(input.max);
            const valor = Number(input.value);
            input.value = Math.min(maximo, Math.max(minimo, (Number.isFinite(valor) ? valor : minimo) + Number(boton.dataset.step)));
            input.dispatchEvent(new Event('input', {bubbles: true}));
        });
    });
    actualizarGestion(false);
    @if($errors->has('relleno_gams_gas') || $errors->has('relleno_gams_die') || $errors->has('relleno_pol_gas') || $errors->has('anio') || $errors->has('primer_gams_gas') || $errors->has('primer_pol_gas') || $errors->has('primer_gams_die') || $errors->has('motivo') || $errors->has('confirmacion'))
        const modal = document.getElementById('iniciarAnioModal');
        if (modal && window.bootstrap?.Modal) window.bootstrap.Modal.getOrCreateInstance(modal).show();
    @endif
});
</script>
@endsection
