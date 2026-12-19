{{-- Recolecciones v2 · paneles de la ficha (Logistica-pickups.dc.html). Variables de PickupsV2\FichaController::render. --}}
@php
    $F = 'admin.logistics-v2.partials._field';
    $types = \App\Http\Controllers\Backend\PickupsV2\PickupCatalog::TYPE_LABELS;
    $fmtQty = fn ($q) => $q === null || $q === '' ? '' : rtrim(rtrim(number_format((float) $q, 2, '.', ''), '0'), '.');
@endphp

{{-- ===== General ===== --}}
<div class="pyf-secs" data-sap-tab-panel="general">
    <section class="pyf-sec pyf-sec--main" aria-label="Qué y con quién">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Qué y con quién</span></div>
        <div class="pyf-grid">
            @include($F, ['fid' => 'type', 'label' => 'Tipo', 'type' => 'select', 'req' => true, 'tab' => 'general', 'value' => $p->type, 'options' => $types, 'ro' => $ro,
                'hint' => 'Requisiciones: entregar o recoger pedidos de clientes · Material: con proveedores'])
            @include($F, ['fid' => 'customer_id', 'label' => 'Cliente', 'type' => 'select', 'tab' => 'general', 'value' => (string) $p->customer_id, 'options' => $customers, 'ro' => $ro])
            @include($F, ['fid' => 'supplier_id', 'label' => 'Proveedor', 'type' => 'select', 'tab' => 'general', 'value' => (string) $p->supplier_id, 'options' => $suppliers, 'ro' => $ro])
            @include($F, ['fid' => 'contact_name', 'label' => 'Contacto', 'tab' => 'general', 'maxlength' => 160, 'value' => $p->contact_name, 'ro' => $ro])
            @include($F, ['fid' => 'contact_phone', 'label' => 'Teléfono', 'tab' => 'general', 'mono' => true, 'maxlength' => 20, 'inputmode' => 'tel', 'value' => $p->contact_phone, 'ro' => $ro, 'hint' => $ro ? '' : '10 dígitos'])
            @include($F, ['fid' => 'address', 'label' => 'Dirección de recolección', 'type' => 'area', 'req' => true, 'full' => true, 'tab' => 'general', 'maxlength' => 1000, 'value' => $p->address, 'ro' => $ro])
            @include($F, ['fid' => 'notes', 'label' => 'Notas', 'type' => 'area', 'full' => true, 'tab' => 'general', 'maxlength' => 3000, 'value' => $p->notes, 'ro' => $ro])
        </div>
    </section>
    <section class="pyf-sec pyf-sec--side" aria-label="Programación">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Programación</span></div>
        <div class="pyf-grid pyf-grid--1">
            @include($F, ['fid' => 'scheduled_date', 'label' => 'Fecha programada', 'type' => 'date', 'req' => true, 'tab' => 'general', 'value' => $p->scheduled_date, 'ro' => $ro])
            @include($F, ['fid' => 'time_window', 'label' => 'Ventana de horario', 'tab' => 'general', 'mono' => true, 'maxlength' => 20, 'placeholder' => '09:00 - 13:00', 'value' => $p->time_window, 'ro' => $ro])
            @include($F, ['fid' => 'driver_user_id', 'label' => 'Chofer', 'type' => 'select', 'tab' => 'general', 'value' => (string) $p->driver_user_id, 'options' => $drivers, 'ro' => $ro])
            @include($F, ['fid' => 'carrier_id', 'label' => 'Paquetería', 'type' => 'select', 'tab' => 'general', 'value' => (string) $p->carrier_id, 'options' => $carriers, 'ro' => $ro, 'hint' => $ro ? '' : 'Si la recoge una paquetería en lugar del chofer'])
        </div>
        @unless ($create)
            @include('admin.logistics-v2.partials._kv', ['rows' => [
                ['Creó', $p->createdBy ? \App\Support\LogisticsV2\Grid::userName($p->createdBy) : '—'],
                ['Registrada', \App\Support\SapDate::dt($p->created_at)],
            ]])
        @endunless
    </section>
</div>

