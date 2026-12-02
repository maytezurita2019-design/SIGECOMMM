(() => {
    const pantalla = document.querySelector('[data-entregas-live]');
    if (!pantalla) return;

    const filas = pantalla.querySelector('[data-live-rows]');
    const paginacion = pantalla.querySelector('[data-live-pagination]');
    const aviso = pantalla.querySelector('[data-update-status]');
    let consultando = false;
    let sinAutorizacion = false;

    async function actualizar() {
        if (consultando || sinAutorizacion || document.hidden) return;
        consultando = true;
        try {
            const respuesta = await fetch(window.location.href, {
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            sinAutorizacion = respuesta.status === 401 || respuesta.status === 403;
            if (!respuesta.ok) throw new Error('No se pudo actualizar el listado.');
            const datos = await respuesta.json();
            filas.innerHTML = datos.tabla;
            paginacion.innerHTML = datos.paginacion;
            aviso.hidden = true;
            aviso.textContent = '';
        } catch {
            aviso.hidden = false;
            aviso.textContent = sinAutorizacion
                ? 'Sesión finalizada o sin autorización.'
                : 'No se pudo actualizar; se reintentará.';
        } finally {
            consultando = false;
        }
    }

    setInterval(actualizar, 10000);
    document.addEventListener('visibilitychange', actualizar);
})();
