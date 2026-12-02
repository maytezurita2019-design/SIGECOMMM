(() => {
    document.querySelectorAll('form[data-capacidad-tanque]').forEach((formulario) => {
        const cantidad = formulario.elements.cantidad_litros;
        const capacidad = formulario.dataset.capacidadTanque;
        const aviso = document.createElement('p');
        aviso.className = 'bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded p-2 mt-2 mb-0';
        aviso.setAttribute('aria-live', 'polite');
        cantidad.insertAdjacentElement('afterend', aviso);

        function actualizarAviso() {
            const litros = cantidad.value.trim().replace(',', '.');
            const superaCapacidad = capacidad !== '' && /^\d{1,8}(?:\.\d{1,13})?$/.test(litros)
                && enteroEscalado(litros, 13) > enteroEscalado(capacidad, 13);
            aviso.hidden = capacidad !== '' && !superaCapacidad;
            aviso.textContent = capacidad === ''
                ? 'No hay una capacidad del tanque registrada para este vehículo.'
                : (superaCapacidad
                    ? `Advertencia: los ${litros.replace('.', ',')} litros reportados superan la capacidad registrada del tanque (${String(Number(capacidad)).replace('.', ',')} litros). Verifique la cantidad ingresada.`
                    : '');
        }

        cantidad.addEventListener('input', actualizarAviso);
        actualizarAviso();
    });

    const form = document.getElementById('reporte-carga');
    if (!form) return;
    const fecha = form.elements.fecha_carga;
    const litros = form.elements.cantidad_litros;
    const calendario = document.getElementById('calendario-carga');
    const fechaVisible = document.getElementById('fecha-visible-carga');
    const estado = document.getElementById('estado-precio-carga');
    const resumenPrecio = document.getElementById('resumen-precio');
    const resumenLitros = document.getElementById('resumen-litros');
    const resumenTotal = document.getElementById('resumen-total');
    const formatoDecimal = new Intl.NumberFormat('es-BO', {
        minimumFractionDigits: 2, maximumFractionDigits: 2, useGrouping: 'always',
    });
    let precio = null;
    let consulta;

    if (typeof fecha.showPicker === 'function' && window.self === window.top) {
        fecha.classList.add('position-absolute', 'top-0', 'start-0', 'opacity-0', 'pe-none');
        fecha.tabIndex = -1;
        calendario.classList.remove('d-none');
        document.getElementById('etiqueta-fecha-carga').htmlFor = calendario.id;
        calendario.addEventListener('click', () => fecha.showPicker());
        fecha.addEventListener('invalid', () => calendario.focus());
    }

    function formatoEntrada(valor) {
        const [entero, fraccion = ''] = valor.split('.');
        const decimales = fraccion.replace(/0+$/, '');
        return decimales ? entero + ',' + decimales : entero;
    }

    function enteroEscalado(valor, escala) {
        const [entero, fraccion = ''] = valor.split('.');
        return BigInt(entero + fraccion.padEnd(escala, '0'));
    }

    function actualizarResumen() {
        const cantidad = litros.value.replace(',', '.');
        const valida = /^\d{1,8}(?:\.\d{1,3})?$/.test(cantidad) && enteroEscalado(cantidad, 3) > 0n;
        litros.setCustomValidity(cantidad && !valida ? 'Ingresa una cantidad mayor a cero con hasta tres decimales.' : '');
        resumenLitros.textContent = valida ? formatoDecimal.format(cantidad) + ' L' : '—';
        resumenPrecio.textContent = precio ? 'Bs ' + formatoDecimal.format(precio) + '/L' : '—';
        resumenTotal.textContent = '—';

        if (valida && precio) {
            // Milésimas de litro × diezmilésimas de boliviano, con redondeo a centavos.
            const producto = enteroEscalado(cantidad, 3) * enteroEscalado(precio, 4);
            const centavos = (producto + 50000n) / 100000n;
            const fraccion = (centavos % 100n).toString().padStart(2, '0');
            const total = formatoDecimal.formatToParts(centavos / 100n)
                .map(parte => parte.type === 'fraction' ? fraccion : parte.value).join('');
            resumenTotal.textContent = 'Bs ' + total;
        }
    }

    async function actualizarPrecio() {
        consulta?.abort();
        precio = null;
        fechaVisible.textContent = fecha.value ? fecha.value.split('-').reverse().join('/') : 'dd/mm/aaaa';
        calendario.removeAttribute('aria-invalid');
        estado.hidden = true;
        actualizarResumen();

        if (!fecha.value || !fecha.validity.valid) {
            if (fecha.value) {
                calendario.setAttribute('aria-invalid', 'true');
                estado.textContent = fecha.validity.rangeUnderflow
                    ? 'La carga no puede ser anterior a la emisión.'
                    : fecha.validity.rangeOverflow
                        ? 'La fecha de carga no puede ser posterior a hoy.'
                        : 'Selecciona una fecha válida.';
                estado.hidden = false;
            }
            return;
        }

        const peticion = new AbortController();
        consulta = peticion;
        const url = new URL(form.dataset.precioUrl, window.location.href);
        url.searchParams.set('fecha_carga', fecha.value);
        estado.textContent = 'Consultando precio…';
        estado.hidden = false;

        try {
            const respuesta = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: peticion.signal,
            });
            const datos = await respuesta.json();
            if (peticion.signal.aborted) return;

            if (!respuesta.ok) {
                throw new Error(datos.errors?.fecha_carga?.[0] || 'No se pudo consultar el precio.');
            }

            precio = datos.precio_unitario;
            estado.hidden = true;
            actualizarResumen();
        } catch (error) {
            if (peticion.signal.aborted) return;
            estado.hidden = false;
            estado.textContent = error instanceof SyntaxError || error instanceof TypeError
                ? 'No se pudo consultar el precio.'
                : error.message;
        }
    }

    fecha.addEventListener('change', actualizarPrecio);
    litros.addEventListener('input', actualizarResumen);
    litros.addEventListener('blur', () => {
        if (litros.value && litros.validity.valid) {
            litros.value = formatoEntrada(litros.value.replace(',', '.'));
        }
    });
    actualizarPrecio();
})();
