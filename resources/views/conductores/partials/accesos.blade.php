@php
    $vistaConductor = request('vista', 'solicitudes');
    $enHistorial = request()->routeIs('conductor.solicitudes');
    $enDetalleVale = request()->routeIs('cargas-conductores.*');
@endphp
@foreach([
    ['Mi bandeja', 'bi-person-vcard', route('conductor.inicio'), request()->routeIs('conductor.inicio') && !request('vista')],
    ['Mis solicitudes', 'bi-clipboard', route('conductor.solicitudes'), $enHistorial && in_array($vistaConductor, ['solicitudes', 'solicitar'], true)],
    ['Mis vales', 'bi-ticket-perforated', route('conductor.solicitudes', ['vista' => 'vales']), $enDetalleVale || ($enHistorial && in_array($vistaConductor, ['vales', 'cargas'], true))],
    ['Mis consumos', 'bi-fuel-pump', route('conductor.solicitudes', ['vista' => 'consumos']), $enHistorial && in_array($vistaConductor, ['consumos', 'reportes'], true)],
] as [$etiqueta, $icono, $enlace, $activa])
    <li class="nav-item">
        <a @class(['nav-link', 'active' => $activa]) href="{{ $enlace }}" @if($activa) aria-current="page" @endif>
            <i class="nav-icon bi {{ $icono }}" aria-hidden="true"></i><p>{{ $etiqueta }}</p>
        </a>
    </li>
@endforeach
