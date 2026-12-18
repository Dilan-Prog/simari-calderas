{{-- 1 · RESUMEN: Datos generales (6) · Cliente y contacto (6) · Entrega (6) · Totales (6) --}}
@php $sm = $page['summary'] ?? []; @endphp
<div class="ov-grid">
    <section class="ov-box ov-s6" aria-label="Datos generales">
        <div class="ov-box__hd">
            <span class="ov-box__t">Datos generales</span>
            <span class="ov-box__r">@if ($oid)<span class="ov-count">ID {{ $oid }}</span>@endif</span>
        </div>
        <div class="ov-box__bd">
            @include('admin.orders-v2.ver._rows', ['rows' => $sm['general'] ?? [], 'lw' => '170px', 'none' => 'Sin datos generales.'])
        </div>
    </section>
    <section class="ov-box ov-s6" aria-label="Cliente y contacto">
        <div class="ov-box__hd">
            <span class="ov-box__t">Cliente y contacto</span>
            <span class="ov-box__r"></span>
        </div>
        <div class="ov-box__bd">
            @include('admin.orders-v2.ver._rows', ['rows' => $sm['customer'] ?? [], 'lw' => '150px', 'none' => 'Sin datos del cliente.'])
        </div>
    </section>
    <section class="ov-box ov-s6" aria-label="Entrega">
        <div class="ov-box__hd">
            <span class="ov-box__t">Entrega</span>
            <span class="ov-box__r">
                @if (($h['status']['label'] ?? '') !== '')
                    @php $sp = $pill($h['status']['tone'] ?? 'neu'); @endphp
                    <span class="ov-pill" style="color: {{ $sp['fg'] }}; background: {{ $sp['bg'] }};"><i style="background: {{ $sp['dot'] }};"></i>{{ $h['status']['label'] }}</span>
                @endif
            </span>
        </div>
        <div class="ov-box__bd">
            @include('admin.orders-v2.ver._rows', ['rows' => $sm['delivery'] ?? [], 'lw' => '170px', 'none' => 'Sin datos de entrega.'])
        </div>
    </section>
    <section class="ov-box ov-s6" aria-label="Totales">
        <div class="ov-box__hd">
            <span class="ov-box__t">Totales</span>
            <span class="ov-box__r"><span class="ov-count">{{ $cur }}</span></span>
        </div>
        <div class="ov-box__bd">
            @include('admin.orders-v2.ver._rows', ['rows' => $sm['totals'] ?? [], 'lw' => '150px', 'none' => 'Sin importes.'])
        </div>
    </section>
</div>
