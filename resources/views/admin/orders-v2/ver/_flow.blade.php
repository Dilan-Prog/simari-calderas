{{-- Flujo de documentos (PedidoVer · «Flujo de documentos» estilo SAP): escalones del estado y tarjetas
     Cotización → Requisición → Orden de compra → Entregas, con la nota del siguiente paso. $flow = OrderObjectPage::flow(). --}}
@php
    $fSteps = $flow['steps'] ?? [];
    $fCards = $flow['cards'] ?? [];
@endphp
<section class="ov-flow" aria-label="Flujo de documentos">
    <div class="ov-flow__hd">
        <span class="ov-flow__t">Flujo de documentos</span>
        <ol class="ov-flow__steps" aria-label="Estados de la requisición">
            @foreach ($fSteps as $st)
                @php $sp = $pill($st['tone'] ?? 'neu'); @endphp
                <li class="ov-flow__step{{ ! empty($st['done']) ? ' is-done' : '' }}{{ ! empty($st['current']) ? ' is-cur' : '' }}"
                    @if (! empty($st['current'])) aria-current="step" style="color: {{ $sp['fg'] }}; background: {{ $sp['bg'] }}; border-color: {{ $sp['dot'] }};" @endif>
                    @if (! empty($st['done']))<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"></path></svg>@endif
                    {{ $st['label'] ?? '' }}
                </li>
            @endforeach
        </ol>
        <span class="ov-flow__note" data-ov-flow-note>{{ $flow['note'] ?? '' }}</span>
    </div>
    <div class="ov-flow__cards">
        @foreach ($fCards as $i => $c)
            @php $cp = $pill($c['tone'] ?? 'neu'); @endphp
            @if ($i > 0)<span class="ov-flow__arrow" aria-hidden="true">→</span>@endif
            <div class="ov-flow__card{{ ! empty($c['current']) ? ' is-cur' : '' }}">
                <span class="ov-flow__k">{{ $c['k'] ?? '' }} · {{ $c['t'] ?? '' }}</span>
                @if (! empty($c['href']))
                    <a class="ov-flow__f lnk" href="{{ $c['href'] }}" title="Abrir {{ $c['f'] ?? '' }}">{{ $c['f'] ?? '—' }}</a>
                @elseif (! empty($c['tab']))
                    <button type="button" class="ov-flow__f lnk" data-ov-goto="{{ $c['tab'] }}" title="Ver la pestaña">{{ $c['f'] ?? '—' }}</button>
                @else
                    <b class="ov-flow__f">{{ $c['f'] ?? '—' }}</b>
                @endif
                <span class="ov-pill" @if (! empty($c['tip'])) title="{{ $c['tip'] }}" @endif style="color: {{ $cp['fg'] }}; background: {{ $cp['bg'] }};"><i style="background: {{ $cp['dot'] }};"></i>{{ $c['st'] ?? '' }}</span>
                <span class="ov-flow__d" title="{{ $c['d'] ?? '' }}">{{ $c['d'] ?? '' }}</span>
            </div>
        @endforeach
    </div>
</section>
