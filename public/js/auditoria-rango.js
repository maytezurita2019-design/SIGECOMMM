(() => {
    const rango = document.querySelector('[data-audit-rango]');
    if (!rango || typeof window.flatpickr !== 'function') return;

    const campo = rango.querySelector('#audit-rango-fechas');
    const desde = rango.querySelector('#fecha_desde');
    const hasta = rango.querySelector('#fecha_hasta');
    const limpiar = rango.querySelector('[data-rango-limpiar]');
    const indicacion = rango.querySelector('#audit-rango-indicacion');
    const fechasGuardadas = () => desde.value && hasta.value && desde.value <= hasta.value
        ? [desde.value, hasta.value]
        : [];
    const formatoVisible = fecha => fecha.split('-').reverse().join('/');
    const fechaIso = fecha => window.flatpickr.formatDate(fecha, 'Y-m-d');
    let inicioPendiente = null;

    function mostrarRango() {
        if (desde.value && hasta.value) {
            const anio = desde.value.split('-')[0];
            const gestionCompleta = desde.value === `${anio}-01-01` && hasta.value === `${anio}-12-31`;
            campo.value = gestionCompleta
                ? `Todo el año ${anio}`
                : `${formatoVisible(desde.value)} - ${formatoVisible(hasta.value)}`;
        } else {
            campo.value = desde.value ? `Desde ${formatoVisible(desde.value)}`
                : hasta.value ? `Hasta ${formatoVisible(hasta.value)}` : '';
        }
        if (limpiar) limpiar.disabled = !(desde.value || hasta.value);
        indicacion.textContent = 'Seleccione la fecha inicial y después la fecha final.';
    }

    const calendario = window.flatpickr(campo, {
        mode: 'range',
        dateFormat: 'd/m/Y',
        ariaDateFormat: 'j F Y',
        defaultDate: fechasGuardadas().map(fecha => window.flatpickr.parseDate(fecha, 'Y-m-d')),
        disableMobile: true,
        disable: [fecha => inicioPendiente !== null && fechaIso(fecha) < inicioPendiente],
        locale: {
            firstDayOfWeek: 1,
            rangeSeparator: ' - ',
            weekdays: {
                shorthand: ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'],
                longhand: ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'],
            },
            months: {
                shorthand: ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'],
                longhand: ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'],
            },
        },
        onChange(fechas, _texto, instancia) {
            if (fechas.length === 1) {
                inicioPendiente = fechaIso(fechas[0]);
                instancia.redraw();
                instancia.selectedDateElem?.focus();
                campo.value = `${formatoVisible(inicioPendiente)} - …`;
                indicacion.textContent = 'Seleccione la fecha final. Puede elegir el mismo día.';
                if (limpiar) limpiar.disabled = false;
                return;
            }

            inicioPendiente = null;
            desde.value = fechas[0] ? fechaIso(fechas[0]) : '';
            hasta.value = fechas[1] ? fechaIso(fechas[1]) : '';
            instancia.redraw();
            mostrarRango();
        },
        onClose(fechas, _texto, instancia) {
            if (fechas.length < 2 && inicioPendiente !== null) {
                inicioPendiente = null;
                instancia.setDate(fechasGuardadas(), false, 'Y-m-d');
                mostrarRango();
            }
        },
    });

    calendario.calendarContainer.classList.add('audit-calendario');
    const todoElAnio = document.createElement('button');
    todoElAnio.type = 'button';
    todoElAnio.className = 'audit-calendario-anual';
    todoElAnio.textContent = 'Todo el año';
    todoElAnio.addEventListener('keydown', evento => {
        if (evento.key === 'Enter' || evento.key === ' ') evento.stopPropagation();
    });
    todoElAnio.addEventListener('click', () => {
        const anio = String(calendario.currentYear).padStart(4, '0');
        inicioPendiente = null;
        calendario.setDate([`${anio}-01-01`, `${anio}-12-31`], true, 'Y-m-d');
        campo.focus();
        calendario.close();
    });
    calendario.calendarContainer.append(todoElAnio);
    rango.querySelector('[data-rango-respaldo]').hidden = true;
    rango.querySelector('[data-rango-control]').hidden = false;
    rango.querySelector('[data-rango-abrir]').addEventListener('click', () => calendario.open());
    limpiar?.addEventListener('click', () => calendario.clear());
    mostrarRango();
})();
