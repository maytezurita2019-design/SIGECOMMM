@php
    $vistaMovil=request('vista');
    $enInicio=request()->routeIs('conductor.inicio');
@endphp
<nav class="driver-mobile-nav" aria-label="Navegación del conductor">
@foreach([
    ['Inicio','bi-house',route('conductor.inicio'),$enInicio && $vistaMovil!=='perfil'],
    ['Solicitudes','bi-clipboard',route('conductor.solicitudes'),request()->routeIs('conductor.solicitudes') && !in_array($vistaMovil,['vales','cargas','consumos','reportes'],true)],
    ['Mis vales','bi-ticket-perforated',route('conductor.solicitudes',['vista'=>'vales']),request()->routeIs('cargas-conductores.*') || (request()->routeIs('conductor.solicitudes') && in_array($vistaMovil,['vales','cargas'],true))],
    ['Mis consumos','bi-fuel-pump',route('conductor.solicitudes',['vista'=>'consumos']),request()->routeIs('conductor.solicitudes') && in_array($vistaMovil,['consumos','reportes'],true)],
    ['Perfil','bi-person',route('conductor.inicio',['vista'=>'perfil']),$enInicio && $vistaMovil==='perfil'],
] as [$etiqueta,$icono,$url,$activa])
    <a href="{{ $url }}" @if($activa) aria-current="page" @endif><i class="bi {{ $icono }}" aria-hidden="true"></i><span>{{ $etiqueta }}</span></a>
@endforeach
</nav>
