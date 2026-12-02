@can('vales-gams-consultar')
<section class="card mt-3"><div class="card-header">Historial de la carga</div><div class="card-body">
@forelse($historialCarga as $registro)
<details class="border-bottom py-2">
<summary>{{ $registro->created_at?->format('d/m/Y H:i') }} · {{ $registro->accion }} · {{ $registro->usuario?->name ?? 'Usuario sin identificar' }}</summary>
<p class="mt-2">{{ $registro->descripcion }}</p>
<div class="table-responsive"><table class="table table-sm"><thead><tr><th>Dato</th><th>Antes</th><th>Después</th></tr></thead><tbody>
@foreach(['numero_factura'=>'Factura','fecha_carga'=>'Fecha de carga','cantidad_litros'=>'Litros','precio_unitario'=>'Precio unitario','total'=>'Total','total_factura'=>'Total de factura','kilometraje'=>'Kilometraje','consumo_verificacion'=>'Verificación'] as $campo=>$etiqueta)
<tr><td>{{ $etiqueta }}</td>
@foreach([$registro->datos_anteriores, $registro->datos_nuevos] as $datos)
    @php($valor = $datos[$campo] ?? null)
    <td>{{ match ($campo) {
        'cantidad_litros' => \App\Support\FormatoCombustible::litros($valor, 'Sin registro'),
        'precio_unitario' => \App\Support\FormatoCombustible::precio($valor, 'Sin registro'),
        'total', 'total_factura' => \App\Support\FormatoCombustible::importe($valor, 'Sin registro'),
        default => $valor ?? 'Sin registro',
    } }}</td>
@endforeach
</tr>
@endforeach
</tbody></table></div>
</details>
@empty<p class="mb-0">No hay modificaciones registradas.</p>@endforelse
</div></section>
@endcan
