@extends('layouts.app')

@section('title', 'Reportes')

@section('content')
@php
    $seleccionReporte = old('tipo_reporte', request('tipo_reporte', request('seleccionar', '')));
    $tarjetas = [
        ['general', 'bar-chart-fill', 'General de consumo'],
        ['vehiculo', 'car-front-fill', 'Consumo por vehículo'],
        ['individual', 'person-vcard-fill', 'Consumo individual por vehículo'],
        ['apertura', 'layers-fill', 'Consumo por apertura programática'],
    ];
@endphp
<div class="container-fluid sig-reportes">
    <div class="report-hero mb-3">
        <div>
            <span class="report-eyebrow">SIGECOM · GAM SACABA</span>
            <h1>Reportes de combustible</h1>
        </div>
        <div class="report-current-period"><i class="bi bi-calendar3" aria-hidden="true"></i><div><small>PERÍODO ACTUAL</small><strong>{{ ucfirst(now()->locale('es')->translatedFormat('F Y')) }}</strong></div></div>
    </div>

    <nav class="report-section" aria-label="Tipo de reporte">
        <div class="row g-2">
            @foreach($tarjetas as [$tipo, $icono, $titulo])
                <div class="col-12 col-sm-6 col-xl-3">
                    <a class="report-choice {{ $seleccionReporte === $tipo ? 'is-selected' : '' }}"
                       data-report-choice="{{ $tipo }}"
                       href="{{ route('reportes.index', ['seleccionar' => $tipo]) }}#filtros-reportes"
                       aria-current="{{ $seleccionReporte === $tipo ? 'true' : 'false' }}">
                        <i class="bi bi-{{ $icono }}" aria-hidden="true"></i>
                        <span>{{ $titulo }}</span>
                    </a>
                </div>
            @endforeach
        </div>
    </nav>

    @if($errors->any())
        <div class="alert alert-danger" role="alert">
            <strong>No se pudo generar el reporte. Revise estos datos:</strong>
            <ul class="mb-0 mt-2">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card report-filter-card shadow-sm border-0" id="filtros-reportes" @if(!$seleccionReporte && !$errors->any()) hidden @endif>
        <div class="card-body">
            <form method="GET" action="{{ route('reportes.index') }}" id="formCentroReportes" data-skip-submit-processing="true" data-consulta-manual>
                <input type="hidden" name="formato" id="formatoReporte" value="html">
                <input type="hidden" name="tipo_reporte" id="tipo_reporte" value="{{ $seleccionReporte }}">
                <fieldset class="report-general-filters">
                    <legend>Filtros generales</legend>
                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-sm-6 col-lg">
                            <label for="tipo_combustible_id" class="form-label fw-semibold">Tipo de combustible</label>
                            <select name="tipo_combustible_id" id="tipo_combustible_id" class="form-select">
                                <option value="">Todos los combustibles</option>
                                @foreach($tiposCombustible as $tipoCombustible)
                                    <option value="{{ $tipoCombustible->id }}" @selected(old('tipo_combustible_id', request('tipo_combustible_id')) == $tipoCombustible->id)>{{ $tipoCombustible->nombre }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-sm-6 col-lg">
                            <label for="periodicidad" id="etiqueta-periodicidad" class="form-label fw-semibold">{{ in_array($seleccionReporte, ['vehiculo', 'individual', 'apertura'], true) ? 'Período de consulta' : 'Período' }}</label>
                            <select name="periodicidad" id="periodicidad" class="form-select">
                                <option value="general" data-periodo-general @selected(old('periodicidad', request('periodicidad')) === 'general')>General · todo el historial</option>
                                <option value="mensual" @selected(old('periodicidad', request('periodicidad', 'mensual')) === 'mensual')>Mensual</option>
                                <option value="anual" @selected(old('periodicidad', request('periodicidad')) === 'anual')>Anual</option>
                                <option value="diario" data-periodo-general @selected(old('periodicidad', request('periodicidad')) === 'diario')>Fecha específica</option>
                                <option value="personalizado" @selected(old('periodicidad', request('periodicidad', 'mensual')) === 'personalizado')>Rango de fechas</option>
                            </select>
                        </div>
                        <div class="col-12 col-sm-6 col-lg" id="mes-wrapper">
                            <label for="mes" class="form-label">Mes</label>
                            <select name="mes" id="mes" class="form-select">
                                @foreach(range(1, 12) as $mes)
                                    <option value="{{ $mes }}" @selected(old('mes', request('mes', date('n'))) == $mes)>
                                        {{ ucfirst(\Carbon\Carbon::create(now()->year, $mes, 1)->locale('es')->translatedFormat('F')) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 col-sm-6 col-lg" id="anio-wrapper">
                            <label for="anio" class="form-label">Gestión (Año)</label>
                            <input type="number" name="anio" id="anio" min="2000" max="2100" class="form-control" value="{{ old('anio', request('anio', now()->year)) }}" data-anio-filtro inputmode="none" autocomplete="off">
                        </div>
                        <div class="w-100 mt-0" id="fechas-nueva-fila" hidden></div>
                        @foreach(['inicio' => 'Fecha inicial', 'fin' => 'Fecha final'] as $extremo => $etiqueta)
                            <div class="col-12 col-sm-6 col-lg" id="fecha-{{ $extremo }}-wrapper" hidden>
                                <label for="fecha_{{ $extremo }}" id="etiqueta-fecha-{{ $extremo }}" class="form-label">{{ $etiqueta }}</label>
                                <div class="report-date-control">
                                    <input type="date" name="fecha_{{ $extremo }}" id="fecha_{{ $extremo }}" class="form-control"
                                           value="{{ old('fecha_' . $extremo, request('fecha_' . $extremo)) }}" aria-describedby="fecha_rango_error">
                                    <button type="button" class="form-control report-date-button" id="abrir-calendario-{{ $extremo }}"
                                            aria-labelledby="etiqueta-fecha-{{ $extremo }} fecha-visible-{{ $extremo }}"
                                            aria-describedby="fecha_rango_error" hidden>
                                        <span id="fecha-visible-{{ $extremo }}">dd/mm/aaaa</span>
                                        <i class="bi bi-calendar3" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <p class="small text-danger mt-2 mb-0" id="fecha_rango_error" role="alert" hidden>La fecha final no puede ser anterior a la fecha inicial.</p>
                </fieldset>

                <fieldset id="filtros-especificos" class="report-specific-filters mt-3" hidden>
                    <legend>Filtros específicos del reporte</legend>
                    <div class="row g-3">
                        <fieldset class="col-sm-6 report-filter" data-report-types="general" hidden disabled>
                            <label for="unidad_id" class="form-label">Unidad</label>
                            <select name="unidad_id" id="unidad_id" class="form-select">
                                <option value="">Todas las unidades</option>
                                @foreach($unidades as $unidad)
                                    <option value="{{ $unidad->id }}" @selected(old('unidad_id', request('unidad_id')) == $unidad->id)>{{ $unidad->nombre }}</option>
                                @endforeach
                            </select>
                        </fieldset>
                        <fieldset class="col-sm-6 report-filter report-vehiculo-individual" data-report-types="individual" hidden disabled>
                            @include('auditoria.partials.selector', [
                                'id' => 'vehiculo_individual_id', 'parametro' => 'vehiculo_id', 'etiqueta' => 'Vehículo',
                                'todos' => 'Seleccione un vehículo', 'placeholder' => 'Buscar por código o placa...',
                                'etiquetaBusqueda' => 'Buscar vehículo por código o placa', 'sinResultados' => 'No se encontraron vehículos.',
                                'opciones' => $vehiculoElegido ? [$vehiculoElegido->id => $vehiculoElegido->codigo.' · '.$vehiculoElegido->placa] : [],
                            ])
                            <p id="estadoVehiculosIndividual" class="form-text mb-0" role="status" hidden></p>
                        </fieldset>
                        <fieldset class="col-sm-6 report-filter" data-report-types="apertura" hidden disabled>
                            <label for="apertura_consumo_id" class="form-label">Apertura programática</label>
                            <select name="apertura_programatica_id" id="apertura_consumo_id" class="form-select" aria-describedby="estadoAperturas">
                                <option value="">Todas las aperturas</option>
                                @if($aperturaElegida)
                                    <option value="{{ $aperturaElegida->id }}" selected>{{ $aperturaElegida->codigo }}</option>
                                @endif
                            </select>
                            <p id="estadoAperturas" class="form-text mb-0" role="status" hidden></p>
                        </fieldset>
                    </div>
                </fieldset>


                <div class="report-action-bar d-flex flex-wrap align-items-center gap-2 mt-3">
                    <button class="btn btn-success btn-generar-reporte" type="submit" data-formato="html" data-consulta-html>
                        <i class="bi bi-bar-chart-fill me-1" aria-hidden="true"></i>Generar reporte
                    </button>
                    <button class="btn btn-outline-success" type="submit" data-formato="pdf" aria-label="Descargar PDF" title="Descargar PDF">
                        <i class="bi bi-file-earmark-pdf-fill" aria-hidden="true"></i> PDF
                    </button>
                    <button class="btn btn-outline-success" type="submit" data-formato="excel" aria-label="Descargar Excel" title="Descargar Excel">
                        <i class="bi bi-file-earmark-excel-fill" aria-hidden="true"></i> Excel
                    </button>
                    <button class="btn btn-outline-success" type="submit" data-formato="imprimir" aria-label="Imprimir reporte" title="Imprimir reporte">
                        <i class="bi bi-printer-fill" aria-hidden="true"></i> Imprimir
                    </button>
                    <button class="btn btn-light ms-md-auto" type="button" id="limpiarFiltros"><i class="bi bi-eraser-fill me-1" aria-hidden="true"></i>Limpiar filtros</button>
                </div>
            </form>
        </div>
    </div>

    <section class="mt-4" aria-labelledby="resultado-reporte-titulo" aria-live="polite">
        <h3 id="resultado-reporte-titulo" class="visually-hidden">Resultado del reporte</h3>
        <div id="estadoReporte" class="alert alert-info" role="status" hidden></div>
        <div id="resultadoReporte">
            @if($reportHtml)
                @include('reportes.partials.resultado', ['reportHtml' => $reportHtml])
            @endif
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/auditoria-selectores.js') }}" defer></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const reportType = document.getElementById('tipo_reporte');
    const form = document.getElementById('formCentroReportes');
    const formatInput = document.getElementById('formatoReporte');
    const groups = document.querySelectorAll('.report-filter');
    const resultContainer = document.getElementById('resultadoReporte');
    const statusMessage = document.getElementById('estadoReporte');
    const periodicity = document.getElementById('periodicidad');
    const monthWrapper = document.getElementById('mes-wrapper');
    const monthInput = document.getElementById('mes');
    const yearWrapper = document.getElementById('anio-wrapper');
    const yearInput = document.getElementById('anio');
    const startDateWrapper = document.getElementById('fecha-inicio-wrapper');
    const endDateWrapper = document.getElementById('fecha-fin-wrapper');
    const fechaInicio = document.getElementById('fecha_inicio');
    const fechaFin = document.getElementById('fecha_fin');
    const abrirCalendarioInicio = document.getElementById('abrir-calendario-inicio');
    const abrirCalendarioFin = document.getElementById('abrir-calendario-fin');
    const fechaRangoError = document.getElementById('fecha_rango_error');
    // These are reusable controls, not flash notices. Keep AdminLTE's automatic
    // dismissal from removing them before the user submits another query.
    statusMessage.addEventListener('close.bs.alert', event => event.preventDefault());
    const activeOperations = new Set();
    let consultaHtmlPendiente = false;
    const buttons = form.querySelectorAll('button[data-formato]');
    const combustible = document.getElementById('tipo_combustible_id');
    const specificFilters = document.getElementById('filtros-especificos');
    const vehiculoIndividual = document.getElementById('vehiculo_individual_id');
    const estadoVehiculos = document.getElementById('estadoVehiculosIndividual');
    const aperturaConsumo = document.getElementById('apertura_consumo_id');
    const estadoAperturas = document.getElementById('estadoAperturas');
    let solicitudAperturas;
    let aperturasActualizadas = false;
    let solicitudVehiculos;
    let vehiculosDisponibles = false;
    let filtrosVehiculosCargados = '';
    let mostrarAvisosOpciones = @json((bool) $reportHtml);
    const startDateLabel = document.getElementById('etiqueta-fecha-inicio');
    const endDateLabel = document.getElementById('etiqueta-fecha-fin');
    document.getElementById('limpiarFiltros').addEventListener('click', () => {
        ++latestReportRequest;
        mostrarAvisosOpciones = false;
        estadoVehiculos.hidden = true;
        estadoAperturas.hidden = true;
        const selected = reportType.value;
        form.reset();
        reportType.value = selected;
        combustible.value = '';
        periodicity.value = 'mensual';
        monthInput.value = @json((string) now()->month);
        yearInput.value = @json((string) now()->year);
        form.querySelectorAll('#unidad_id, #vehiculo_individual_id, #fecha_inicio, #fecha_fin').forEach(el => el.value = '');
        aperturaConsumo.value = '';
        vehiculoIndividual.dispatchEvent(new Event('opciones-actualizadas'));
        resultContainer.replaceChildren();
        statusMessage.hidden = true;
        updateFilters();
        const url = new URL(form.action, location.href);
        url.search = new URLSearchParams({seleccionar: selected});
        window.history.replaceState({}, '', url.href);
    });
    let latestReportRequest = 0;

    // Scripts inserted by DOMParser are inert. Bind only the report's text fields,
    // without executing returned scripts or registering duplicate page listeners.
    function initializeReport() {
        const pairs = [
            ['textoInformeInput', 'textoInformeDocumento'],
            ['notaReporteInput', 'notaReporteTexto'],
            ['cierreReporteInput', 'cierreReporteDocumento'],
            ['textoSuperior', 'textoSuperiorImpreso'],
            ['textoInferior', 'textoInferiorImpreso'],
        ];
        pairs.forEach(([sourceId, targetId]) => {
            const source = resultContainer.querySelector('#' + sourceId);
            const target = resultContainer.querySelector('#' + targetId);
            if (!source || !target) return;
            source.removeAttribute('oninput');
            const update = () => {
                target.textContent = source.value.trim();
                const block = sourceId === 'notaReporteInput'
                    ? resultContainer.querySelector('#notaReporteDocumento') : target;
                if (sourceId.endsWith('Input')) block.style.display = source.value.trim() ? 'block' : 'none';
            };
            source.oninput = update;
            update();
        });
    }
    initializeReport();

    document.querySelectorAll('[data-report-choice]').forEach(link => {
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0) return;
            event.preventDefault();
            if (reportType.value !== link.dataset.reportChoice) {
                mostrarAvisosOpciones = false;
                estadoVehiculos.hidden = true;
                estadoAperturas.hidden = true;
            }
            reportType.value = link.dataset.reportChoice;
            document.getElementById('filtros-reportes').hidden = false;
            updateFilters();
            document.getElementById('filtros-reportes').scrollIntoView({behavior: 'smooth', block: 'start'});
            combustible.focus({preventScroll: true});
        });
    });

    buttons.forEach((button) => {
        button.dataset.originalHtml = button.innerHTML;
    });

    function setButtonProcessing(button, processing) {
        if (!button) {
            return;
        }

        button.disabled = processing;
        button.innerHTML = processing
            ? '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Procesando...'
            : button.dataset.originalHtml;
    }

    function showOperationError(message) {
        statusMessage.hidden = false;
        statusMessage.className = 'alert alert-danger';
        statusMessage.textContent = message;
    }

    function updateFilters() {
        const selected = reportType.value;
        let hasSpecificFilters = false;

        groups.forEach((group) => {
            const types = group.dataset.reportTypes.split(',');
            const visible = types.includes(selected);

            group.hidden = !visible;
            group.disabled = !visible;
            hasSpecificFilters ||= visible && specificFilters.contains(group);
        });
        specificFilters.hidden = !hasSpecificFilters;

        document.querySelectorAll('[data-report-choice]').forEach(link => {
            const active = link.dataset.reportChoice === selected;
            link.setAttribute('aria-current', String(active));
            link.classList.toggle('is-selected', active);
        });
        buttons.forEach(button => button.disabled = !selected);
        updatePeriodicity();
        actualizarVehiculosIndividuales();
        actualizarAperturas();
    }

    function prepararCriteriosOpciones() {
        if ([monthInput, yearInput, fechaInicio, fechaFin].some(campo => !campo.disabled && !campo.validity.valid)) return null;
        const datos = new FormData(form);
        const parametros = new URLSearchParams();
        for (const nombre of ['periodicidad', 'mes', 'anio', 'fecha_inicio', 'fecha_fin', 'tipo_combustible_id']) {
            if (datos.get(nombre)) parametros.set(nombre, datos.get(nombre));
        }
        return parametros;
    }

    async function actualizarAperturas() {
        solicitudAperturas?.abort();
        solicitudAperturas = null;
        if (reportType.value !== 'apertura') return;

        const criterios = prepararCriteriosOpciones();
        if (!criterios) {
            aperturasActualizadas = false;
            estadoAperturas.hidden = true;
            return;
        }
        const url = new URL(form.action, location.href);
        criterios.set('tipo_reporte', 'apertura');
        criterios.set('opciones_aperturas', '1');
        url.search = criterios.toString();

        const solicitud = new AbortController();
        solicitudAperturas = solicitud;
        aperturasActualizadas = false;
        estadoAperturas.hidden = !mostrarAvisosOpciones;
        estadoAperturas.textContent = 'Buscando aperturas con consumo…';
        try {
            const respuesta = await fetch(url, {signal: solicitud.signal, headers: {Accept: 'application/json'}});
            if (!respuesta.ok) throw new Error();
            const aperturas = await respuesta.json();
            if (solicitud.signal.aborted) return;

            const anterior = aperturaConsumo.value;
            aperturaConsumo.replaceChildren(
                new Option('Todas las aperturas', '', true),
                ...aperturas.map(({id, codigo}) => new Option(codigo, id))
            );
            aperturaConsumo.value = aperturas.some(({id}) => String(id) === anterior) ? anterior : '';
            aperturasActualizadas = true;
            estadoAperturas.hidden = !mostrarAvisosOpciones || aperturas.length > 0;
            estadoAperturas.textContent = 'No hay aperturas con consumo para los filtros seleccionados.';
        } catch {
            if (solicitud.signal.aborted) return;
            estadoAperturas.textContent = 'No se pudieron actualizar las aperturas. Revisa los filtros y vuelve a intentarlo.';
        } finally {
            if (solicitudAperturas === solicitud) solicitudAperturas = null;
        }
    }

    async function actualizarVehiculosIndividuales() {
        if (reportType.value !== 'individual') {
            solicitudVehiculos?.abort();
            solicitudVehiculos = null;
            return;
        }

        const parametros = prepararCriteriosOpciones();
        if (!parametros) {
            solicitudVehiculos?.abort();
            solicitudVehiculos = null;
            vehiculosDisponibles = false;
            estadoVehiculos.hidden = true;
            return;
        }
        const criterios = parametros.toString();
        if (vehiculosDisponibles && filtrosVehiculosCargados === criterios) return;

        solicitudVehiculos?.abort();
        const solicitud = new AbortController();
        solicitudVehiculos = solicitud;
        vehiculosDisponibles = false;
        estadoVehiculos.hidden = !mostrarAvisosOpciones;
        estadoVehiculos.textContent = 'Buscando vehículos con cargas…';

        try {
            const url = new URL(@json(route('reportes.vehiculo-individual.opciones')), location.href);
            url.search = criterios;
            const respuesta = await fetch(url, {signal: solicitud.signal, headers: {Accept: 'application/json'}});
            if (!respuesta.ok) throw new Error();
            const vehiculos = await respuesta.json();
            if (solicitud.signal.aborted) return;
            const anterior = vehiculoIndividual.value;
            vehiculoIndividual.replaceChildren(
                new Option('Seleccione un vehículo', ''),
                ...vehiculos.map(({id, codigo, placa}) => new Option(codigo + ' · ' + placa, id))
            );
            vehiculoIndividual.value = anterior;
            if (vehiculoIndividual.selectedIndex < 0) vehiculoIndividual.selectedIndex = 0;
            vehiculoIndividual.dispatchEvent(new Event('opciones-actualizadas'));
            vehiculosDisponibles = vehiculos.length > 0;
            filtrosVehiculosCargados = criterios;
            estadoVehiculos.hidden = !mostrarAvisosOpciones || vehiculosDisponibles;
            estadoVehiculos.textContent = 'No hay vehículos con cargas registradas en este período';
        } catch (error) {
            if (solicitud.signal.aborted) return;
            estadoVehiculos.textContent = 'No se pudieron cargar los vehículos. Revisa los filtros y vuelve a intentarlo.';
        }
    }

    function updatePeriodicity() {
        const general = reportType.value === 'general';
        const consultaAcotada = Boolean(reportType.value) && !general;
        document.getElementById('etiqueta-periodicidad').textContent = consultaAcotada ? 'Período de consulta' : 'Período';
        periodicity.querySelectorAll('[data-periodo-general]').forEach(opcion => {
            opcion.hidden = consultaAcotada;
            opcion.disabled = consultaAcotada;
        });
        if (consultaAcotada && ['general', 'diario'].includes(periodicity.value)) {
            periodicity.value = 'mensual';
        }
        const selected = periodicity.value;
        const monthly = selected === 'mensual';
        const annual = selected === 'anual';
        const singleDay = selected === 'diario';
        const custom = selected === 'personalizado';

        monthWrapper.hidden = !general && !monthly;
        monthInput.disabled = !monthly;
        yearWrapper.hidden = !general && !(monthly || annual);
        yearInput.disabled = !(monthly || annual);
        yearInput.required = monthly || annual;
        monthInput.required = monthly;
        startDateWrapper.hidden = !(singleDay || custom);
        endDateWrapper.hidden = !custom;
        document.getElementById('fechas-nueva-fila').hidden = !general || !(singleDay || custom);
        fechaInicio.disabled = !(singleDay || custom);
        fechaInicio.required = singleDay || (consultaAcotada && custom);
        startDateLabel.textContent = consultaAcotada ? 'Desde' : (singleDay ? 'Fecha' : 'Fecha inicial');
        fechaFin.disabled = !custom;
        fechaFin.required = consultaAcotada && custom;
        endDateLabel.textContent = consultaAcotada ? 'Hasta' : 'Fecha final';
        abrirCalendarioInicio.disabled = fechaInicio.disabled;
        abrirCalendarioFin.disabled = !custom;

        updateDateRange();
    }

    function connectCalendar(input, button, label, visibleDate) {
        const syncDate = () => {
            visibleDate.textContent = input.value ? input.value.split('-').reverse().join('/') : 'dd/mm/aaaa';
        };
        if (typeof input.showPicker !== 'function') return syncDate;

        input.classList.add('report-date-native');
        input.tabIndex = -1;
        button.hidden = false;
        label.htmlFor = button.id;
        button.addEventListener('click', () => {
            try {
                input.showPicker();
            } catch {
                // Browsers can restrict showPicker in embedded contexts.
                input.classList.remove('report-date-native');
                input.removeAttribute('tabindex');
                label.htmlFor = input.id;
                button.hidden = true;
                input.focus();
            }
        });
        input.addEventListener('invalid', () => {
            if (!button.hidden) button.focus();
        });
        return syncDate;
    }

    const syncStartDate = connectCalendar(fechaInicio, abrirCalendarioInicio, startDateLabel, document.getElementById('fecha-visible-inicio'));
    const syncEndDate = connectCalendar(fechaFin, abrirCalendarioFin, document.getElementById('etiqueta-fecha-fin'), document.getElementById('fecha-visible-fin'));

    function updateDateRange() {
        const supportsDateRange = periodicity.value === 'personalizado';
        const fechaInicial = supportsDateRange ? fechaInicio.value : '';
        const fechaFinal = supportsDateRange ? fechaFin.value : '';
        const rangoInvalido = Boolean(fechaInicial && fechaFinal && fechaFinal < fechaInicial);

        fechaInicio.max = fechaFinal;
        fechaFin.min = fechaInicial;
        fechaFin.setCustomValidity(rangoInvalido ? fechaRangoError.textContent.trim() : '');
        fechaFin.classList.toggle('is-invalid', rangoInvalido);
        abrirCalendarioFin.classList.toggle('is-invalid', rangoInvalido);
        if (rangoInvalido) abrirCalendarioFin.setAttribute('aria-invalid', 'true');
        else abrirCalendarioFin.removeAttribute('aria-invalid');
        syncStartDate();
        syncEndDate();
        fechaRangoError.hidden = !rangoInvalido;
    }

    periodicity.addEventListener('change', updatePeriodicity);
    fechaInicio.addEventListener('input', updateDateRange);
    fechaInicio.addEventListener('change', updateDateRange);
    fechaFin.addEventListener('input', updateDateRange);
    fechaFin.addEventListener('change', updateDateRange);
    form.addEventListener('change', event => {
        if (event.target.matches('#periodicidad, #mes, #anio, #fecha_inicio, #fecha_fin, #tipo_combustible_id')) {
            mostrarAvisosOpciones = true;
            actualizarAperturas();
            actualizarVehiculosIndividuales();
        }
    });
    form.addEventListener('click', (event) => {
        const button = event.target.closest('button[data-formato]');
        if (button) {
            formatInput.value = button.dataset.formato;
        }
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        mostrarAvisosOpciones = true;
        if (reportType.value === 'apertura' && aperturasActualizadas && aperturaConsumo.options.length === 1) {
            estadoAperturas.hidden = false;
        }
        if (reportType.value === 'apertura' && aperturaConsumo.value && !aperturasActualizadas) {
            showOperationError(estadoAperturas.textContent);
            return;
        }
        if (reportType.value === 'individual' && (!vehiculosDisponibles || !vehiculoIndividual.value)) {
            showOperationError(vehiculosDisponibles ? 'Selecciona un vehículo para generar el reporte individual.' : estadoVehiculos.textContent);
            return;
        }
        const submitButton = event.submitter || form.querySelector('button[data-formato="html"]');
        const format = submitButton?.dataset.formato || formatInput.value;
        const operationKey = format;

        if (activeOperations.has(operationKey)) {
            if (format === 'html') consultaHtmlPendiente = true;
            return;
        }

        activeOperations.add(operationKey);
        formatInput.value = format;
        setButtonProcessing(submitButton, true);

        statusMessage.hidden = false;
        statusMessage.className = 'alert alert-info';
        statusMessage.textContent = format === 'html'
            ? 'Generando reporte…'
            : `Abriendo ${submitButton?.getAttribute('aria-label') || submitButton?.textContent.trim() || 'el reporte'}…`;

        try {
            const parameters = new URLSearchParams(new FormData(form));
            if (format !== 'html') {
                const textFields = {textoInformeInput: 'texto_informe', notaReporteInput: 'nota_reporte', cierreReporteInput: 'cierre_reporte', textoSuperior: 'texto_superior', textoInferior: 'texto_inferior', textoReporte: 'texto_superior', textoFinal: 'texto_inferior'};
                Object.entries(textFields).forEach(([id, name]) => {
                    const field = resultContainer.querySelector('#' + id);
                    if (field) parameters.set(name, field.value);
                });
            }
            if (periodicity.value === 'mensual') {
                const year = Number(yearInput.value);
                const month = Number(monthInput.value);
                if (!year || !month) {
                    throw new Error('Seleccione el mes y año del reporte.');
                }
                const lastDay = new Date(year, month, 0).getDate();
                parameters.set('fecha_inicio', `${year}-${String(month).padStart(2, '0')}-01`);
                parameters.set('fecha_fin', `${year}-${String(month).padStart(2, '0')}-${String(lastDay).padStart(2, '0')}`);
            } else if (periodicity.value === 'anual') {
                if (!yearInput.value) {
                    throw new Error('Seleccione el año del reporte.');
                }
                parameters.set('fecha_inicio', `${yearInput.value}-01-01`);
                parameters.set('fecha_fin', `${yearInput.value}-12-31`);
            }
            const url = new URL(form.action, window.location.href);
            url.search = parameters.toString();

            if (format !== 'html') {
                const reportWindow = window.open(url.href, '_blank');
                if (!reportWindow) {
                    throw new Error('El navegador bloqueó la nueva ventana. Permita ventanas emergentes para abrir el reporte.');
                }
                reportWindow.opener = null;
                statusMessage.hidden = true;
                return;
            }

            const requestNumber = ++latestReportRequest;
            const response = await fetch(url.href, {
                headers: {
                    'Accept': 'application/json, text/html',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (!response.ok) {
                let message = `No se pudo consultar el reporte (HTTP ${response.status}).`;
                const errorText = await response.text();
                if (errorText) {
                    try {
                        const error = JSON.parse(errorText);
                        message = error.errors
                            ? Object.values(error.errors).flat().join(' ')
                            : error.message || message;
                    } catch {
                        message = errorText;
                    }
                }
                throw new Error(message);
            }

            const responseData = await response.json();
            if (requestNumber !== latestReportRequest) return;
            const parsed = new DOMParser().parseFromString(responseData.reportHtml, 'text/html');
            const reportFragment = parsed.querySelector('.report-result-fragment');

            if (!reportFragment) {
                throw new Error('La respuesta no contiene el resultado del reporte.');
            }

            reportFragment.querySelectorAll('form').forEach((reportForm) => {
                const filterCard = reportForm.closest('.card');
                if (filterCard) {
                    filterCard.remove();
                } else {
                    reportForm.remove();
                }
            });
            reportFragment.querySelectorAll('.no-print:has(a[href*="/pdf"], a[href*="/excel"], button[onclick*="print"], button[onclick*="Pdf"], button[id*="imprimir"])')
                .forEach((actions) => actions.remove());

            resultContainer.replaceChildren(reportFragment);
            initializeReport();
            statusMessage.hidden = true;
            statusMessage.textContent = '';
            window.history.replaceState({}, '', url.href);
        } catch (error) {
            showOperationError(error.message || 'No se pudo completar la operación.');
        } finally {
            activeOperations.delete(operationKey);
            setButtonProcessing(submitButton, false);
            if (format === 'html' && consultaHtmlPendiente) {
                consultaHtmlPendiente = false;
                form.requestSubmit(form.querySelector('[data-consulta-html]'));
            }
        }
    });

    window.addEventListener('pageshow', () => {
        activeOperations.clear();
        consultaHtmlPendiente = false;
        buttons.forEach((button) => setButtonProcessing(button, false));
    });
    updateFilters();
});
</script>
@endpush

@push('styles')
<link rel="stylesheet" href="{{ asset('css/sigecom-reportes.css') }}">
@endpush
