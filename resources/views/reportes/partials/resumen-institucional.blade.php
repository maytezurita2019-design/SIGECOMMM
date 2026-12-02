<h4>Consumo por institución, período y combustible</h4>
<table class="table table-bordered" style="width:100%; border-collapse:collapse">
    <thead><tr>
        @foreach (\App\Support\ConsumoReporte::COLUMNAS_INSTITUCIONALES as $columna)
            <th>{{ $columna }}</th>
        @endforeach
    </tr></thead>
    <tbody>
        @forelse ($resumenInstitucional as [$institucion, $periodo, $combustible, $cantidad, $litros, $monto])
            <tr>
                <td>{{ $institucion }}</td>
                <td>{{ $periodo ?? 'No registrado' }}</td>
                <td>{{ $combustible ?? 'No registrado' }}</td>
                <td>{{ $cantidad }}</td>
                <td>{{ \App\Support\FormatoCombustible::litros($litros, 'No registrado') }}</td>
                <td>{{ \App\Support\FormatoCombustible::importe($monto, 'No registrado') }}</td>
            </tr>
        @empty
            <tr><td colspan="6">Sin consumos para los filtros seleccionados.</td></tr>
        @endforelse
    </tbody>
</table>
