<h2>{{ $titulo }}</h2>
<p>Registros: {{ $filas->count() }}</p>
<div class="table-responsive">
    <table class="table table-bordered table-striped">
        <thead><tr>
            @foreach ($columnas as $columna)
                <th>{{ $columna }}</th>
            @endforeach
        </tr></thead>
        <tbody>
            @forelse ($filas as $fila)
                <tr>
                    @foreach ($fila as $indice => $valor)
                        <td>{{ match ([$tipo, $indice]) {
                            ['cargas', 8] => \App\Support\FormatoCombustible::litros($valor, 'No registrado'),
                            ['cargas', 9] => \App\Support\FormatoCombustible::importe($valor, 'No registrado'),
                            default => $valor ?? 'No registrado',
                        } }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columnas) }}">Sin registros para los filtros seleccionados.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@if ($observaciones !== '')
    <p style="white-space:pre-wrap">{{ $observaciones }}</p>
@endif
