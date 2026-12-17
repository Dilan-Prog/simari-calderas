{{-- Pestaña 6 · Servicio técnico: service_type_id, service_date, service_time, service_duration, service_technician_ids
     (chips; la lista de técnicos sustituye a las partidas mientras esta pestaña está activa), service_address_id y Servicio ID (service_page_id). --}}
@php
    $st = $q['service_type'] ?? null;
    $sp = $q['service_page'] ?? null;
    $tech = $q['technician'] ?? null;
    // Técnicos asignados (service_technician_ids); respaldo: el técnico único de antes (technician_user_id).
    $techList = array_values(array_filter((array) ($q['service_technicians'] ?? []), fn ($t) => ! empty($t['id'])));
    if (! $techList && $tech && ! empty($tech['id'])) {
        $techList = [['id' => $tech['id'], 'name' => $tech['name'] ?? ('Usuario #' . $tech['id']), 'code' => sprintf('U-%04d', $tech['id'])]];
    }
@endphp
<section class="qd-panel" data-qd-panel="servicio" id="qd-panel-servicio" role="tabpanel" aria-labelledby="qd-tab-servicio" @if ($activeTab !== 'servicio') hidden @endif>
    <div class="qd-grid" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1.5fr);">
        <section class="qd-card">
            <div class="qd-card__h"><span>Servicios en las partidas</span></div>
            <div class="qd-card__b">
                <ul class="qd-list" id="qdSvcLines"></ul>
                <span class="qd-note" id="qdSvcNote">Las partidas de servicio no entran a la requisición: generan un servicio técnico.</span>
                @if (! empty($u['createService']) && ! $isCreate)
                    <a class="qd-link" href="{{ $u['createService'] }}" data-sap-nav><svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 9a5 5 0 0 1 10 0M5 9h14M12 4v2.5M8.5 9.5a3.5 3.5 0 0 0 7 0M4 21v-1a5 5 0 0 1 5-5h6a5 5 0 0 1 5 5v1"/></svg> Generar servicio técnico desde esta cotización →</a>
                @endif
            </div>
        </section>

        <section class="qd-card">
            <div class="qd-card__h"><span>Servicio a programar al aceptar</span></div>
            <div class="qd-card__b">
                <div class="qd-grid" style="grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 3px 10px;">
                    <div class="qd-fw" id="fld-service_type_id" data-field="service_type_id" data-tab="servicio">
                        <x-sap.f4-field class="qd-f" id="f4-service_type_id" name="service_type_id" label="Tipo" entity="service-types" :url="$f4('service-types')"
                            :value="$st['id'] ?? null" :display="$st ? trim(($st['code'] ?? '') ? $st['code'] . ' · ' . $st['name'] : $st['name']) : null"
                            :disabled="$ro" :allow-create="! empty($perm['service_types'])" placeholder="Elegir… (F4)" title="Seleccionar tipo de servicio" clear-label="Limpiar tipo" />
                    </div>
                    <div class="qd-f" id="fld-service_date" data-field="service_date" data-tab="servicio">
                        <label for="qd-svcdate">Fecha tentativa</label>
                        @include('admin.quotes-v2.partials.date', ['name' => 'service_date', 'id' => 'qd-svcdate', 'title' => 'Fecha tentativa del servicio', 'value' => $q['service_date'] ?? null, 'disabled' => $ro])
                    </div>
                    <div class="qd-f" id="fld-service_time" data-field="service_time" data-tab="servicio">
                        <label for="qd-svctime">Hora y duración</label>
                        <span class="qd-inrow">
                            {{-- Hora: texto HH:MM con el selector propio (reloj → modal de hora y duración), en lugar del reloj nativo. --}}
                            <span class="sap-dp qd-tpwrap {{ $ro ? 'sap-dp--disabled' : '' }}">
                                <input id="qd-svctime" type="text" class="qd-in sap-dp__display" name="service_time" inputmode="numeric" maxlength="5" placeholder="HH:MM" autocomplete="off"
                                       value="{{ substr((string) ($q['service_time'] ?? ($isCreate ? '09:00' : '')), 0, 5) }}" title="Hora (24 h, HH:MM) · F4 abre el selector" @disabled($ro)>
                                <button type="button" class="sap-dp__btn" data-qd-tp tabindex="-1" @disabled($ro) aria-label="Elegir hora y duración (F4)" title="Elegir hora y duración (F4)">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                                </button>
                            </span>
                            <input id="qd-svcdur" class="qd-in" name="service_duration" maxlength="20" value="{{ $q['service_duration'] ?? ($isCreate ? '6 h' : '') }}" placeholder="Duración estimada" title="Duración estimada" @disabled($ro)>
                        </span>
                    </div>
                    {{-- Técnicos: solo lectura (chips); se asignan en la lista de técnicos (partials/techs, quotes-techs.js). --}}
                    <div class="qd-f" id="fld-service_technician_ids" data-field="service_technician_ids" data-tab="servicio">
                        <span class="qd-f__l" id="qdTechChipsL">Técnicos</span>
                        <div class="qd-techchips" id="qdTechChips" role="list" aria-labelledby="qdTechChipsL" title="Técnicos encargados · se asignan en la lista de técnicos de abajo">
                            @forelse ($techList as $t)
                                <span class="qd-techchip" role="listitem">{{ $t['name'] }}</span>
                            @empty
                                <span class="qd-techchips__none">Sin técnicos · márcalos en la lista de abajo</span>
                            @endforelse
                        </div>
                    </div>
                    <div class="qd-fw" id="fld-service_address_id" data-field="service_address_id" data-tab="servicio">
                        <x-sap.f4-field class="qd-f" id="f4-service_address_id" name="service_address_id" label="Dirección" entity="addresses" :url="$f4('addresses')"
                            :value="$q['service_address_id'] ?? null" :display="$q['service_address'] ?? (($q['service_address_id'] ?? null) ? 'Dirección #' . $q['service_address_id'] : null)"
                            :params="$custParams" :disabled="$ro" placeholder="Elegir… (F4)" title="Seleccionar dirección del servicio" clear-label="Limpiar dirección" />
                    </div>
                    <div class="qd-fw" id="fld-service_page_id" data-field="service_page_id" data-tab="servicio">
                        <x-sap.f4-field class="qd-f" id="f4-service_page_id" name="service_page_id" label="Servicio ID" entity="service-pages" :url="$f4('service-pages')"
                            :value="$sp['id'] ?? null" :display="$sp['label'] ?? null" :disabled="$ro" placeholder="Elegir… (F4)" title="Seleccionar Servicio ID" clear-label="Limpiar Servicio ID" />
                    </div>
                </div>
                <span class="qd-note">Hoy el servicio técnico se genera con «Generar Servicio» desde la cotización; estos datos lo preconfiguran.</span>
            </div>
        </section>
    </div>
</section>
