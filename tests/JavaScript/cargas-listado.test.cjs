const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const script = fs.readFileSync(path.join(__dirname, '../../public/js/cargas-listado.js'), 'utf8');
const filtrosScript = fs.readFileSync(path.join(__dirname, '../../public/js/filtros-listados.js'), 'utf8');

test('los formularios de carga avisan por capacidad sin impedir el envío', () => {
    const codigo = fs.readFileSync(path.join(__dirname, '../../public/js/reporte-carga.js'), 'utf8');
    const formularios = ['60.00', '60.00', ''].map(capacidadTanque => ({
        dataset: { capacidadTanque },
        elements: {
            cantidad_litros: {
                value: '',
                insertAdjacentElement(_, aviso) { this.aviso = aviso; },
                addEventListener(_, actualizar) { this.actualizar = actualizar; },
            },
        },
    }));
    vm.runInNewContext(codigo, {
        document: {
            querySelectorAll: () => formularios,
            createElement: () => ({ setAttribute() {} }),
            getElementById: () => null,
        },
    });
    for (const formulario of formularios.slice(0, 2)) {
        const campo = formulario.elements.cantidad_litros;
        for (const valor of ['50', '60', '75', '60']) {
            campo.value = valor;
            campo.actualizar();
            assert.equal(campo.aviso.hidden, valor !== '75');
            assert.equal(campo.value, valor);
            if (valor === '75') assert.match(campo.aviso.textContent, /75 litros.*60 litros/);
        }
    }
    const sinCapacidad = formularios[2].elements.cantidad_litros;
    sinCapacidad.value = '75';
    sinCapacidad.actualizar();
    assert.match(sinCapacidad.aviso.textContent, /No hay una capacidad/);
});

test('el calendario prepara un rango, un día o todo el año sin enviar el formulario', () => {
    const codigo = fs.readFileSync(path.join(__dirname, '../../public/js/cargas-periodo.js'), 'utf8');
    const elements = Object.fromEntries(
        ['fecha_desde', 'fecha_hasta', 'mes', 'anio'].map(nombre => [nombre, { value: '' }]),
    );
    const campo = { form: { elements, querySelector: () => ({ addEventListener() {}, focus() {} }) } };
    const boton = { setAttribute() {}, addEventListener(_, fn) { this.elegir = fn; } };
    let seleccion;
    const calendario = {
        currentYear: 2026,
        calendarContainer: { classList: { add() {} }, append() {} },
        setDate(fechas) { seleccion = Array.from(fechas); },
        close() { opciones.onClose([], '', this); },
    };
    let opciones;
    const flatpickr = (_, config) => { opciones = config; return calendario; };
    flatpickr.formatDate = fecha => fecha;

    vm.runInNewContext(codigo, {
        window: { flatpickr },
        document: { getElementById: () => campo, createElement: () => boton },
    });
    assert.equal(opciones.locale.firstDayOfWeek, 1);
    assert.equal(opciones.dateFormat, 'd/m/Y');
    assert.equal(opciones.mode, 'range');
    const elegir = (...fechas) => opciones.onChange(fechas, '', calendario);
    elegir('2026-01-02');
    assert.equal(elements.fecha_desde.value, '');
    elegir('2026-01-01', '2026-01-02');
    assert.deepEqual(seleccion, ['2026-01-02']);
    elegir('2026-01-02', '2026-01-10');
    assert.equal(campo.value, '02/01/2026 - 10/01/2026');
    assert.deepEqual([elements.fecha_desde.value, elements.fecha_hasta.value], ['2026-01-02', '2026-01-10']);
    elegir('2026-06-13');
    elegir('2026-06-13', '2026-06-13');
    assert.deepEqual([elements.fecha_desde.value, elements.fecha_hasta.value], ['2026-06-13', '2026-06-13']);
    elegir('2026-07-21');
    calendario.close();
    assert.equal(campo.value, '13/06/2026 - 13/06/2026');
    assert.deepEqual(seleccion, ['2026-06-13', '2026-06-13']);
    for (const anio of [2026, 2027]) {
        calendario.currentYear = anio;
        boton.elegir();
        assert.equal(campo.value, `Todo el año ${anio}`);
        assert.deepEqual([elements.fecha_desde.value, elements.fecha_hasta.value], [`${anio}-01-01`, `${anio}-12-31`]);
    }
});

test('Mostrar vuelve a la primera página con los filtros de la URL aplicada', () => {
    const codigo = fs.readFileSync(path.join(__dirname, '../../public/js/auditoria-cantidad.js'), 'utf8');
    const cantidad = new EventTarget();
    Object.assign(cantidad, { value: '10', min: '10', max: '30' });
    const botones = ['min', 'max'].map(extremo => {
        const boton = new EventTarget();
        boton.dataset = { cantidad: extremo };
        return boton;
    });
    const control = { querySelector: () => cantidad, querySelectorAll: () => botones };
    const destinos = [];
    const document = {
        addEventListener: (_, fn) => fn(),
        getElementById: () => cantidad,
        querySelector: () => control,
        querySelectorAll: () => [],
    };
    const location = {
        href: 'https://sigecom.test/cargas-conductores?buscar=ABC&conductor_id=8&estado=VERIFICADO&fecha_desde=2026-01-02&fecha_hasta=2026-01-10&page=2',
        assign: url => destinos.push(new URL(url)),
    };
    const entorno = { document, window: { location }, URL, Event };
    vm.runInNewContext(script, entorno);
    vm.runInNewContext(codigo, entorno);

    for (const boton of [botones[0], botones[1], botones[1], botones[0]]) {
        boton.dispatchEvent(new Event('click'));
    }

    assert.deepEqual(destinos.map(url => Object.fromEntries(url.searchParams)), ['30', '10'].map(por_pagina => ({
        buscar: 'ABC', conductor_id: '8', estado: 'VERIFICADO',
        fecha_desde: '2026-01-02', fecha_hasta: '2026-01-10', por_pagina,
    })));
});

test('cambiar Mostrar o Gestión envía el formulario con el resto de los filtros', () => {
    const eventos = {};
    const eventosAnio = {};
    const envios = [];
    const formulario = {
        matches: selector => selector === '[data-filtros-automaticos]',
        querySelector: () => null,
        requestSubmit: () => envios.push({ anio: anio.value, por_pagina: mostrar.value, mes: '11' }),
    };
    const anio = { value: '2026', form: formulario, addEventListener: (tipo, fn) => { eventosAnio[tipo] = fn; } };
    const mostrar = { value: '10', form: formulario, matches: selector => selector.startsWith('select') };
    const document = {
        querySelectorAll: () => [anio],
        addEventListener: (tipo, fn) => { eventos[tipo] = fn; },
    };
    let pendiente;
    vm.runInNewContext(filtrosScript, {
        document, clearTimeout: () => {}, setTimeout: fn => { pendiente = fn; return 1; },
    });
    eventos.DOMContentLoaded();
    anio.value = '2027';
    eventosAnio.input();
    pendiente();
    mostrar.value = '30';
    eventos.change({ target: mostrar });
    assert.deepEqual(envios, [
        { anio: '2027', por_pagina: '10', mes: '11' },
        { anio: '2027', por_pagina: '30', mes: '11' },
    ]);
    for (const tipo of ['keydown', 'beforeinput', 'paste', 'drop']) {
        let bloqueado = false;
        eventosAnio[tipo]({ key: '9', preventDefault: () => { bloqueado = true; } });
        assert.equal(bloqueado, true);
    }
});
