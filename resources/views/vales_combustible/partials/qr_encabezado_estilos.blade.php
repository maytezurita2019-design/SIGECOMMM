<style>
    /* Mismas medidas físicas en impresión individual y por entrega. */
    .encabezado .direccion:has(.vale-qr) {
        position: relative;
        min-height: 30mm;
        padding-top: 2mm;
        font-size: 11px;
    }
    .encabezado .direccion .vale-qr {
        position: absolute;
        top: 6mm;
        right: 2mm;
        width: 22mm;
        text-align: center;
        line-height: 1;
        break-inside: avoid;
        page-break-inside: avoid;
    }
    .vale-qr img {
        display: block;
        width: 19mm;
        height: 19mm;
        margin: 0 auto;
        object-fit: contain;
    }
    .vale-qr .vale-qr-codigo {
        display: block;
        margin-top: .5mm;
        font: bold 9px/1.2 Arial, sans-serif;
        color: #000;
        white-space: nowrap;
        text-align: center;
    }
    .encabezado .direccion:has(.vale-qr) .hora {
        left: 2mm;
        right: auto;
        bottom: 2.5mm;
        max-width: calc(100% - 27mm);
        font-size: 10px;
        text-align: left;
    }
    .encabezado .direccion:has(.vale-qr) .numero {
        margin-top: 5mm;
        width: calc(100% - 24mm);
        font-size: 10px;
        white-space: normal;
        overflow-wrap: anywhere;
    }
    @media screen and (max-width: 991.98px) {
        .vale { overflow-wrap: anywhere; }
        .vale .fecha-texto { min-width: 0; max-width: 100%; white-space: normal; }
        .vale .logo-sacaba { max-width: 100%; }
        .acciones { overflow-wrap: anywhere; }
        .acciones :is(button, a) { min-height: 44px; margin-block: .25rem; }
    }
    @media screen and (max-width: 767.98px) {
        .vale .encabezado { grid-template-columns: minmax(0, 1fr); }
        .vale .encabezado > div { min-width: 0; border-right: 0; }
        .vale .encabezado .institucion { justify-content: center; }
        .vale .encabezado .numero { white-space: normal; }
        .vale :is(.fila, .datos-policia) { flex-wrap: wrap; align-items: stretch; }
        .vale .fila > .grupo { flex: 1 1 100%; }
        .vale .etiqueta { white-space: normal; }
        .vale .firma { min-width: 0; }
        .vale .firmas { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 1rem; }
    }
</style>
