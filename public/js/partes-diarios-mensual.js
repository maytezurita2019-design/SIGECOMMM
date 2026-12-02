const formularioPartes = document.getElementById('partes-mensuales');
const guardarPartes = document.getElementById('partes-guardar');
const confirmacionPartes = document.getElementById('partes-confirmacion');

if (formularioPartes && guardarPartes && confirmacionPartes) {
    const selectores = Array.from(formularioPartes.querySelectorAll('select[data-vehiculo]'));
    const lista = document.getElementById('partes-confirmacion-lista');
    const confirmar = document.getElementById('partes-confirmar');
    let cambios = [];

    const pendientes = () => selectores.filter(selector =>
        selector.value !== '' && selector.selectedOptions[0].text !== selector.dataset.estado
    );
    const actualizarBoton = () => {
        guardarPartes.disabled = pendientes().length === 0;
    };

    document.getElementById('partes-confirmacion-mes').textContent = formularioPartes.dataset.mes;
    formularioPartes.addEventListener('change', actualizarBoton);
    actualizarBoton();

    const advertirCambiosPendientes = evento => {
        if (pendientes().length && !window.confirm('Hay cambios de presentación sin guardar. ¿Quieres continuar y descartarlos?')) {
            evento.preventDefault();
        }
    };
    document.getElementById('partes-consulta')?.addEventListener('submit', advertirCambiosPendientes);
    document.getElementById('partes-limpiar')?.addEventListener('click', advertirCambiosPendientes);

    formularioPartes.addEventListener('submit', evento => {
        evento.preventDefault();
        cambios = pendientes().map(selector => ({
            ...selector.dataset,
            valor: selector.value,
            destino: selector.selectedOptions[0].text,
        }));
        if (cambios.length === 0) return;

        lista.replaceChildren(...cambios.map(cambio => {
            const fila = document.createElement('li');
            fila.textContent = `Vehículo ${cambio.codigo} · Placa ${cambio.placa} · ${cambio.estado} → ${cambio.destino}`;
            return fila;
        }));
        confirmacionPartes.showModal();
    });

    const agregarCampo = (nombre, valor) => {
        const campo = document.createElement('input');
        campo.type = 'hidden';
        campo.name = nombre;
        campo.value = valor;
        formularioPartes.append(campo);
    };

    confirmar.addEventListener('click', () => {
        confirmar.disabled = true;
        for (const cambio of cambios) {
            agregarCampo(`presentaciones[${cambio.vehiculo}]`, cambio.valor);
            agregarCampo(`estados_anteriores[${cambio.vehiculo}]`, cambio.estado);
        }
        agregarCampo('confirmar_no', '1');
        formularioPartes.submit();
    });
}
