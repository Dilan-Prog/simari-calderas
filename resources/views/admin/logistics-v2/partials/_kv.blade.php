{{-- Tarjeta etiqueta / valor (k: 'kv' del diseño). $rows = [[etiqueta, valor, color?, url?]]. --}}
<dl class="pyf-kv">
    @foreach ($rows as $r)
        <div class="pyf-kv__row">
            <dt>{{ $r[0] }}</dt>
            <dd style="color: {{ $r[2] ?? '#17191c' }};">@if (! empty($r[3]))<a class="pyf-lnk" href="{{ $r[3] }}" @if (str_starts_with($r[3], 'http') && ! str_starts_with($r[3], url('/'))) target="_blank" rel="noopener" @endif>{{ $r[1] }}</a>@else{{ $r[1] }}@endif</dd>
        </div>
    @endforeach
</dl>
