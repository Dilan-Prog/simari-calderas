{{-- Tabla etiqueta/valor con bordes (dv-tbl del diseño). $rows, $lw (ancho de la etiqueta), $cols (1|2). --}}
<div class="dv-tbl" style="--pv-cols: {{ $cols ?? 1 }}; --pv-lw: {{ $lw ?? '140px' }};">
    @foreach (($rows ?? []) as $r)
        @include('admin.products-v2.ver._row', ['r' => $r])
    @endforeach
</div>
