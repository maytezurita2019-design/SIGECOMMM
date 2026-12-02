@extends('layouts.app')
@section('title', 'Reportes operativos')
@section('content')
@include('reportes.partials.impresion-carta')
@if(request('formato') === 'imprimir')
    <script>window.addEventListener('load', () => window.print());</script>
@endif
<div class="sig-report">
    <form method="get" class="card card-body mb-3 d-print-none">
        <div class="row g-3">
            <div class="col-md-4">
                <label for="tipo">Operación</label>
                <select id="tipo" name="tipo" class="form-select">
                    @foreach ($tipos as $valor => $nombre)
                        <option value="{{ $valor }}" @selected($valor === $tipo)>{{ $nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2"><label for="fecha_inicio">Desde</label><input id="fecha_inicio" name="fecha_inicio" type="date" class="form-control" value="{{ request('fecha_inicio') }}"></div>
            <div class="col-md-2"><label for="fecha_fin">Hasta</label><input id="fecha_fin" name="fecha_fin" type="date" class="form-control" value="{{ request('fecha_fin') }}"></div>
            <div class="col-md-2">
                <label for="vehiculo_id">Vehículo</label>
                <select id="vehiculo_id" name="vehiculo_id" class="form-select">
                    <option value="">Todos</option>
                    @foreach ($vehiculos as $vehiculo)
                        <option value="{{ $vehiculo->id }}" @selected(request('vehiculo_id') == $vehiculo->id)>{{ $vehiculo->codigo }} · {{ $vehiculo->placa }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label for="estado">Estado</label>
                <input id="estado" name="estado" class="form-control" value="{{ request('estado') }}" maxlength="30" list="estados-operativos">
                <datalist id="estados-operativos"></datalist>
            </div>
            <div class="col-md-3">
                <label for="ambito">Institución</label>
                <select id="ambito" name="ambito" class="form-select">
                    @foreach (['todos' => 'Todas', 'gams' => 'GAMS', 'policia' => 'Policía'] as $valor => $nombre)
                        <option value="{{ $valor }}" @selected(request('ambito', 'todos') === $valor)>{{ $nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label for="tipo_combustible_id">Combustible</label>
                <select id="tipo_combustible_id" name="tipo_combustible_id" class="form-select">
                    <option value="">Todos</option>
                    @foreach ($combustibles as $combustible)
                        <option value="{{ $combustible->id }}" @selected(request('tipo_combustible_id') == $combustible->id)>{{ $combustible->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12">
                <label for="observaciones">Observaciones</label>
                <textarea id="observaciones" name="observaciones" class="form-control" rows="2" maxlength="2000">{{ $observaciones }}</textarea>
            </div>
        </div>
        <div class="mt-3 d-flex gap-2 flex-wrap">
            <button class="btn btn-success" name="formato" value="html">Consultar</button>
            <button class="btn btn-outline-danger" name="formato" value="pdf">PDF</button>
            <button class="btn btn-outline-success" name="formato" value="excel">Excel</button>
            <button class="btn btn-outline-secondary" name="formato" value="imprimir">Imprimir</button>
            <a class="btn btn-link" href="{{ route('reportes.index') }}">Volver a Reportes</a>
        </div>
    </form>
    <div class="card card-body">
        @include('reportes.partials.tabla-operaciones')
    </div>
</div>
<script>
    (() => {
        const tipo = document.getElementById('tipo');
        const estado = document.getElementById('estado');
        const vehiculo = document.getElementById('vehiculo_id');
        const ambito = document.getElementById('ambito');
        const combustible = document.getElementById('tipo_combustible_id');
        const opciones = document.getElementById('estados-operativos');
        const grupos = {
            solicitudes: ['PENDIENTE', 'APROBADA', 'RECHAZADA', 'ATENDIDA'],
            vales: ['EMITIDO', 'COMPLETADO', 'ANULADO', 'ENTREGADO', 'ASIGNADO', 'UTILIZADO', 'DEVUELTO'],
            cargas: ['PENDIENTE', 'VERIFICADO', 'OBSERVADO'],
        };
        function actualizar() {
            const estados = grupos[tipo.value] || [];
            estado.disabled = vehiculo.disabled = combustible.disabled = !estados.length;
            ambito.disabled = !['vales', 'cargas'].includes(tipo.value);
            opciones.replaceChildren(...estados.map(valor => new Option(valor)));
        }
        tipo.addEventListener('change', () => {
            estado.value = '';
            actualizar();
        });
        actualizar();
    })();
</script>
@endsection
