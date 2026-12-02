document.addEventListener('DOMContentLoaded', () => {
    const cantidad = document.getElementById('cargas-cantidad');
    cantidad?.addEventListener('change', () => {
        const destino = new URL(window.location.href);
        destino.searchParams.set('por_pagina', cantidad.value);
        destino.searchParams.delete('page');
        window.location.assign(destino.href);
    });
});