{{-- ===== Partidas ===== --}}
<div class="pyf-secs" data-sap-tab-panel="partidas" hidden>
    <section class="pyf-sec pyf-sec--wide" aria-label="Partidas">
        <div class="pyf-sec__h"><span class="pyf-sec__t">Qué se recolecta</span><span class="pyf-sec__meta" data-items-count>{{ count($items) }} partidas</span></div>
        @if (! $ro)
            <div class="lgx-upload">
                <div class="pyf-fld" data-fid="sales_order_id" data-tab="partidas" style="min-width:320px">
                    <label class="pyf-fld__l" for="fld-sales_order_id">Requisición de venta</label>
                    <select id="fld-sales_order_id" name="sales_order_id" class="pyf-in" data-f4 data-f4-block data-f4-title="Seleccionar requisición">
                        @foreach ($orders as $ov => $ol)<option value="{{ $ov }}">{{ $ol }}</option>@endforeach
                    </select>
                </div>
                <button type="button" class="pyf-act" data-items-load data-url="{{ url('/admin/recolecciones/pedido/__ID__/partidas') }}">Cargar partidas pendientes</button>
                <button type="button" class="pyf-act" data-item-add>+ Agregar partida</button>
            </div>
        @endif
        <div class="pyf-tbl-wrap">
            <table class="pyf-tbl lgx-items" @if (! $ro) data-lgx-items @endif>
                <thead><tr><th class="lgx-items__n">#</th><th>Descripción</th><th style="width:100px">Cantidad</th><th style="width:110px">Unidad</th><th style="width:170px">Requisición</th>@if (! $ro)<th class="lgx-items__x"></th>@endif</tr></thead>
                <tbody>
                    @if ($ro)
                        @forelse ($items as $i => $it)
                            <tr><td class="lgx-items__n">{{ $i + 1 }}</td><td>{{ $it['description'] }}</td><td class="pyf-mono">{{ $fmtQty($it['quantity'] ?? null) }}</td><td>{{ $it['unit'] ?? '' }}</td>
                                <td class="pyf-mono">@if (! empty($it['sales_order_id']))<a class="pyf-lnk" href="{{ route('admin.sales-orders.show', $it['sales_order_id']) }}">{{ $it['order'] ?? ('#' . $it['sales_order_id']) }}</a>@else — @endif</td></tr>
                        @empty
                            <tr><td colspan="5" class="pyf-empty">Sin partidas.</td></tr>
                        @endforelse
                    @else
                        @foreach ($items as $i => $it)
                            <tr data-item>
                                <td class="lgx-items__n" data-item-n>{{ $i + 1 }}</td>
                                <td><input data-name="description" name="items[{{ $i }}][description]" value="{{ $it['description'] ?? '' }}" maxlength="255" aria-label="Descripción"></td>
                                <td><input data-name="quantity" name="items[{{ $i }}][quantity]" value="{{ $fmtQty($it['quantity'] ?? 1) }}" inputmode="decimal" aria-label="Cantidad"></td>
                                <td><input data-name="unit" name="items[{{ $i }}][unit]" value="{{ $it['unit'] ?? '' }}" maxlength="30" aria-label="Unidad"></td>
                                <td><input data-name="sales_order_id" type="hidden" name="items[{{ $i }}][sales_order_id]" value="{{ $it['sales_order_id'] ?? '' }}"><input data-name="product_id" type="hidden" name="items[{{ $i }}][product_id]" value="{{ $it['product_id'] ?? '' }}"><span class="pyf-mono">{{ ! empty($it['sales_order_id']) ? ($it['order'] ?? '#' . $it['sales_order_id']) : '—' }}</span></td>
                                <td class="lgx-items__x"><button type="button" class="lgx-items__del" data-item-del title="Quitar partida" aria-label="Quitar partida">×</button></td>
                            </tr>
                        @endforeach
                    @endif
                </tbody>
            </table>
            @if (! $ro)
                <template data-lgx-item-tpl>
                    <tr data-item>
                        <td class="lgx-items__n" data-item-n></td>
                        <td><input data-name="description" maxlength="255" aria-label="Descripción"></td>
                        <td><input data-name="quantity" value="1" inputmode="decimal" aria-label="Cantidad"></td>
                        <td><input data-name="unit" maxlength="30" aria-label="Unidad"></td>
                        <td><input data-name="sales_order_id" type="hidden"><input data-name="product_id" type="hidden"><span class="pyf-mono">—</span></td>
                        <td class="lgx-items__x"><button type="button" class="lgx-items__del" data-item-del title="Quitar partida" aria-label="Quitar partida">×</button></td>
                    </tr>
                </template>
            @endif
        </div>
        <span class="pyf-fld__msg" id="msg-items" role="alert" hidden></span>
    </section>
</div>

