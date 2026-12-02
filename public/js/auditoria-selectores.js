document.querySelectorAll('[data-audit-selector]').forEach(campo => {
    const select = campo.querySelector('select');
    const control = campo.querySelector('details');
    const resumen = control.querySelector('summary');
    const buscar = control.querySelector('input');
    const lista = control.querySelector('.audit-selector-opciones');
    const aviso = control.querySelector('[role="status"]');
    const normalizar = texto => texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    let cuadroPendiente;
    let opciones = [];

    function actualizarSeleccion() {
        resumen.textContent = (select.selectedOptions[0] ?? select.options[0]).textContent.trim();
        opciones.forEach(({valor, boton}) => {
            boton.setAttribute('aria-pressed', valor === select.value);
        });
    }

    function crearOpcion(opcion) {
        const boton = document.createElement('button');
        boton.type = 'button';
        boton.dataset.valor = opcion.value;
        const nombre = opcion.textContent.trim();
        boton.title = nombre;
        if (opcion.hasAttribute('data-inactivo')) {
            const texto = document.createElement('span');
            texto.className = 'cargas-selector-nombre';
            texto.textContent = nombre.slice(0, -' · Inactivo'.length);
            const etiqueta = document.createElement('span');
            etiqueta.className = 'cargas-selector-inactivo';
            etiqueta.textContent = 'Inactivo';
            boton.append(texto, etiqueta);
        } else {
            boton.textContent = nombre;
        }
        return {valor: opcion.value, boton, texto: normalizar(nombre)};
    }

    function cargarOpciones() {
        opciones = Array.from(select.options, crearOpcion);
        lista.replaceChildren(...opciones.map(({boton}) => boton));
        actualizarSeleccion();
        if (control.open) filtrar();
    }
    select.addEventListener('opciones-actualizadas', cargarOpciones);
    lista.addEventListener('click', evento => {
        const boton = evento.target.closest('button[data-valor]');
        if (!boton) return;
        select.value = boton.dataset.valor;
        actualizarSeleccion();
        control.open = false;
        resumen.focus();
    });

    function filtrar() {
        const palabras = normalizar(buscar.value.trim()).split(/\s+/);
        let hayResultados = false;
        opciones.forEach(({valor, boton, texto}) => {
            const oculto = valor !== '' && !palabras.every(palabra => texto.includes(palabra));
            if (boton.hidden !== oculto) boton.hidden = oculto;
            if (valor && !oculto) hayResultados = true;
        });
        lista.scrollTop = 0;
        aviso.hidden = hayResultados;
    }

    control.addEventListener('toggle', () => {
        if (!control.open) return;
        buscar.value = '';
        filtrar();
        buscar.focus();
    });
    buscar.addEventListener('input', () => {
        cancelAnimationFrame(cuadroPendiente);
        cuadroPendiente = requestAnimationFrame(filtrar);
    });
    buscar.addEventListener('keydown', evento => {
        if (evento.key === 'Enter') evento.preventDefault();
        if (evento.key !== 'ArrowDown') return;
        evento.preventDefault();
        opciones.find(({valor, boton}) => valor && !boton.hidden)?.boton.focus();
    });
    control.addEventListener('keydown', evento => {
        if (evento.key !== 'Escape') return;
        evento.preventDefault();
        control.open = false;
        resumen.focus();
    });
    document.addEventListener('click', evento => {
        if (!control.contains(evento.target)) control.open = false;
    });
    window.addEventListener('pageshow', actualizarSeleccion);

    cargarOpciones();
    select.hidden = true;
    control.hidden = false;
});
