const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

test('Mostrar conserva la búsqueda aplicada y vuelve a la primera página', () => {
    const script = fs.readFileSync(path.join(__dirname, '../../public/js/solicitudes-gams.js'), 'utf8');
    const select = {
        value: '30',
        form: { requestSubmit: () => assert.fail('Mostrar no debe enviar los filtros en edición') },
        addEventListener: (tipo, fn) => { if (tipo === 'change') select.cambiar = fn; },
    };
    const location = {
        href: 'http://sigecom.test/solicitudes-vales?estado=PENDIENTE&conductor_id=6&desde=2026-11-01&hasta=2026-11-30&page=2',
        assign: destino => { location.destino = destino; },
    };
    vm.runInNewContext(script, {
        URL,
        window: { location },
        document: {
            querySelectorAll: () => [],
            getElementById: id => id === 'f-por-pagina' ? select : null,
        },
    });

    select.cambiar();
    assert.deepEqual(Object.fromEntries(location.destino.searchParams), {
        estado: 'PENDIENTE', conductor_id: '6', desde: '2026-11-01', hasta: '2026-11-30', por_pagina: '30',
    });
});
