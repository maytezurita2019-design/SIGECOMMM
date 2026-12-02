const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

test('el calendario solo confirma rangos completos, permite un día y se puede limpiar', () => {
    const script = fs.readFileSync(path.join(__dirname, '../../public/js/auditoria-rango.js'), 'utf8');
    const desde = {value: '', max: '2026-12-01'};
    const hasta = {value: ''};
    const campo = {value: '', focus() {}};
    const limpiar = {addEventListener: (_, fn) => { limpiar.click = fn; }};
    const elementos = {
        '#fecha_desde': desde, '#fecha_hasta': hasta, '#audit-rango-fechas': campo,
        '[data-rango-limpiar]': limpiar, '#audit-rango-indicacion': {},
        '[data-rango-respaldo]': {}, '[data-rango-control]': {},
        '[data-rango-abrir]': {addEventListener() {}},
    };
    const calendario = {
        currentYear: 2026,
        calendarContainer: {classList: {add() {}}, append(boton) { calendario.botonAnual = boton; }},
        formatDate: (fecha, formato) => formato === 'Y-m-d' ? fecha : fecha.split('-').reverse().join('/'),
        redraw() {},
        setDate(fechas, notificar) {
            calendario.restauradas = Array.from(fechas);
            if (notificar) opciones.onChange(fechas, '', calendario);
        },
        close() {},
        clear() { opciones.onChange([], '', calendario); },
    };
    let opciones;
    const flatpickr = (_, config) => { opciones = config; return calendario; };
    flatpickr.parseDate = fecha => fecha;
    flatpickr.formatDate = fecha => fecha.slice(0, 10);
    vm.runInNewContext(script, {
        window: {flatpickr},
        document: {
            querySelector: () => ({querySelector: selector => elementos[selector]}),
            createElement: () => ({addEventListener(tipo, fn) { this[tipo] = fn; }}),
        },
    });

    assert.equal(opciones.mode, 'range');
    assert.equal(opciones.minDate, undefined);
    assert.equal(opciones.maxDate, undefined);
    assert.equal(campo.value, '');
    const seleccionar = (...fechas) => opciones.onChange(fechas, '', calendario);
    for (const fecha of ['2026-11-01', '2026-12-01', '2027-01-01']) {
        assert.equal(opciones.disable[0](fecha), false);
    }
    seleccionar('2026-11-01T12:00:00');
    assert.equal(desde.value, '');
    assert.equal(opciones.disable[0]('2026-10-31'), true);
    assert.equal(opciones.disable[0]('2026-11-01'), false);
    assert.equal(opciones.disable[0]('2027-01-01'), false);
    seleccionar('2026-11-01', '2026-11-30');
    assert.equal(campo.value, '01/11/2026 - 30/11/2026');
    assert.equal(hasta.value, '2026-11-30');
    seleccionar('2026-11-10');
    opciones.onClose(['2026-11-10'], '', calendario);
    assert.deepEqual(calendario.restauradas, ['2026-11-01', '2026-11-30']);

    seleccionar('2026-11-15');
    seleccionar('2026-11-15', '2026-11-15');
    assert.equal(campo.value, '15/11/2026 - 15/11/2026');
    assert.equal(desde.value, hasta.value);
    limpiar.click();
    assert.deepEqual([campo.value, desde.value, hasta.value], ['', '', '']);

    assert.equal(calendario.botonAnual.textContent, 'Todo el año');
    calendario.botonAnual.click();
    assert.deepEqual([campo.value, desde.value, hasta.value], ['Todo el año 2026', '2026-01-01', '2026-12-31']);
    seleccionar('2026-12-20');
    calendario.currentYear = 2027;
    calendario.botonAnual.click();
    assert.deepEqual([campo.value, desde.value, hasta.value], ['Todo el año 2027', '2027-01-01', '2027-12-31']);
    assert.equal(opciones.disable[0]('2026-01-01'), false);
    limpiar.click();
    assert.deepEqual([campo.value, desde.value, hasta.value], ['', '', '']);
});
