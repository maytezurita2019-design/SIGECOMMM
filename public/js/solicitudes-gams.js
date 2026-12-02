document.querySelectorAll('[data-fecha]').forEach((campo) => {
    const fecha = campo.querySelector('input');
    const vista = campo.querySelector('.solicitud-fecha-visible');
    const texto = campo.querySelector('[data-fecha-texto]');

    function actualizar() {
        const [anio, mes, dia] = fecha.value.split('-');
        texto.textContent = dia ? `${dia}/${mes}/${anio}` : 'dd/mm/aaaa';
    }

    if (typeof fecha.showPicker !== 'function') {
        return;
    }

    fecha.addEventListener('click', (evento) => {
        try {
            fecha.showPicker();
            evento.preventDefault();
        } catch {
            // El control conserva su acción nativa si el navegador no permite abrirlo aquí.
        }
    });
    fecha.addEventListener('input', actualizar);
    fecha.addEventListener('change', actualizar);
    window.addEventListener('pageshow', actualizar);

    actualizar();
    campo.classList.add('solicitud-fecha-activa');
    vista.hidden = false;
});

const tamano = document.getElementById('f-por-pagina');
tamano?.addEventListener('change', () => {
    const destino = new URL(window.location.href);
    destino.searchParams.set('por_pagina', tamano.value);
    destino.searchParams.delete('page');
    destino.searchParams.delete('solicitud_id');
    window.location.assign(destino);
});

const conductor = document.getElementById('f-conductor');
if (conductor) {
    const desplegable = document.createElement('details');
    desplegable.className = 'solicitud-conductor-filtro';
    const resumen = document.createElement('summary');
    resumen.className = 'form-select';
    const seleccionado = document.createElement('span');
    resumen.append(seleccionado);
    const panel = document.createElement('div');
    panel.className = 'solicitud-conductor-opciones';
    const buscar = document.createElement('input');
    buscar.type = 'search';
    buscar.className = 'form-control mb-2';
    buscar.placeholder = 'Nombre o código de vehículo';
    buscar.setAttribute('aria-label', 'Buscar conductor por nombre o código de vehículo');
    buscar.autocomplete = 'off';
    const sinResultados = document.createElement('p');
    sinResultados.className = 'small text-muted mb-0 mt-2';
    sinResultados.setAttribute('role', 'status');
    sinResultados.textContent = 'No se encontraron conductores';
    sinResultados.hidden = true;

    conductor.before(desplegable);
    desplegable.append(resumen, panel);
    panel.append(buscar, conductor, sinResultados);
    conductor.size = 5;

    const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const opciones = Array.from(conductor.options, opcion => ({
        opcion,
        texto: normalizar(opcion.textContent),
    }));
    const actualizarSeleccion = () => {
        seleccionado.textContent = conductor.selectedOptions[0]?.textContent || 'Todos los conductores';
    };
    const filtrar = () => {
        const consulta = normalizar(buscar.value.trim()).split(/\s+/);
        let coincidencias = 0;
        opciones.forEach(({ opcion, texto }) => {
            opcion.hidden = Boolean(opcion.value) && !consulta.every(palabra => texto.includes(palabra));
            if (opcion.value && !opcion.hidden) coincidencias++;
        });
        sinResultados.hidden = coincidencias > 0;
    };

    desplegable.addEventListener('toggle', () => {
        if (desplegable.open) {
            buscar.value = '';
            filtrar();
            buscar.focus();
        }
    });
    buscar.addEventListener('input', filtrar);
    buscar.addEventListener('keydown', evento => {
        if (evento.key === 'Enter') evento.preventDefault();
        if (evento.key === 'ArrowDown') {
            evento.preventDefault();
            conductor.focus();
        }
    });
    conductor.addEventListener('change', actualizarSeleccion);
    conductor.addEventListener('click', () => {
        if (!conductor.selectedOptions[0]?.hidden) {
            desplegable.open = false;
            resumen.focus();
        }
    });
    desplegable.addEventListener('keydown', evento => {
        if (evento.key === 'Escape' || (evento.key === 'Enter' && evento.target === conductor)) {
            evento.preventDefault();
            desplegable.open = false;
            resumen.focus();
        }
    });
    document.addEventListener('click', evento => {
        if (!desplegable.contains(evento.target)) desplegable.open = false;
    });
    window.addEventListener('pageshow', actualizarSeleccion);
    actualizarSeleccion();
}
