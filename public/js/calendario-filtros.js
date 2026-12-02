(() => {
    const formulario = document.querySelector('[data-filtros-calendario]');
    if (!formulario) return;

    const { mes, anio, por_pagina: cantidad } = formulario.elements;
    const cantidadVisible = formulario.querySelector('#ep-cantidad');
    const mesVisible = formulario.querySelector('#ep-mes-valor');
    const calendario = formulario.querySelector('.ep-calendario');
    const gestionVisible = calendario.querySelector('[data-gestion-calendario]');
    const opcionesCantidad = formulario.dataset.cantidades?.split(',') ?? [];
    let envioPendiente;

    function moverAnio(valor, paso) {
        const { anioMinimo, anioMaximo } = calendario.dataset;
        return Math.max(Number(anioMinimo), Math.min(Number(anioMaximo), Number(valor) + Number(paso)));
    }

    function actualizar() {
        const seleccion = calendario.hasAttribute('data-anio-sin-mes') && !mes.value && anio.value ? 'todo' : mes.value;
        const opcion = calendario.querySelector(`[data-mes="${seleccion}"]`);
        const nombre = opcion ? opcion.title || opcion.textContent.trim() : calendario.dataset.sinPeriodo;
        mesVisible.textContent = seleccion && anio.value ? `${nombre} ${anio.value}` : nombre;
        if (cantidadVisible) cantidadVisible.value = `${cantidad.value} registros`;
        calendario.querySelectorAll('[data-mes]').forEach(boton => {
            boton.setAttribute('aria-pressed', boton.dataset.mes === seleccion);
        });

        if (!formulario.hasAttribute('data-busqueda-manual')) {
            clearTimeout(envioPendiente);
            envioPendiente = setTimeout(() => formulario.requestSubmit(), 180);
        }
    }

    calendario.addEventListener('toggle', () => {
        if (calendario.open) gestionVisible.textContent = anio.value || calendario.dataset.anioActual;
    });

    formulario.addEventListener('click', evento => {
        const boton = evento.target.closest('button');
        if (!boton) return;
        const { control, paso, anioCalendario, mes: mesElegido } = boton.dataset;

        if (anioCalendario !== undefined) {
            gestionVisible.textContent = String(moverAnio(gestionVisible.textContent, anioCalendario));
            return;
        }
        if (mesElegido !== undefined) {
            mes.value = mesElegido === 'todo' && calendario.hasAttribute('data-anio-sin-mes') ? '' : mesElegido;
            anio.value = mesElegido ? gestionVisible.textContent.trim() : '';
            anio.disabled = !mesElegido;
            calendario.dispatchEvent(new Event('periodo-mes-elegido'));
            calendario.open = false;
            actualizar();
        } else if (control === 'ep-cantidad') {
            const siguiente = opcionesCantidad[opcionesCantidad.indexOf(cantidad.value) + Number(paso)];
            if (!siguiente) return;
            cantidad.value = siguiente;
            actualizar();
        }
    });

    calendario.addEventListener('keydown', evento => {
        if (evento.key !== 'Escape' || !calendario.open) return;
        calendario.open = false;
        calendario.querySelector('summary').focus();
    });
    document.addEventListener('click', evento => {
        if (!calendario.contains(evento.target)) calendario.open = false;
    });
    formulario.addEventListener('submit', () => clearTimeout(envioPendiente));
})();
