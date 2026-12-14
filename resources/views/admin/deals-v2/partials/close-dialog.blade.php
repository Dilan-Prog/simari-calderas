{{--
    Negocios v2 — ventana «Marcar como ganado / perdido» (Negocios-vista.dc.html, modal won|lost).
    La abre DealsV2.openClose(kind, ids, {deals, onDone, onUndo}) de public/js/admin/sap/deals-close.js.
    Perdido exige «Motivo de pérdida *» (config('deals.lost_reasons')). Quien incluye este parcial carga
    deals-close.js y deals-list.css (estilos dv2-mdl*).
--}}
@php
    $dv2CloseReasons = array_values(config('deals.lost_reasons', []));
@endphp
<div class="dv2-mdl" data-deals-close hidden
     data-url="{{ route('admin.deals-v2.close') }}"
     data-move-url="{{ route('admin.deals-v2.move', ['deal' => '__ID__']) }}">
    <div class="dv2-mdl__box" role="dialog" aria-modal="true" aria-labelledby="dv2-mdl-t">
        <div class="dv2-mdl__head">
            <span class="dv2-mdl__icon" data-dc-icon>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path data-dc-icon-path d="M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20ZM9 12l2 2 4-4"></path></svg>
            </span>
            <div class="dv2-mdl__titles">
                <h3 id="dv2-mdl-t" class="dv2-mdl__title" data-dc-title>Marcar como ganado</h3>
                <span class="dv2-mdl__sub" data-dc-sub></span>
            </div>
        </div>
        <div class="dv2-mdl__body">
            <label class="dv2-mdl__field" data-dc-lost hidden>
                <span>Motivo de pérdida <span class="dv2-mdl__req">*</span></span>
                <select data-sap-f4-select class="dv2-mdl__select" data-dc-reason>
                    <option value="">Selecciona un motivo…</option>
                    @foreach ($dv2CloseReasons as $r)
                        <option value="{{ $r }}">{{ $r }}</option>
                    @endforeach
                </select>
                <span class="dv2-mdl__help">Obligatorio: alimenta el análisis de pérdidas por motivo.</span>
            </label>
            <label class="dv2-mdl__field">Notas
                <textarea class="dv2-mdl__notes dv2-fld" rows="3" data-dc-notes placeholder="Ej.: firmaron contrato, anticipo del 40 % el 15 dic"></textarea>
            </label>
            <p class="dv2-mdl__err" data-dc-err hidden></p>
        </div>
        <div class="dv2-mdl__foot">
            <button type="button" class="dv2-sbtn dv2-mdl__cancel" data-dc-cancel>Cancelar</button>
            <button type="button" class="dv2-mdl__ok" data-dc-ok>Marcar ganado</button>
        </div>
    </div>
</div>