@unless ($create)
    {{-- ===== Evidencia ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="evidencia" hidden>
        <section class="pyf-sec pyf-sec--main" aria-label="Fotos de evidencia">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Fotos de evidencia</span><span class="pyf-sec__meta">{{ $p->evidences->count() }}</span></div>
            @if ($p->evidences->isEmpty())
                <p class="pyf-empty">Sin fotos todavía. El chofer las sube desde la captura móvil o agrégalas aquí.</p>
            @else
                <div class="lgx-tiles">
                    @foreach ($p->evidences as $ev)
                        <figure class="lgx-tile">
                            <a href="{{ $ev->url() }}" target="_blank" rel="noopener"><img src="{{ $ev->url() }}" alt="{{ $ev->caption ?: 'Evidencia ' . $loop->iteration }}" loading="lazy"></a>
                            <figcaption class="lgx-tile__b"><b>{{ $ev->caption ?: 'Foto ' . $loop->iteration }}</b><span>{{ \App\Support\SapDate::dt($ev->created_at) }}</span>
                                @if ($canDeleteEv)<button type="button" class="lgx-tile__x" data-lgx-post="{{ route('admin.pickups-v2.evidences.destroy', [$p->id, $ev->id]) }}" data-method="DELETE"
                                        data-confirm="Se quita la foto de la recolección." data-confirm-title="¿Eliminar la foto?" data-confirm-ok="Eliminar" data-danger>Eliminar</button>@endif
                            </figcaption>
                        </figure>
                    @endforeach
                </div>
            @endif
            @if ($canEdit)
                <div class="lgx-upload" data-lgx-upload data-url="{{ route('admin.pickups-v2.evidences.store', $p->id) }}">
                    <input type="file" accept="image/*" aria-label="Foto de evidencia">
                    <input type="text" data-upload-caption maxlength="255" placeholder="Pie de foto (opcional)" aria-label="Pie de foto">
                    <button type="button" class="pyf-act" data-upload-go>Subir foto</button>
                </div>
            @endif
        </section>
        <section class="pyf-sec pyf-sec--side" aria-label="Firma">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Firma de quien entrega</span></div>
            @if ($p->signed_at)
                <div class="lgx-sign"><img src="{{ $p->signature_data }}" alt="Firma de {{ $p->signed_by_name ?: 'quien entrega' }}"></div>
                @include('admin.logistics-v2.partials._kv', ['rows' => [['Firmó', $p->signed_by_name ?: '—'], ['Fecha', \App\Support\SapDate::dt($p->signed_at)]]])
            @else
                <p class="pyf-empty">Sin firma. Se captura en el celular del chofer («Captura móvil»).</p>
            @endif
        </section>
    </div>

    {{-- ===== Seguimiento ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="seguimiento" hidden>
        <section class="pyf-sec pyf-sec--main" aria-label="Actualizar estatus" data-lgx-status>
            <div class="pyf-sec__h"><span class="pyf-sec__t">Actualizar estatus</span><span class="pyf-sec__meta">Actual: {{ \App\Support\PickupStatus::label($p->status) }}</span></div>
            @if (! $next)
                <p class="pyf-empty">La recolección está {{ mb_strtolower(\App\Support\PickupStatus::label($p->status)) }}: ya no cambia de estatus.</p>
            @elseif (! $canEdit)
                <p class="pyf-empty">Tu rol no puede cambiar el estatus de la recolección.</p>
            @else
                <div class="pyf-grid">
                    <div class="pyf-fld" data-fid="st_status" data-tab="seguimiento">
                        <label class="pyf-fld__l" for="fld-st_status">Nuevo estatus</label>
                        <select id="fld-st_status" class="pyf-in" data-f4 data-f4-block data-st="status">
                            @foreach ($next as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                        </select>
                        <span class="pyf-fld__msg" id="msg-st_status" role="alert" hidden></span>
                    </div>
                    <div class="pyf-fld is-full" data-fid="st_note" data-tab="seguimiento">
                        <label class="pyf-fld__l" for="fld-st_note">Nota</label>
                        <textarea id="fld-st_note" class="pyf-in pyf-in--area" rows="2" maxlength="2000" data-st="note"></textarea>
                        <span class="pyf-fld__hint">Obligatoria para marcar incidencia</span>
                        <span class="pyf-fld__msg" id="msg-st_note" role="alert" hidden></span>
                    </div>
                </div>
                <div class="lgx-actrow"><button type="button" class="pyf-act lgx-act--pri" data-lgx-status-go>Cambiar estatus</button></div>
            @endif
        </section>
        <section class="pyf-sec pyf-sec--side" aria-label="Bitácora">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Bitácora</span><span class="pyf-sec__meta">{{ count($timeline) }}</span></div>
            @include('admin.logistics-v2.partials._timeline', ['items' => $timeline])
        </section>
    </div>

    {{-- ===== Movimientos (propuesta) ===== --}}
    <div class="pyf-secs" data-sap-tab-panel="movimientos" hidden>
        @include('admin.logistics-v2.partials._soon', ['title' => 'Movimientos de inventario', 'text' => 'Propuesta: al marcar «Recolectada» o «Entregada» registrar la entrada o salida de almacén de las partidas. Hoy la recolección no mueve inventario.'])
    </div>
@endunless
