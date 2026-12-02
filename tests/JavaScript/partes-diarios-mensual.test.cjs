const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { join } = require('node:path');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');

test('Consultar y Limpiar advierten si hay cambios pendientes y permiten cancelar sin descartarlos', () => {
    const script = readFileSync(join(__dirname, '../../public/js/partes-diarios-mensual.js'), 'utf8');
    const selector = { value: '', dataset: { estado: 'PENDIENTE' }, selectedOptions: [{ text: 'PENDIENTE' }] };
    const guardar = {};
    const eventos = {};
    const consulta = {};
    const limpiar = {};
    const elementos = {
        'partes-consulta': { addEventListener: (tipo, fn) => { consulta[tipo] = fn; } },
        'partes-limpiar': { addEventListener: (tipo, fn) => { limpiar[tipo] = fn; } },
        'partes-mensuales': {
            dataset: { mes: 'noviembre' },
            querySelectorAll: () => [selector],
            addEventListener: (tipo, fn) => { eventos[tipo] = fn; },
        },
        'partes-guardar': guardar,
        'partes-confirmacion': {},
        'partes-confirmacion-mes': {},
        'partes-confirmar': { addEventListener() {} },
    };
    let avisos = 0;
    let respuesta = false;
    runInNewContext(script, {
        document: { getElementById: id => elementos[id] },
        window: { confirm() { avisos++; return respuesta; } },
    });

    const ejecutar = accion => {
        const evento = { cancelado: false, preventDefault() { this.cancelado = true; } };
        accion(evento);
        return evento.cancelado;
    };

    assert.equal(ejecutar(consulta.submit), false);
    assert.equal(ejecutar(limpiar.click), false);
    assert.equal(avisos, 0);
    selector.value = '1';
    selector.selectedOptions[0].text = 'SÍ';
    eventos.change();
    assert.equal(guardar.disabled, false);
    assert.equal(ejecutar(consulta.submit), true);
    assert.equal(ejecutar(limpiar.click), true);
    assert.equal(selector.value, '1');
    assert.equal(guardar.disabled, false);
    respuesta = true;
    assert.equal(ejecutar(consulta.submit), false);
    assert.equal(ejecutar(limpiar.click), false);
    assert.equal(avisos, 4);
    assert.deepEqual(Object.keys(consulta), ['submit']);
});
