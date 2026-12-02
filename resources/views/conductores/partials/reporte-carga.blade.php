@php($litros = \App\Support\FormatoCombustible::paraEntrada($vale->cantidad_litros))
@php($fechaCarga = old('fecha_carga', $vale->fecha_carga?->toDateString() ?? today()->toDateString()))
<div class="card">
    <div class="card-body">
        <dl class="row g-3 pb-3 mb-4 border-bottom">
            <div class="col-6 col-lg-3"><dt>N.º de vale</dt><dd>{{ $vale->numero_vale_visible }}</dd></div>
            <div class="col-6 col-lg-3"><dt>Vehículo y placa</dt><dd>{{ $vale->vehiculo?->codigo }} · {{ $vale->vehiculo?->placa }}</dd></div>
            <div class="col-6 col-lg-3"><dt>Combustible</dt><dd>{{ $vale->tipoCombustible?->nombre }}</dd></div>
            <div class="col-6 col-lg-3"><dt>Estación de servicio</dt><dd>{{ $vale->estacionServicio?->nombre ?? '—' }}</dd></div>
        </dl>

        @if($vale->consumo_observacion)
            <p class="alert alert-warning">{{ $vale->consumo_observacion }}</p>
        @endif
        @if($errors->any())
            <div class="alert alert-danger" role="alert">
                <ul class="mb-0">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form id="reporte-carga" method="post" data-capacidad-tanque="{{ $vale->vehiculo?->capacidad_tanque_litros }}"
              action="{{ route('conductor.cargar', $vale) }}"
              data-precio-url="{{ route('conductor.cargas.precio', $vale) }}">
            @csrf
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label" id="etiqueta-fecha-carga" for="fecha_carga">Fecha de carga</label>
                    <div class="position-relative">
                        <input required type="date" id="fecha_carga" name="fecha_carga" class="form-control"
                               value="{{ $fechaCarga }}" min="{{ $vale->fecha?->toDateString() }}"
                               max="{{ today(config('app.timezone'))->toDateString() }}">
                        <button type="button" id="calendario-carga" class="form-control text-start d-none"
                                aria-labelledby="etiqueta-fecha-carga fecha-visible-carga"
                                aria-describedby="estado-precio-carga">
                            <i class="bi bi-calendar3 float-end" aria-hidden="true"></i>
                            <span id="fecha-visible-carga">{{ is_string($fechaCarga) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fechaCarga) ? implode('/', array_reverse(explode('-', $fechaCarga))) : 'dd/mm/aaaa' }}</span>
                        </button>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="numero_factura">N.º de comprobante</label>
                    <input required maxlength="50" id="numero_factura" name="numero_factura" class="form-control"
                           value="{{ old('numero_factura', $vale->numero_factura) }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="cantidad_litros">Cantidad (litros)</label>
                    <input required inputmode="decimal" pattern="[0-9]{1,8}([.,][0-9]{1,3})?"
                           title="Ingresa una cantidad con hasta tres decimales." id="cantidad_litros"
                           name="cantidad_litros" class="form-control" value="{{ old('cantidad_litros', $litros) }}">
                </div>
            </div>

            <section class="border rounded bg-light p-3 mt-4" aria-labelledby="titulo-resumen-carga">
                <h2 id="titulo-resumen-carga" class="h6 mb-3">Resumen de carga</h2>
                <dl class="row g-3 mb-0" aria-live="polite">
                    <div class="col-sm-4"><dt>Precio unitario (Bs/L)</dt><dd id="resumen-precio" class="mb-0">—</dd></div>
                    <div class="col-sm-4"><dt>Cantidad (litros)</dt><dd id="resumen-litros" class="mb-0">—</dd></div>
                    <div class="col-sm-4"><dt>Total (Bs)</dt><dd id="resumen-total" class="mb-0 fw-bold">—</dd></div>
                </dl>
                <div id="estado-precio-carga" class="form-text" role="status" hidden></div>
            </section>

            <div class="d-flex flex-wrap gap-2 mt-4">
                <button class="btn btn-success" type="submit">Enviar reporte</button>
                <a class="btn btn-outline-secondary" href="{{ route('conductor.solicitudes', ['vista' => 'cargas']) }}">Cancelar</a>
            </div>
        </form>
    </div>
</div>

@push('scripts')
    <script src="{{ asset('js/reporte-carga.js') }}" defer></script>
@endpush
