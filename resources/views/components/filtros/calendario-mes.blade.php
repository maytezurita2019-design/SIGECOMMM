@props(['mes' => '', 'anio' => null, 'anioMinimo' => 1900, 'anioMaximo' => 2200, 'etiqueta' => 'Mes', 'sinPeriodo' => 'Todos los meses', 'anioSinMes' => false])

@php
    $meses = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
    $mes = (string) $mes;
    $seleccion = $anioSinMes && $mes === '' && $anio ? 'todo' : $mes;
    $anioActual = now('America/La_Paz')->year;
    $etiquetaMes = match ($seleccion) {
        '' => $sinPeriodo,
        'todo' => 'Todo el año '.$anio,
        default => $meses[$mes].($anio ? ' '.$anio : ''),
    };
@endphp

<span id="ep-mes-etiqueta" class="form-label d-block">{{ $etiqueta }}</span>
<input type="hidden" name="mes" value="{{ $mes }}">
<input type="hidden" name="anio" value="{{ $anio }}" @disabled($seleccion === '')>
{{ $campos ?? '' }}
<details class="ep-calendario" data-anio-actual="{{ $anioActual }}" data-anio-minimo="{{ $anioMinimo }}" data-anio-maximo="{{ $anioMaximo }}" data-sin-periodo="{{ $sinPeriodo }}" @if($anioSinMes) data-anio-sin-mes @endif>
    <summary class="form-control ep-campo-mes" aria-labelledby="ep-mes-etiqueta ep-mes-valor">
        <span id="ep-mes-valor">{{ $valorVisible ?? $etiquetaMes }}</span>
        <i class="bi bi-calendar3" aria-hidden="true"></i>
    </summary>
    <div class="ep-calendario-panel">
        <div data-opciones-mes>
        <div class="ep-calendario-gestion">
            <button type="button" data-anio-calendario="-1" aria-label="Año anterior"><i class="bi bi-chevron-left" aria-hidden="true"></i></button>
            <span data-gestion-calendario aria-live="polite">{{ $anio ?? $anioActual }}</span>
            <button type="button" data-anio-calendario="1" aria-label="Año siguiente"><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
        </div>
        <div class="ep-calendario-meses">
            @foreach($meses as $numero => $nombre)
                <button type="button" data-mes="{{ $numero }}" title="{{ $nombre }}" aria-label="{{ $nombre }}"
                        aria-pressed="{{ $mes === (string) $numero ? 'true' : 'false' }}">{{ mb_substr($nombre, 0, 3) }}</button>
            @endforeach
        </div>
        <button class="ep-calendario-anual" type="button" data-mes="todo" aria-pressed="{{ $seleccion === 'todo' ? 'true' : 'false' }}">Todo el año</button>
        {{ $opciones ?? '' }}
        </div>
        {{ $slot }}
    </div>
</details>

@once
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/calendario-mes.css') }}">
    @endpush
    @push('scripts')
        <script src="{{ asset('js/calendario-filtros.js') }}" defer></script>
    @endpush
@endonce
