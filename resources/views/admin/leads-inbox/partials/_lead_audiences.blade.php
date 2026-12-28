{{-- Ficha del lead: audiencias donde está el lead o su cliente ligado (solo lectura). null = sin permiso. --}}
@if ($audiences !== null)
    <details class="lw-card lw-sec" data-sec="audiencias" open>
        <summary class="lw-sec-h"><h3>Audiencias</h3><span class="lw-sec-chev" aria-hidden="true"></span></summary>
        <div class="lw-sec-b">
            @if ($audiences)
                <ul class="lw-auds">
                    @foreach ($audiences as $a)
                        <li>@if ($a['url'])<a href="{{ $a['url'] }}" target="_blank" rel="noopener">{{ $a['name'] }}</a>@else<b>{{ $a['name'] }}</b>@endif @if ($a['cust'])<span class="lw-from-cust">del cliente</span>@endif</li>
                    @endforeach
                </ul>
            @else
                <span class="tp-empty">Sin audiencias</span>
            @endif
        </div>
    </details>
@endif
