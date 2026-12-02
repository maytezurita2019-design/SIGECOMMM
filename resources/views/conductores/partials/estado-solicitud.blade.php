@php
    [$estilo, $etiqueta] = match ($estado) {
        'PENDIENTE' => ['pendiente', 'Pendiente'],
        'APROBADA', 'ATENDIDA' => ['aprobada', 'Aprobada'],
        'RECHAZADA' => ['rechazada', 'Rechazada'],
    };
@endphp
<span class="driver-status driver-status-{{ $estilo }}">{{ $etiqueta }}</span>
