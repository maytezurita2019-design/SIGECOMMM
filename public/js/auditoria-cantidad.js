(() => {
    const control = document.querySelector('[data-audit-cantidad]');
    if (!control) return;

    const cantidad = control.querySelector('input');
    for (const boton of control.querySelectorAll('[data-cantidad]')) {
        boton.addEventListener('click', () => {
            const valor = boton.dataset.cantidad === 'max' ? cantidad.max : cantidad.min;
            if (cantidad.value === valor) return;
            cantidad.value = valor;
            cantidad.dispatchEvent(new Event('change'));
        });
    }
})();
