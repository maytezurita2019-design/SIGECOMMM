(() => {
    const campo = document.getElementById('cargas-fecha');
    if (!campo || typeof window.flatpickr !== 'function') return;

    const { fecha_desde: desde, fecha_hasta: hasta, mes, anio } = campo.form.elements;
    const abrirCalendario = campo.form.querySelector('[data-cargas-calendario]');
    const parsear = fecha => window.flatpickr.parseDate(fecha, 'Y-m-d');
    const mostrar = fecha => fecha.split('-').reverse().join('/');
    const botonAnual = document.createElement('button');
    botonAnual.type = 'button';
    botonAnual.className = 'btn btn-sm btn-success';
    botonAnual.setAttribute('data-cargas-anual', '');
    botonAnual.textContent = 'Todo el año';
    let inicioPendiente;

    function guardarPeriodo(inicio, fin) {
        desde.value = inicio;
        hasta.value = fin;
        mes.value = '';
        anio.value = '';
    }

    function mostrarPeriodo(inicio, fin) {
        const gestion = inicio.slice(0, 4);
        campo.value = inicio === `${gestion}-01-01` && fin === `${gestion}-12-31`
            ? `Todo el año ${gestion}`
            : `${mostrar(inicio)} - ${mostrar(fin)}`;
    }

    const calendario = window.flatpickr(campo, {
        mode: 'range',
        closeOnSelect: false,
        dateFormat: 'd/m/Y',
        ariaDateFormat: 'j F Y',
        disableMobile: true,
        defaultDate: desde.value && hasta.value ? [parsear(desde.value), parsear(hasta.value)] : undefined,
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
        onChange([fecha, final], _, instancia) {
            if (!fecha) return;
            const dia = window.flatpickr.formatDate(fecha, 'Y-m-d');
            if (!final) {
                inicioPendiente = dia;
                return;
            }
            // Flatpickr ordena ambos clics antes de llamar a onChange.
            if (inicioPendiente && dia < inicioPendiente) {
                instancia.setDate([inicioPendiente], false, 'Y-m-d');
                return;
            }
            const fin = window.flatpickr.formatDate(final, 'Y-m-d');
            inicioPendiente = undefined;
            guardarPeriodo(dia, fin);
            mostrarPeriodo(dia, fin);
            instancia.close();
        },
        onClose(_, __, instancia) {
            if (!inicioPendiente) return;
            inicioPendiente = undefined;
            if (desde.value && hasta.value) {
                instancia.setDate([desde.value, hasta.value], false, 'Y-m-d');
                mostrarPeriodo(desde.value, hasta.value);
            } else {
                instancia.clear(false, false);
                mostrarPeriodoAnterior(instancia);
            }
        },
    });

    calendario.calendarContainer.classList.add('cargas-calendario');
    calendario.calendarContainer.append(botonAnual);

    function mostrarPeriodoAnterior(instancia) {
        if (!mes.value && !anio.value) return;
        const gestion = anio.value || instancia.currentYear;
        const mesInicial = (mes.value || '1').padStart(2, '0');
        instancia.jumpToDate(parsear(`${gestion}-${mesInicial}-01`));
        campo.value = mes.value
            ? `${instancia.l10n.months.longhand[Number(mes.value) - 1]} ${anio.value}`.trim()
            : `Todo el año ${gestion}`;
    }

    if (desde.value && hasta.value) {
        mostrarPeriodo(desde.value, hasta.value);
    } else {
        mostrarPeriodoAnterior(calendario);
    }

    botonAnual.addEventListener('click', () => {
        const gestion = String(calendario.currentYear).padStart(4, '0');
        const inicio = `${gestion}-01-01`;
        const fin = `${gestion}-12-31`;
        inicioPendiente = undefined;
        calendario.setDate([inicio, fin], false, 'Y-m-d');
        guardarPeriodo(inicio, fin);
        mostrarPeriodo(inicio, fin);
        calendario.close();
        abrirCalendario.focus();
    });
    abrirCalendario.addEventListener('click', () => calendario.open());
})();
