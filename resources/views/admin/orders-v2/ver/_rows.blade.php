{{-- Tabla etiqueta/valor con bordes (dv-tbl del diseño). $rows, $lw (ancho de la etiqueta). Sin filas → aviso. --}}
@if (! empty($rows))
    <div class="dv-tbl" style="--ov-lw: {{ $lw ?? '150px' }};">
        @foreach ($rows as $r)
            @include('admin.orders-v2.ver._row', ['r' => $r])
        @endforeach
    </div>
@else
    <span class="ov-none">{{ $none ?? 'Sin datos.' }}</span>
@endif
