@once
@push('styles')
<style>
.ep-screen{max-width:1500px;margin:auto;color:#203d31}.ep-screen h1{font-size:1.65rem;font-weight:800;color:#173f32}.ep-screen .card{border:1px solid #dce6df;border-radius:12px;box-shadow:0 4px 14px #173f3209;overflow:hidden}.ep-screen .card-body{padding:22px}.ep-screen .ep-primary{background:#17833c;border:1px solid #147333;color:white}.ep-screen .ep-primary:hover{background:#116b30;color:white}.ep-screen .form-label{font-weight:650;color:#345b45}.ep-screen .form-control,.ep-screen .form-select,.ep-screen .btn{min-height:42px;border-radius:7px}.ep-screen .table{vertical-align:middle;margin:0}.ep-screen .table th{background:#e8f4ec;color:#214f35;font-size:.78rem;letter-spacing:.025em;white-space:nowrap;padding:15px 18px}.ep-screen .table td{padding:16px 18px;border-color:#edf0ed}.ep-screen .table tbody tr:hover{background:#f8fcf9}.ep-screen .ep-range{font-weight:750;white-space:nowrap;font-variant-numeric:tabular-nums}.ep-screen .ep-summary{display:flex;flex-wrap:wrap;gap:7px;max-width:380px}.ep-state{display:inline-flex;align-items:center;padding:6px 10px;border-radius:6px;font-size:.78rem;font-weight:700;white-space:nowrap}.ep-PENDIENTE{background:#fff1bd;color:#775600}.ep-ASIGNADO{background:#dfedff;color:#145b9e}.ep-UTILIZADO{background:#ddf2e3;color:#176c35}.ep-DEVUELTO{background:#eae4f7;color:#65408e}.ep-screen .ep-info{display:grid;grid-template-columns:repeat(4,1fr);gap:22px}.ep-screen .ep-info small{display:block;color:#758178;margin-bottom:6px}.ep-screen .ep-actions{display:flex;gap:8px;flex-wrap:wrap}.ep-screen .ep-update{font-size:.8rem;color:#66816e}.ep-screen .ep-names{max-width:220px}.ep-screen .ep-summary-total{padding:12px 20px;border-top:1px solid #e2ece5;background:#f9fcfa}.ep-screen .ep-summary-total .ep-summary{max-width:none}.ep-screen .ep-value{font-weight:600}.ep-screen .ep-audit{font-size:.9rem}@media(max-width:767px){.ep-screen .ep-info{grid-template-columns:repeat(2,1fr)}.ep-screen .card-body{padding:16px}.ep-screen .table-responsive .table{min-width:850px}.ep-screen h1{font-size:1.35rem}}
.ep-screen .table.ep-entregas { min-width: 520px; }
.ep-screen [data-live-pagination] .pagination { flex-wrap: wrap; }
.ep-screen .ep-entregas th, .ep-screen .ep-entregas td { padding: .65rem .85rem; }
.ep-screen .ep-entregas th:first-child { width: 20%; }
.ep-screen .ep-entregas th:nth-child(2) { width: 34%; }
.ep-screen .ep-entregas th:nth-child(3) { width: 24%; }
.ep-screen .ep-entregas td:nth-child(2) { overflow-wrap: anywhere; }
.ep-screen .ep-entregas th:last-child { min-width: 120px; }
.ep-screen .ep-accion-icono {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 42px;
    padding: 0;
}
.ep-screen .ep-filtros { overflow: visible; }
.ep-screen .ep-filtros .form-control { height: 42px; background: #fff; }
.ep-control-flechas { position: relative; }
.ep-control-flechas .form-control { padding-inline-end: 38px; appearance: textfield; }
.ep-control-flechas input::-webkit-inner-spin-button { appearance: none; }
.ep-flechas {
    position: absolute;
    inset-block: 1px;
    inset-inline-end: 1px;
    display: grid;
    width: 33px;
    border-inline-start: 1px solid #dce6df;
}
.ep-flechas button {
    border: 0;
    border-radius: 5px;
    background: transparent;
    color: #176c35;
    padding: 0;
    font-size: .7rem;
    line-height: 1;
}
.ep-flechas button:hover { background: #e8f4ec; }
.ep-filtros button:focus-visible { outline: 2px solid #17833c; outline-offset: 1px; }
</style>
@endpush
@endonce
