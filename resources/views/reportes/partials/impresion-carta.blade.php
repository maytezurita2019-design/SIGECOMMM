@push('styles')
<style>
/* Presentación exclusiva de impresión; conserva el diseño normal del módulo. */
@media print {
    @page { size: letter landscape; }
    body:has(.sig-report) .app-header,
    body:has(.sig-report) .app-sidebar,
    body:has(.sig-report) .app-footer,
    body:has(.sig-report) .main-header,
    body:has(.sig-report) .main-sidebar,
    body:has(.sig-report) .main-footer,
    body:has(.sig-report) .content-header,
    body:has(.sig-report) .app-content-header,
    body:has(.sig-report) .report-filter-card,
    body:has(.sig-report) .report-hero,
    body:has(.sig-report) .report-stat-card,
    body:has(.sig-report) .report-dashboard-card,
    .sig-report .no-print,
    .sig-report form,
    .sig-report .pagination { display: none !important; }
    body:has(.sig-report) .app-wrapper,
    body:has(.sig-report) .app-main,
    body:has(.sig-report) .app-content,
    body:has(.sig-report) .content-wrapper,
    body:has(.sig-report) .content,
    body:has(.sig-report) .container-fluid {
        margin: 0 !important; padding: 0 !important;
        width: 100% !important; max-width: none !important; min-height: 0 !important;
    }
    body:has(.sig-report) .app-wrapper { display: block !important; }
    .sig-report { width: 100%; max-width: 100%; }
    .sig-report .table-responsive { overflow: visible !important; }
    .sig-report table { width: 100% !important; max-width: 100%; }
    .sig-report .tabla-reporte,
    .sig-report .tabla-general,
    .sig-report .tabla-institucional { table-layout: fixed; }
    .sig-report th, .sig-report td {
        white-space: normal !important; overflow-wrap: anywhere; word-wrap: break-word;
    }
    .sig-report thead { display: table-header-group; }
    .sig-report tfoot { display: table-row-group; }
    .sig-report tr { break-inside: avoid; page-break-inside: avoid; }
}
</style>
@endpush
