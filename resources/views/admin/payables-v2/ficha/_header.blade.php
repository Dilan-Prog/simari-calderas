{{-- Encabezado de la ficha (M.head del diseño): mosaico 44 px, eyebrow «CUENTA POR PAGAR · FIN3 · PROCURE-TO-PAY», folio,
     estatus, modo, renglón Proveedor + Total / Pagado / Saldo / Vencimiento y chips FACTURA PROV. / ANTIGÜEDAD / PAGOS
     (Crear: AVANCE). Pestañas con <x-sap.tabs>; «Programación de pago» lleva la etiqueta gris «Próximamente».
     Los ids pyfH* los actualiza payables-ficha.js mientras se edita. --}}
@php
    $st = $header['status'];
    $modeLabel = $isCreate ? 'Creando' : ($isEdit ? 'Editando' : 'Modo ver');
    $modeIcon = $isCreate ? 'M5 12h14M12 5v14' : ($isEdit ? 'M21.17 6.81a1 1 0 0 0-3.99-3.99L3.84 16.17a2 2 0 0 0-.5.83l-1.32 4.35a.5.5 0 0 0 .62.62l4.35-1.32a2 2 0 0 0 .83-.5zM15 5l4 4' : 'M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0ZM12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z');
    $modeTone = $isView ? ['#1d4ed8', '#e8effd'] : ['#c2410c', '#fff4ec'];
@endphp
<section class="pyf-head" id="pyfHead" aria-label="Encabezado de la cuenta por pagar">
    <div class="pyf-head__row">
        <div class="pyf-head__tile" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M16 13H8M16 17H8M10 9H8"></path></svg></div>
        <div class="pyf-head__main">
            <span class="pyf-head__eyebrow">{{ $header['eyebrow'] }}</span>
            <div class="pyf-head__titlebar">
                <h1 class="pyf-head__title" id="pyfHName">{{ $header['name'] }}</h1>
                <span class="pyf-chip" id="pyfHStatus" style="color: {{ $st['tone'][0] }}; background: {{ $st['tone'][1] }};"><span class="pyf-chip__dot" style="background: {{ $st['tone'][2] }};"></span>{{ $st['label'] }}</span>
                <span class="pyf-chip" style="color: {{ $modeTone[0] }}; background: {{ $modeTone[1] }}; gap: 5px;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $modeIcon }}"></path></svg>{{ $modeLabel }}</span>
            </div>
            <div class="pyf-head__keys">
                <span>Proveedor <b class="pyf-mono" id="pyfHSup">{{ $header['supplier'] }}</b></span>
                @foreach ($header['keys'] as $k)
                    <span>{{ $k['l'] }} <b id="pyfH-{{ $k['k'] }}">{{ $k['v'] }}</b></span>
                @endforeach
            </div>
        </div>
        @if ($isCreate)
            <div class="pyf-prog" id="pyfProg" aria-label="Avance de las secciones obligatorias">
                <span class="pyf-prog__top"><span class="pyf-kpi__l">AVANCE</span><span class="pyf-prog__right" id="pyfProgRight">Faltan 2</span></span>
                <span class="pyf-prog__text"><span class="pyf-prog__n" id="pyfProgText">0 de 2</span> secciones obligatorias completas</span>
                <span class="pyf-prog__bar" aria-hidden="true"><span id="pyfProgSeg0" title="Proveedor y origen"></span><span id="pyfProgSeg1" title="Fechas e importes"></span></span>
            </div>
        @else
            <div class="pyf-head__chips">
                @foreach ($header['chips'] as $c)
                    <div class="pyf-kpi"><span class="pyf-kpi__l">{{ $c['l'] }}</span><span class="pyf-kpi__v" style="color: {{ $c['c'] }};">{{ $c['v'] }}</span></div>
                @endforeach
            </div>
        @endif
    </div>
    <x-sap.tabs class="pyf-tabs" :tabs="$tabs" active="resumen" page-key="payables-ficha" />
</section>
