const { test } = require('node:test');
const assert = require('node:assert/strict');
const { readFileSync } = require('node:fs');
const { runInNewContext } = require('node:vm');

const script = readFileSync(require.resolve('../../public/js/notificaciones.js'), 'utf8');

function campana(idsIniciales, storage = new Map()) {
    let ids = idsIniciales;
    let tonos = 0;
    let nextTimer = 0;
    let requests = 0;
    let rejectFetch = false;
    const timers = new Map();
    const windowListeners = {};
    const navigator = { onLine: true };
    const counter = { dataset: {}, setAttribute() {} };
    const toggle = {
        dataset: { usuario: '2' },
        classList: { remove() {} },
        setAttribute() {},
        contains: () => false,
        addEventListener(_, listener) { this.click = () => listener({ isTrusted: true }); },
    };
    class AudioContext {
        state = 'suspended';
        currentTime = 0;
        addEventListener() {}
        async resume() { this.state = 'running'; }
        createOscillator() {
            return { frequency: {}, connect() {}, start() { tonos++; }, stop() {} };
        }
        createGain() {
            return { gain: { setValueAtTime() {}, exponentialRampToValueAtTime() {} }, connect() {}, disconnect() {} };
        }
    }
    const listeners = {};
    runInNewContext(script, {
        AbortController,
        window: { AudioContext, navigator, addEventListener: (event, listener) => { windowListeners[event] = listener; } },
        document: {
            getElementById: id => ({
                'sigecom-avisos-contador': counter,
                'sigecom-avisos-sonido': toggle,
                'sigecom-avisos-sonoros': { textContent: JSON.stringify(idsIniciales) },
            })[id],
            addEventListener: (event, listener) => { (listeners[event] ??= []).push(listener); },
        },
        localStorage: { getItem: key => storage.get(key), setItem: (key, value) => storage.set(key, value) },
        fetch: async () => {
            requests++;
            if (rejectFetch) throw new Error('sin conexión');
            return { ok: true, json: async () => ({ no_leidas: ids.length, avisos_sonoros: ids, avisos: [] }) };
        },
        setTimeout: (callback, delay) => {
            const id = ++nextTimer;
            timers.set(id, { callback, delay });
            return id;
        },
        clearTimeout: id => timers.delete(id),
    });
    async function tick(name) {
        const [id, timer] = [...timers].find(([, timer]) => timer.callback.name === name);
        timers.delete(id);
        await timer.callback();
    }
    return {
        counter,
        toggle,
        interact: () => listeners.click.forEach(listener => listener({ isTrusted: true })),
        tones: () => tonos,
        requests: () => requests,
        pollDelay: () => [...timers.values()].find(timer => timer.callback.name === 'refresh')?.delay,
        offline: () => { navigator.onLine = false; },
        online: () => { navigator.onLine = true; return windowListeners.online(); },
        rejectFetch: value => { rejectFetch = value; },
        finishTone: () => tick(''),
        async receive(received) {
            ids = received;
            await tick('refresh');
        },
    };
}

test('encola avisos nuevos hasta activar audio, sin repetirlos ni sonar al recargar', async () => {
    const storage = new Map();
    const page = campana(['antiguo'], storage);
    await new Promise(setImmediate);
    await page.receive(['antiguo', 'antes-de-interactuar']);
    assert.equal(page.tones(), 0);

    page.interact();
    await page.receive(['antiguo', 'antes-de-interactuar']);
    assert.equal(page.tones(), 3);
    await page.receive(['nuevo', 'antiguo', 'antes-de-interactuar']);
    assert.equal(page.counter.textContent, 3);
    assert.equal(page.tones(), 3);
    await page.finishTone();
    assert.equal(page.tones(), 6);
    await page.receive(['nuevo', 'antiguo']);
    assert.equal(page.counter.textContent, 2);
    assert.equal(page.tones(), 6);

    page.toggle.click();
    await page.receive(['silenciado']);
    assert.equal(page.tones(), 6);
    const reload = campana(['silenciado'], storage);
    await new Promise(setImmediate);
    reload.interact();
    await reload.receive(['silenciado', 'silencio-persistido']);
    assert.equal(reload.tones(), 0);
    reload.toggle.click();
    await reload.receive(['silenciado', 'silencio-persistido']);
    assert.equal(reload.tones(), 0);
    await reload.receive(['posterior']);
    assert.equal(reload.tones(), 3);
});

test('varios avisos en la misma consulta generan un solo timbre', async () => {
    const page = campana(['antiguo']);
    await new Promise(setImmediate);
    page.interact();
    await page.receive(['antiguo', 'nuevo-1', 'nuevo-2']);
    assert.equal(page.tones(), 3);
    await page.finishTone();
    await page.receive(['antiguo', 'nuevo-1', 'nuevo-2']);
    assert.equal(page.tones(), 3);
});

test('consulta cada dos segundos y se recupera tras fallos y desconexión', async () => {
    const page = campana([]);
    await new Promise(setImmediate);
    assert.equal(page.requests(), 1);
    assert.equal(page.pollDelay(), 2000);
    page.rejectFetch(true);
    await page.receive(['nuevo']);
    assert.equal(page.requests(), 2);
    assert.equal(page.pollDelay(), 4000);
    page.offline();
    await page.receive(['nuevo']);
    assert.equal(page.requests(), 2);
    assert.equal(page.pollDelay(), undefined);
    page.rejectFetch(false);
    await Promise.all([page.online(), page.online()]);
    assert.equal(page.requests(), 3);
    assert.equal(page.counter.textContent, 1);
    assert.equal(page.pollDelay(), 2000);
});
