{{-- Pestaña 6 · Servicio técnico: service_type_id, service_date, service_time, service_duration, technician_user_id,
     service_address_id y Servicio ID (service_page_id). --}}
@php
    $st = $q['service_type'] ?? null;
    $sp = $q['service_page'] ?? null;
    $tech = $q['technician'] ?? null;
@endphp
<section class="qd-panel" data-qd-panel="servicio" id="qd-panel-servicio" role="tabpanel" aria-labelledby="qd-tab-servicio" @if ($activeTab !== 'servicio') hidden @endif>
    <div class="qd-grid" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1.5fr);">
        <section class="qd-card">
            <div class="qd-card__h"><span>Servicios en las partidas</span></div>
            <div class="qd-card__b">
                <ul class="qd-list" id="qdSvcLines"></ul>
                <span class="qd-note" id="qdSvcNote">Las partidas de servicio no entran al pedido: generan un servicio técnico.</span>
                @if (! empty($u['createService']) && ! $isCreate)
                    <a class="qd-link" href="{{ $u['createService'] }}" data-sap-nav>Generar servicio técnico desde esta cotización →</a>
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
                            <input id="qd-svctime" type="time" class="qd-in" name="service_time" value="{{ $q['service_time'] ?? ($isCreate ? '09:00' : '') }}" @disabled($ro)>
                            <input id="qd-svcdur" class="qd-in" name="service_duration" maxlength="20" value="{{ $q['service_duration'] ?? ($isCreate ? '6 h' : '') }}" placeholder="Duración estimada" title="Duración estimada" @disabled($ro)>
                        </span>
                    </div>
                    <div class="qd-fw" id="fld-technician_user_id" data-field="technician_user_id" data-tab="servicio">
                        <x-sap.f4-field class="qd-f" id="f4-technician_user_id" name="technician_user_id" label="Técnico" entity="technicians" :url="$f4('technicians')"
                            :value="$tech['id'] ?? null" :display="$tech['name'] ?? null" :disabled="$ro" placeholder="Elegir… (F4)" title="Seleccionar técnico" clear-label="Limpiar técnico" />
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
