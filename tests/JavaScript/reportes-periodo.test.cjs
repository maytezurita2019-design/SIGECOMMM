const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');

const vista = readFileSync(join(__dirname, '../../resources/views/reportes/index.blade.php'), 'utf8');

test('los tres reportes muestran solo los campos correspondientes al período elegido', () => {
    const opcionesGenerales = [{}, {}];
    const controles = {
        reportType: { value: 'vehiculo' },
        periodicity: { value: 'general', querySelectorAll: () => opcionesGenerales },
        monthWrapper: {}, monthInput: {}, yearWrapper: {}, yearInput: {},
        startDateWrapper: {}, endDateWrapper: {}, fechaInicio: {}, fechaFin: {},
        startDateLabel: {}, endDateLabel: {}, abrirCalendarioInicio: {}, abrirCalendarioFin: {},
        updateDateRange() {},
    };
    const etiqueta = {};
    controles.document = { getElementById: id => id === 'etiqueta-periodicidad' ? etiqueta : {} };
    const codigo = vista.slice(vista.indexOf('    function updatePeriodicity()'), vista.indexOf('    function connectCalendar('));
    const actualizar = runInNewContext(codigo + '\nupdatePeriodicity;', controles);

    for (const reporte of ['vehiculo', 'individual', 'apertura']) {
        controles.reportType.value = reporte;
        controles.periodicity.value = 'general';
        actualizar();
        assert.equal(etiqueta.textContent, 'Período de consulta');
        assert.equal(controles.periodicity.value, 'mensual');
        assert.ok(opcionesGenerales.every(opcion => opcion.hidden && opcion.disabled));
        assert.equal(controles.monthWrapper.hidden, false);
        assert.equal(controles.yearWrapper.hidden, false);
        assert.equal(controles.startDateWrapper.hidden, true);

        controles.periodicity.value = 'anual';
        actualizar();
        assert.equal(controles.monthWrapper.hidden, true);
        assert.equal(controles.yearWrapper.hidden, false);
        assert.equal(controles.endDateWrapper.hidden, true);

        controles.periodicity.value = 'personalizado';
        actualizar();
        assert.equal(controles.monthWrapper.hidden, true);
        assert.equal(controles.yearWrapper.hidden, true);
        assert.equal(controles.startDateLabel.textContent, 'Desde');
        assert.equal(controles.endDateLabel.textContent, 'Hasta');
        assert.equal(controles.fechaInicio.required, true);
        assert.equal(controles.fechaFin.required, true);
    }

    controles.reportType.value = 'general';
    controles.periodicity.value = 'diario';
    actualizar();
    assert.equal(etiqueta.textContent, 'Período');
    assert.equal(controles.periodicity.value, 'diario');
    assert.ok(opcionesGenerales.every(opcion => !opcion.hidden && !opcion.disabled));
    assert.equal(controles.startDateLabel.textContent, 'Fecha');
    assert.equal(controles.fechaFin.required, false);
});

test('los selectores cargan opciones al inicio y reservan el aviso vacío para una consulta explícita', async () => {
    const selector = () => ({ value: '', replaceChildren() {}, dispatchEvent() {} });
    const controles = {
        URL, URLSearchParams, AbortController, Event,
        Option: function () {},
        location: { href: 'https://sigecom.test/reportes' },
        form: { action: 'https://sigecom.test/reportes' },
        reportType: { value: 'individual' },
        vehiculoIndividual: selector(), aperturaConsumo: selector(),
        estadoVehiculos: {}, estadoAperturas: {},
        prepararCriteriosOpciones: () => new URLSearchParams({periodicidad: 'mensual', mes: '11', anio: '2026'}),
        fetch: async () => ({ok: true, json: async () => []}),
        solicitudAperturas: null, aperturasActualizadas: false,
        solicitudVehiculos: null, vehiculosDisponibles: false, filtrosVehiculosCargados: '',
        mostrarAvisosOpciones: false,
    };
    const codigo = vista.slice(vista.indexOf('    async function actualizarAperturas()'), vista.indexOf('    function updatePeriodicity()'))
        .replace("@json(route('reportes.vehiculo-individual.opciones'))", "'/reportes/vehiculo-individual/opciones'");
    const acciones = runInNewContext(codigo + '\n({actualizarAperturas, actualizarVehiculosIndividuales});', controles);

    await acciones.actualizarVehiculosIndividuales();
    assert.equal(controles.estadoVehiculos.hidden, true);
    controles.reportType.value = 'apertura';
    await acciones.actualizarAperturas();
    assert.equal(controles.estadoAperturas.hidden, true);

    controles.mostrarAvisosOpciones = true;
    await acciones.actualizarAperturas();
    assert.equal(controles.estadoAperturas.hidden, false);
    controles.reportType.value = 'individual';
    await acciones.actualizarVehiculosIndividuales();
    assert.equal(controles.estadoVehiculos.hidden, false);
});
