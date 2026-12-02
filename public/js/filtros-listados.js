document.addEventListener('DOMContentLoaded', () => {
    const consultasPendientes = new WeakMap();

    function actualizar(formulario, demora = 0) {
        clearTimeout(consultasPendientes.get(formulario));
        if (formulario.matches('[data-consulta-manual]')) return;
        const consultar = () => {
            consultasPendientes.delete(formulario);
            if (formulario.matches('[data-consulta-manual]')) return;
            formulario.requestSubmit(formulario.querySelector('[data-consulta-html]') || undefined);
        };
        if (demora) {
            consultasPendientes.set(formulario, setTimeout(consultar, demora));
        } else {
            consultar();
        }
    }

    document.querySelectorAll('input[data-anio-filtro]').forEach(campo => {
        const bloquear = evento => evento.preventDefault();
        campo.addEventListener('keydown', evento => {
            if (!['Tab', 'Enter', 'Escape'].includes(evento.key)) bloquear(evento);
        });
        for (const tipo of ['beforeinput', 'paste', 'drop']) {
            campo.addEventListener(tipo, bloquear);
        }
        campo.addEventListener('wheel', evento => {
            if (document.activeElement === campo) bloquear(evento);
        }, { passive: false });

        let gestionInicial = '';
        campo.addEventListener('pointerdown', () => {
            if (!campo.value && campo.dataset.gestionActual) {
                gestionInicial = campo.dataset.gestionActual;
                campo.value = gestionInicial;
            }
        });
        const restaurarCampoVacio = () => {
            if (gestionInicial && campo.value === gestionInicial) campo.value = '';
            gestionInicial = '';
        };
        for (const tipo of ['click', 'pointercancel', 'blur']) {
            campo.addEventListener(tipo, restaurarCampoVacio);
        }
        campo.addEventListener('input', () => {
            gestionInicial = '';
            actualizar(campo.form, 250);
        });
    });

    document.addEventListener('change', evento => {
        const campo = evento.target;
        const formulario = campo.form;
        if (!formulario?.matches('[data-filtros-automaticos]')) return;
        if (campo.matches('select, input[type="date"]')) actualizar(formulario);
        if (campo.matches('input[type="search"], input[type="text"], input:not([type])')) actualizar(formulario, 250);
    });

    document.addEventListener('submit', evento => {
        clearTimeout(consultasPendientes.get(evento.target));
    }, true);
});
