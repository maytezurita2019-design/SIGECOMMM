@if(\App\Support\ActoresSistema::permite(auth()->user(), ['TECNICO', 'DIRECTOR_ADMINISTRATIVO', 'CONDUCTOR']) && \Illuminate\Support\Facades\Schema::hasTable('notifications'))
@php($bandejaAvisos=app(\App\Services\AvisosSistema::class)->bandeja(auth()->user()))
<li class="nav-item position-relative">
<details class="sigecom-campana" id="sigecom-campana">
    <summary class="nav-link position-relative" aria-label="Abrir notificaciones" title="Mis notificaciones"><i class="bi bi-bell" aria-hidden="true"></i><span class="badge bg-danger" id="sigecom-avisos-contador" data-url="{{ route('notificaciones.index',[],false) }}" data-csrf="{{ csrf_token() }}" aria-live="polite">{{ $bandejaAvisos['no_leidas'] }}</span></summary>
    <div class="sigecom-avisos-panel shadow bg-white border rounded p-3">
        <button type="button" id="sigecom-avisos-sonido" class="btn btn-outline-success btn-sm mb-2 d-none" data-usuario="{{ auth()->id() }}" aria-pressed="false">Activar sonido</button>
        <script type="application/json" id="sigecom-avisos-sonoros">@json($bandejaAvisos['avisos_sonoros'])</script>
        <h2 class="h6 text-success">Avisos sin leer</h2>
        <div id="sigecom-avisos-recientes">
            @forelse($bandejaAvisos['avisos'] as $n)
            <form method="post" action="{{ $n['abrir'] }}" class="sigecom-aviso border-bottom" data-skip-submit-processing="true">@csrf
                <button type="submit" class="btn btn-link sigecom-aviso-boton"><strong @class(['text-warning-emphasis' => ($n['categoria'] ?? null) === 'kilometraje', 'text-success' => ($n['categoria'] ?? null) === 'pendiente'])>{{ $n['titulo'] }}</strong>
                    @if($n['mensaje'])<span class="small">{{ $n['mensaje'] }}</span>@endif
                    <small>{{ $n['fecha'] }} · Abrir</small>
                </button>
            </form>
            @empty<p class="small text-muted mb-0">Sin avisos pendientes.</p>@endforelse
        </div>
        <a class="btn btn-outline-success btn-sm mt-3 w-100" href="{{ route('notificaciones.index') }}">Ver historial de notificaciones</a>
    </div>
</details>
</li>
<style>.sigecom-campana summary{cursor:pointer;list-style:none}.sigecom-campana summary::-webkit-details-marker{display:none}.sigecom-avisos-panel{position:absolute;right:0;top:100%;width:min(350px,calc(100vw - 24px));max-height:65vh;overflow:auto;z-index:1080;color:#173f32}.sigecom-avisos-panel .sigecom-aviso-boton{display:flex!important;flex-direction:column;align-items:flex-start;gap:3px;width:100%;padding:10px 0!important;min-height:44px;white-space:normal;overflow-wrap:anywhere;text-align:left;text-decoration:none;color:#173f32}.sigecom-aviso-boton strong{font-size:.9rem;line-height:1.35}.sigecom-aviso-boton small{font-size:.75rem;color:#63756b}@media screen and (max-width:767.98px){.sigecom-avisos-panel{position:fixed;inset-inline-end:12px;top:60px;max-height:min(65vh,calc(100dvh - 72px))}.sigecom-avisos-panel .btn{min-height:44px}}</style>
<script src="{{ asset('js/notificaciones.js') }}" defer></script>
@endif
