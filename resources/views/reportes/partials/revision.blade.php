@if (in_array(request('verificacion'), ['PENDIENTE', 'OBSERVADO'], true))
    <p><strong>Cargas GAMS {{ request('verificacion') === 'PENDIENTE' ? 'pendientes de verificación' : 'observadas' }}.</strong> Los totales de este informe corresponden a los datos registrados para revisión.</p>
@endif
