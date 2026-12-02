const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');
const { test } = require('node:test');
const { runInNewContext } = require('node:vm');

const layout = readFileSync(resolve(__dirname, '../../resources/views/layouts/adminlte.blade.php'), 'utf8');
const script = [...layout.matchAll(/<script>([\s\S]*?)<\/script>/g)]
    .find(([, contenido]) => contenido.includes('data-estado-actual'))[1];

function prepararFormulario({ estado, confirmacion, respuestas }) {
    const button = { innerHTML: 'Guardar', dataset: {}, disabled: false };
    const mensajes = [];
    let enviar;
    const form = {
        dataset: { confirmacion },
        checkValidity: () => true,
        querySelector: () => estado,
        closest: () => null,
        querySelectorAll: () => [button],
        addEventListener: (_nombre, callback) => { enviar = callback; },
    };
    runInNewContext(script, {
        document: {
            querySelectorAll: selector => selector === 'form' ? [form] : [],
            addEventListener: (_nombre, callback) => callback(),
        },
        window: {
            confirm(mensaje) {
                mensajes.push(mensaje);
                return respuestas.shift();
            },
        },
    });

    function submit(defaultPrevented = false) {
        const event = { defaultPrevented, preventDefault() { this.defaultPrevented = true; } };
        enviar(event);
        return event.defaultPrevented;
    }

    return { button, mensajes, submit };
}

test('cancelar una desactivación permite confirmar de nuevo', () => {
    const formulario = prepararFormulario({
        estado: { value: '0', dataset: { estadoActual: '1' } },
        respuestas: [false, true],
    });
    assert.equal(formulario.submit(), true);
    assert.equal(formulario.button.disabled, false);
    assert.equal(formulario.button.innerHTML, 'Guardar');
    assert.equal(formulario.submit(), false);
    assert.equal(formulario.button.disabled, true);
    assert.deepEqual(formulario.mensajes, ['¿Desea desactivar este registro?', '¿Desea desactivar este registro?']);
});

test('la acción directa de activar solicita confirmación una sola vez', () => {
    const formulario = prepararFormulario({
        confirmacion: '¿Activar este precio?',
        respuestas: [true],
    });
    assert.equal(formulario.submit(), false);
    assert.deepEqual(formulario.mensajes, ['¿Activar este precio?']);
});

test('un cambio cancelado previamente conserva el botón disponible', () => {
    const formulario = prepararFormulario({ respuestas: [] });
    assert.equal(formulario.submit(true), true);
    assert.equal(formulario.button.disabled, false);
    assert.deepEqual(formulario.mensajes, []);
});
