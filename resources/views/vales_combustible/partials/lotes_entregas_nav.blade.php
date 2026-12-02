@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/sigecom-lotes-entregas.css') }}">
    @endpush
@endonce
<div class="small text-success fw-bold text-uppercase mb-2">Gestión de vales · Lotes y entregas</div>
<nav class="nav nav-tabs mb-4 gestion-nav" aria-label="Lotes y entregas">
    <a class="nav-link {{ request()->routeIs('entregas-policia.*') ? 'active' : '' }}" @if(request()->routeIs('entregas-policia.*')) aria-current="page" @endif href="{{ route('entregas-policia.index') }}">Entregas a Policía</a>
    @if(auth()->user()?->can('combustible-consultar'))
        <a class="nav-link {{ request()->routeIs('lotes-vales.*') ? 'active' : '' }}" @if(request()->routeIs('lotes-vales.*')) aria-current="page" @endif href="{{ route('lotes-vales.index') }}">Lotes</a>
    @endif
</nav>
