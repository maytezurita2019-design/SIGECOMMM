(() => {
    'use strict';
    const source = document.getElementById('sigecom-avisos-contador');
    if (!source || source.dataset.inicializado) return;
    source.dataset.inicializado = 'true';
    let busy = false;
    let pollTimer;
    let failures = 0;
    let signature = '';
    const toggle = document.getElementById('sigecom-avisos-sonido');
    const baseline = document.getElementById('sigecom-avisos-sonoros');
    const seen = new Set(baseline ? JSON.parse(baseline.textContent) : []);
    const pending = new Set();
    const preference = 'sigecom:avisos:sonido:' + toggle?.dataset.usuario;
    const Audio = window.AudioContext || window.webkitAudioContext;
    let audio;
    let toneTimer;
    let toneOutput;
    let enabled = true;
    try { enabled = localStorage.getItem(preference) !== 'off'; } catch (_) {}

    function updateToggle() {
        const active = enabled && audio?.state === 'running';
        toggle.textContent = active ? 'Silenciar sonido' : 'Activar sonido';
        toggle.setAttribute('aria-pressed', String(Boolean(active)));
    }

    async function unlock() {
        if (!enabled || !Audio) return;
        try {
            if (!audio) {
                audio = new Audio();
                audio.addEventListener('statechange', () => {
                    updateToggle();
                    playPending();
                });
            }
            if (audio.state !== 'running') await audio.resume();
        } catch (_) {}
        updateToggle();
        playPending();
    }

    if (toggle && Audio) {
        toggle.classList.remove('d-none');
        updateToggle();
        toggle.addEventListener('click', event => {
            if (!event.isTrusted) return;
            enabled = !(enabled && audio?.state === 'running');
            if (!enabled) {
                pending.clear();
                clearTimeout(toneTimer);
                toneTimer = undefined;
                toneOutput?.disconnect();
                toneOutput = undefined;
            }
            try { localStorage.setItem(preference, enabled ? 'on' : 'off'); } catch (_) {}
            updateToggle();
            unlock();
        });
        const onInteraction = event => {
            if (event.isTrusted && !toggle.contains(event.target) && audio?.state !== 'running') unlock();
        };
        document.addEventListener('click', onInteraction);
        document.addEventListener('keydown', onInteraction);
    }

    function soundForNew(ids) {
        const current = new Set(ids);
        for (const id of pending) {
            if (!current.has(id)) pending.delete(id);
        }
        for (const id of ids) {
            if (!seen.has(id) && enabled) pending.add(id);
            seen.add(id);
        }
        playPending();
    }

    function playPending() {
        if (!enabled || audio?.state !== 'running' || toneTimer !== undefined || !pending.size) return;
        pending.clear();
        toneOutput = audio.createGain();
        toneOutput.connect(audio.destination);
        playTone(audio.currentTime);
        toneTimer = setTimeout(() => {
            toneOutput.disconnect();
            toneOutput = undefined;
            toneTimer = undefined;
            playPending();
        }, 2000);
    }

    function playTone(start) {
        for (const [frequency, offset] of [[523.25, 0], [659.25, 0.45], [783.99, 0.9]]) {
            const tone = audio.createOscillator();
            const gain = audio.createGain();
            const time = start + offset;
            tone.frequency.value = frequency;
            gain.gain.setValueAtTime(0.001, time);
            gain.gain.exponentialRampToValueAtTime(0.32, time + 0.04);
            gain.gain.exponentialRampToValueAtTime(0.001, time + 1.05);
            tone.connect(gain);
            gain.connect(toneOutput);
            tone.start(time);
            tone.stop(time + 1.05);
        }
    }
    function recent(avisos) {
        const list = document.getElementById('sigecom-avisos-recientes');
        if (!list) return;
        const next = JSON.stringify(avisos);
        if (signature === next) return;
        signature = next;
        const fragment = document.createDocumentFragment();
        for (const n of avisos.slice(0,5)) {
            const form = document.createElement('form'); form.method='POST'; form.action=n.abrir; form.className='sigecom-aviso border-bottom'; form.dataset.skipSubmitProcessing='true';
            const token=document.createElement('input'); token.type='hidden';token.name='_token';token.value=source.dataset.csrf;
            const button=document.createElement('button');button.type='submit';button.className='btn btn-link sigecom-aviso-boton';
            const title=document.createElement('strong');title.textContent=n.titulo;
            if (n.categoria === 'kilometraje') title.classList.add('text-warning-emphasis');
            if (n.categoria === 'pendiente') title.classList.add('text-success');
            const state=document.createElement('small');state.textContent=n.fecha+' · Abrir';
            button.append(title);
            if (n.mensaje) {
                const message = document.createElement('span');
                message.className = 'small';
                message.textContent = n.mensaje;
                button.append(message);
            }
            button.append(state);form.append(token,button);fragment.append(form);
        }
        if (!avisos.length) {const empty=document.createElement('p');empty.textContent='Sin avisos pendientes.';empty.className='small text-muted mb-0';fragment.append(empty);}
        list.replaceChildren(fragment);
    }
    async function refresh() {
        if (busy || document.hidden || window.navigator?.onLine === false) return;
        clearTimeout(pollTimer);
        busy = true;
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 8000);
        try {
            const r = await fetch(source.dataset.url,{headers:{Accept:'application/json'},credentials:'same-origin',cache:'no-store',signal:controller.signal});
            if (!r.ok) throw new Error('Notificaciones no disponibles');
            const data = await r.json(); source.textContent = data.no_leidas;
            recent(data.avisos);
            soundForNew(data.avisos_sonoros || []);
            source.setAttribute('aria-label',data.no_leidas+' avisos vigentes sin leer');
            failures = 0;
            source.title = 'Avisos actualizados automáticamente';
        } catch (_) {
            failures++;
            source.title = 'Conexión de avisos interrumpida. Se reintentará automáticamente';
        } finally {
            clearTimeout(timeout);
            busy = false;
            if (!document.hidden && window.navigator?.onLine !== false) {
                pollTimer = setTimeout(refresh, failures ? Math.min(30000, 2000 * 2 ** failures) : 2000);
            }
        }
    }
    window.addEventListener('online', refresh);
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) clearTimeout(pollTimer);
        else refresh();
    });
    const panel=document.getElementById('sigecom-campana');
    document.addEventListener('click',event=>{if(panel?.open&&!panel.contains(event.target))panel.open=false;});
    document.addEventListener('keydown',event=>{if(event.key==='Escape'&&panel)panel.open=false;});
    refresh();
})();
