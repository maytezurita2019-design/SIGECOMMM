@php
    $seleccion = $fichasConductor->firstWhere('id', $conductorActualId ?? old('conductor_id'));
@endphp

<div class="col-12 mb-3" data-ficha-conductor @if(!$modoConductor) hidden @endif>
    <label class="form-label" for="conductor_id">Conductor registrado</label>
    <select class="form-select" id="conductor_id" name="conductor_id"
            @disabled(!$modoConductor) @required($modoConductor)>
        @unless($conductorActualId)
            <option value="">Seleccione un conductor sin cuenta</option>
        @endunless
        @foreach($fichasConductor as $ficha)
            <option value="{{ $ficha['id'] }}"
                    data-nombre="{{ $ficha['nombre'] }}"
                    data-apellido="{{ $ficha['apellido'] }}"
                    data-telefono="{{ $ficha['telefono'] }}"
                    @selected($seleccion && $seleccion['id'] === $ficha['id'])>
                {{ trim($ficha['nombre'].' '.$ficha['apellido']) }} · CI {{ $ficha['ci'] }}
            </option>
        @endforeach
    </select>
</div>

@foreach(['nombre' => 'Nombre', 'apellido' => 'Apellido', 'telefono' => 'Teléfono'] as $campo => $etiqueta)
    <div class="col-md-6 mb-3" data-ficha-conductor @if(!$modoConductor) hidden @endif>
        <label class="form-label" for="ficha-{{ $campo }}">{{ $etiqueta }}</label>
        <input type="{{ $campo === 'telefono' ? 'tel' : 'text' }}" class="form-control"
               id="ficha-{{ $campo }}" value="{{ $modoConductor ? ($seleccion[$campo] ?? '') : '' }}"
               data-dato-conductor="{{ $campo }}" readonly>
    </div>
@endforeach

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const selector = document.getElementById('conductor_id');
        const formulario = selector.form;
        const rol = formulario.elements.rol_id;

        function mostrarFicha() {
            const esConductor = rol.selectedOptions[0]?.dataset.conductor === '1';
            const ficha = selector.selectedOptions[0]?.dataset;

            formulario.querySelectorAll('[data-ficha-conductor]').forEach(grupo => {
                grupo.hidden = !esConductor;
            });
            selector.disabled = !esConductor;
            selector.required = esConductor;

            formulario.querySelectorAll('[data-dato-conductor]').forEach(campo => {
                campo.value = esConductor ? (ficha?.[campo.dataset.datoConductor] ?? '') : '';
            });

            formulario.querySelectorAll('[data-solo-rol-general]').forEach(grupo => {
                grupo.hidden = esConductor;
                const campo = grupo.querySelector('input, select');
                campo.disabled = esConductor;
                campo.required = !esConductor;
            });
        }

        rol.addEventListener('change', mostrarFicha);
        selector.addEventListener('change', mostrarFicha);
        mostrarFicha();
    });
</script>
@endpush
