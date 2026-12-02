const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const script = fs.readFileSync(path.join(__dirname, '../../public/js/calendario-filtros.js'), 'utf8');
const actualizacionScript = fs.readFileSync(path.join(__dirname, '../../public/js/entregas-policia.js'), 'utf8');

test('el calendario filtra por mes o gestión completa', () => {
    const campo = value => ({
        get value() { return value; },
        set value(nuevo) { value = String(nuevo); },
    });
    const mes = campo('');
    const anio = Object.assign(campo(''), {disabled: true});
    const cantidad = campo('10');
    const cantidadVisible = campo('10 registros');
    const mesVisible = {};
    const gestionVisible = {textContent: '2026'};
    const noviembre = {dataset: {mes: '11'}, title: 'Noviembre', setAttribute() {}};
    const todo = {dataset: {mes: 'todo'}, textContent: 'Todo el año', setAttribute() {}};
    const eventos = {};
    const eventosCalendario = {};
    const periodosElegidos = [];
    const envios = [];
    let pendiente;

    const calendario = {
        open: true,
        dataset: {anioActual: '2026', anioMinimo: '1900', anioMaximo: '2200'},
        querySelector: selector => ({
            '[data-gestion-calendario]': gestionVisible,
            '[data-mes="11"]': noviembre, '[data-mes="todo"]': todo,
        })[selector],
        querySelectorAll: () => [noviembre, todo],
        hasAttribute: () => false,
        addEventListener: (evento, fn) => { eventosCalendario[evento] = fn; },
        dispatchEvent: evento => { periodosElegidos.push(evento.type); },
    };
    const formulario = {
        elements: {mes, anio, por_pagina: cantidad},
        dataset: {cantidades: '10,30'},
        hasAttribute: () => false,
        querySelector: selector => ({
            '#ep-cantidad': cantidadVisible, '#ep-mes-valor': mesVisible, '.ep-calendario': calendario,
        })[selector],
        addEventListener: (evento, fn) => { eventos[evento] = fn; },
        requestSubmit: () => envios.push([mes.value, anio.value, cantidad.value]),
    };
    vm.runInNewContext(script, {
        Event,
        document: {querySelector: () => formulario, addEventListener() {}},
        setTimeout: fn => { pendiente = fn; },
        clearTimeout: () => { pendiente = undefined; },
    });

    const pulsar = dataset => eventos.click({target: {closest: () => ({dataset})}});
    const enviar = () => pendiente();

    pulsar({mes: '11'});
    enviar();
    assert.equal(mesVisible.textContent, 'Noviembre 2026');
    assert.equal(anio.disabled, false);
    assert.deepEqual(periodosElegidos, ['periodo-mes-elegido']);
    pulsar({control: 'ep-cantidad', paso: '1'});
    enviar();
    assert.equal(cantidadVisible.value, '30 registros');
    calendario.open = true;
    eventosCalendario.toggle();
    pulsar({anioCalendario: '1'});
    pulsar({mes: '11'});
    enviar();
    assert.equal(mesVisible.textContent, 'Noviembre 2027');
    calendario.open = true;
    eventosCalendario.toggle();
    pulsar({anioCalendario: '-1'});
    pulsar({mes: '11'});
    enviar();
    pulsar({control: 'ep-cantidad', paso: '-1'});
    enviar();
    assert.equal(cantidadVisible.value, '10 registros');
    pulsar({control: 'ep-cantidad', paso: '-1'});
    assert.equal(cantidad.value, '10');

    calendario.open = true;
    eventosCalendario.toggle();
    pulsar({anioCalendario: '-1'});
    assert.equal(anio.value, '2026');
    pulsar({mes: 'todo'});
    enviar();
    assert.equal(mesVisible.textContent, 'Todo el año 2025');
    assert.deepEqual(envios, [
        ['11', '2026', '10'], ['11', '2026', '30'], ['11', '2027', '30'],
        ['11', '2026', '30'], ['11', '2026', '10'], ['todo', '2025', '10'],
    ]);
});

test('la actualización automática conserva la página y actualiza sin anunciar la hora', async () => {
    const filas = {};
    const paginacion = {};
    const aviso = {hidden: true, textContent: ''};
    const pantalla = {
        querySelector: selector => ({
            '[data-live-rows]': filas, '[data-live-pagination]': paginacion, '[data-update-status]': aviso,
        })[selector],
    };
    const url = 'https://sigecom.test/entregas-policia?mes=11&anio=2026&por_pagina=10&page=2';
    let actualizar;
    vm.runInNewContext(actualizacionScript, {
        document: {querySelector: () => pantalla, hidden: false, addEventListener() {}},
        window: {location: {href: url}},
        setInterval: (fn, intervalo) => {
            assert.equal(intervalo, 10000);
            actualizar = fn;
        },
        fetch: async destino => {
            assert.equal(destino, url);
            return {ok: true, status: 200, json: async () => ({tabla: '<tr></tr>', paginacion: '<nav></nav>'})};
        },
    });
    await actualizar();
    assert.equal(filas.innerHTML, '<tr></tr>');
    assert.equal(paginacion.innerHTML, '<nav></nav>');
    assert.equal(aviso.hidden, true);
    assert.equal(aviso.textContent, '');
});
