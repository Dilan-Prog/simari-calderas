{{-- Tarjeta lateral etiqueta / valor (k: 'kv' del diseño). $rows = [['l','v','c'?,'k'?]]; $idp = prefijo de id para que el JS
     actualice valores (p. ej. pyfBal-total). --}}
<dl class="pyf-kv">
    @foreach ($rows as $r)
        <div class="pyf-kv__row">
            <dt>{{ $r['l'] }}</dt>
            <dd @if (! empty($idp) && ! empty($r['k'])) id="{{ $idp }}-{{ $r['k'] }}" @endif style="color: {{ $r['c'] ?? '#17191c' }};">{{ $r['v'] }}</dd>
        </div>
    @endforeach
</dl>
