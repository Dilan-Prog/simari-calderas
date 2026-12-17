{{-- Pestaña 4 · Interlocutor / Contacto: datos del contacto elegido en la línea de cabecera, vendedor y negocio
     (Crear: ligar a un negocio abierto o ninguno — deal_id; Editar/Ver: el negocio ligado, fijo). --}}
@php $deal = $q['deal'] ?? null; @endphp
<section class="qd-panel" data-qd-panel="interlocutor" id="qd-panel-interlocutor" role="tabpanel" aria-labelledby="qd-tab-interlocutor" @if ($activeTab !== 'interlocutor') hidden @endif>
    <div class="qd-grid" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1.2fr);">
        <section class="qd-card">
            <div class="qd-card__h"><span>Contacto y vendedor</span></div>
            <div class="qd-card__b" id="qdContactCard">
                <div class="qd-f" id="fld-contact_id" data-field="contact_id" data-tab="interlocutor"><label class="qd-f__l" for="f4-contact_id-input">Contacto <span class="qd-info" title="Recibe el PDF de la cotización">i</span></label>
                    <x-sap.f4-field id="f4-contact_id" name="contact_id" entity="contacts" :url="$f4('contacts')"
                        :value="$contact['id'] ?? null" :display="$contact['label'] ?? null" :params="$custParams" :disabled="$ro"
                        placeholder="Elegir… (F4) · sin contacto va al correo del cliente" clear-label="Limpiar contacto" title="Seleccionar contacto" /></div>
                <div class="qd-f"><span class="qd-f__l">Puesto</span><span class="qd-ro" data-k="position">{{ $contact['position'] ?? '—' }}</span></div>
                <div class="qd-f"><span class="qd-f__l">Correo</span><span class="qd-ro" data-k="email">{{ ($contact['email'] ?? null) ?: ($q['guest_email'] ?? '—') }}</span></div>
                <div class="qd-f"><span class="qd-f__l">Teléfono</span><span class="qd-ro" data-k="phone">{{ ($contact['phone'] ?? null) ?: ($q['guest_phone'] ?? '—') }}</span></div>
                <div class="qd-f"><span class="qd-f__l">Vendedor</span><span class="qd-ro"><b>{{ $sellerName }}</b></span></div>
                <span class="qd-note">El contacto se elige aquí (F4); al elegir cliente se pone su contacto principal. Sin contacto, el PDF va al correo del cliente.</span>
            </div>
        </section>

        <section class="qd-card">
            <div class="qd-card__h"><span>Negocio o lead ligado</span></div>
            <div class="qd-card__b">
                @if ($isCreate)
                    <div class="qd-radios" role="radiogroup" aria-label="Negocio" id="qdDealMode">
                        <label class="qd-rline"><input type="radio" name="_deal_mode" value="link" @checked($deal) @disabled($ro)>
                            <b>Ligar a un negocio abierto</b><span>La cotización aparece en el negocio del Embudo de Venta.</span></label>
                        <label class="qd-rline"><input type="radio" name="_deal_mode" value="none" @checked(! $deal) @disabled($ro)>
                            <b>Sin negocio</b><span>Solo la cotización; «Dar seguimiento» lo crea después.</span></label>
                    </div>
                    <div class="qd-fw" id="fld-deal_id" data-field="deal_id" data-tab="interlocutor">
                        <x-sap.f4-field class="qd-f" id="f4-deal_id" name="deal_id" label="Negocio abierto" entity="deals" :url="$f4('deals')"
                            :value="$deal['id'] ?? null" :display="$deal ? trim(($deal['folio'] ?? '') . ' · ' . ($deal['name'] ?? ''), ' ·') : null"
                            :params="$custParams" :disabled="$ro" placeholder="Elegir… (F4)" title="Seleccionar negocio abierto" clear-label="Limpiar negocio" />
                    </div>
                @elseif ($deal)
                    <div class="qd-fixed">
                        <b class="qd-mono">{{ $deal['folio'] }}</b> · {{ $deal['name'] }}
                        <span class="qd-chip" data-tone="{{ $deal['status'] === 'won' ? 'ok' : ($deal['status'] === 'lost' ? 'bad' : 'info') }}"><span class="qd-chip__dot"></span>{{ $deal['stage'] ?: $deal['status'] }}</span>
                    </div>
                    <span class="qd-note">Negocio ligado: no se cambia desde la cotización.</span>
                @else
                    <span class="qd-muted">Sin negocio ligado. «Dar seguimiento» lo crea en la Bandeja de leads.</span>
                @endif
            </div>
        </section>
    </div>
</section>
