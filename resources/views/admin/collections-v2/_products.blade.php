@if ($list->isEmpty())
    <p class="pyf-empty">{{ $empty }}</p>
@else
    <div class="pyf-tbl-wrap"><table class="pyf-tbl">
        <thead><tr><th class="is-r">#</th><th>SKU</th><th>Producto</th><th>Marca</th><th class="is-r">Precio (MXN)</th><th>Estatus</th></tr></thead>
        <tbody>
            @foreach ($list as $p)
                <tr><td class="is-r">{{ $loop->iteration }}</td><td class="pyf-mono">{{ $p['sku'] }}</td><td><a class="pyf-lnk" href="{{ $p['url'] }}">{{ $p['name'] }}</a></td><td>{{ $p['brand'] }}</td><td class="is-r">{{ $p['price'] }}</td><td><span class="pv-pill pv-pill--{{ $p['st'][1] }}">{{ $p['st'][0] }}</span></td></tr>
            @endforeach
        </tbody>
    </table></div>
@endif
