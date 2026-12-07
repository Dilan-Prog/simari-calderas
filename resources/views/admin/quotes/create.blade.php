@extends(request()->boolean('embed') ? 'admin.layouts.embed' : 'admin.layouts.master')

@section('title', 'Nueva Cotización - Admin')

@push('styles')
@vite(['resources/css/admin-quotes.css'])
<style>
    /* Tiempo de entrega por partida (columna nueva; el CSS de Vite no se recompila aquí). */
    .products-table .col-lead { width: 130px; }
    .products-table .col-lead .cell-input { font-size: 12.5px; }
    @media (max-width: 768px) {
        .quotes-page--wizard .products-table td.col-lead { order: 6; grid-column: 1 / -1; }
        .quotes-page--wizard .products-table td.col-lead::before {
            content: "Tiempo de entrega"; display: block; margin-bottom: 4px; font-size: 11px; font-weight: 700;
            line-height: 1.3; letter-spacing: .4px; text-transform: uppercase; color: var(--aq-text-sec);
        }
    }
</style>

@endpush

@section('content')
<div class="quotes-page quotes-page--wizard">

    {{-- ── Header ─────────────────────────────────────── --}}
    <header class="quotes-header">
        <nav class="breadcrumb" aria-label="breadcrumb">
            <a href="{{ route('admin.quotes.index') }}">Cotizaciones</a>
            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
            <span>Nueva Cotización</span>
        </nav>

        <div class="quotes-header__title-row">
            <h1 class="quotes-header__title">Nueva Cotización</h1>
            <span class="folio-badge" title="El folio se asigna automáticamente al guardar">
                <svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/>
                    <path d="M14 2v6h6"/>
                </svg>
                COT-{{ date('Y') }}-XXXX
            </span>
        </div>
        <p class="quotes-header__subtitle">Completa los datos del receptor y agrega los productos o servicios a cotizar</p>
    </header>

    <form method="POST" action="{{ route('admin.quotes.store') }}" id="quoteForm">
        @csrf
        @php
            $embedMode = request()->boolean('embed') || old('embed');
            $dealIdValue = old('deal_id', request('deal_id'));
        @endphp
        @if($embedMode)<input type="hidden" name="embed" value="1">@endif
        @if($dealIdValue)<input type="hidden" name="deal_id" value="{{ $dealIdValue }}">@endif

        {{-- ════════════════════════════════════════════
             BARRA DE PROGRESO DEL WIZARD
        ════════════════════════════════════════════ --}}
        <div class="qwiz-bar">
            <div class="qwiz-step" data-qwiz-step-item="1">
                <span class="qwiz-step__circle">1</span>
                <span class="qwiz-step__label">Cliente</span>
            </div>
            <div class="qwiz-step-connector"></div>
            <div class="qwiz-step" data-qwiz-step-item="2">
                <span class="qwiz-step__circle">2</span>
                <span class="qwiz-step__label">Moneda y configuración</span>
            </div>
            <div class="qwiz-step-connector"></div>
            <div class="qwiz-step" data-qwiz-step-item="3">
                <span class="qwiz-step__circle">3</span>
                <span class="qwiz-step__label">Tipo de cotización</span>
            </div>
            <div class="qwiz-step-connector"></div>
            <div class="qwiz-step" data-qwiz-step-item="4">
                <span class="qwiz-step__circle">4</span>
                <span class="qwiz-step__label">Productos y servicios</span>
            </div>
        </div>

        {{-- ════════════════════════════════════════════
             PASO 1 — Cliente
        ════════════════════════════════════════════ --}}
        <div class="qwiz-step-panel" data-qwiz-step="1">
            <div class="quotes-card">
                <h2 class="quotes-card__header">Datos del Receptor</h2>

                {{-- Selector de cliente registrado --}}
                <div class="form-group">
                    <label class="form-label">Cliente registrado <span class="form-req">*</span></label>
                    <div class="client-select-wrap">
                        <input type="text" id="clientSearchInput" class="form-input"
                               value="{{ $prefillCustomer ? trim($prefillCustomer->first_name . ' ' . $prefillCustomer->last_name) . ($prefillCustomer->company ? ' — ' . $prefillCustomer->company : '') : '' }}"
                               placeholder="Escribe el nombre o empresa..."
                               autocomplete="off">
                        <div id="clientDropdown" class="client-dropdown" style="display:none">
                            @foreach($customers as $customer)
                                <div class="client-dropdown__item"
                                     data-id="{{ $customer->id }}"
                                     data-name="{{ trim($customer->first_name . ' ' . $customer->last_name) }}"
                                     data-company="{{ $customer->company ?? '' }}"
                                     data-email="{{ $customer->email ?? '' }}"
                                     data-phone="{{ $customer->phone ?? '' }}"
                                     data-rfc="{{ $customer->rfc ?? '' }}"
                                     data-tipo-persona="{{ $customer->tipo_persona ?? '' }}">
                                    <span class="client-dropdown__name">{{ $customer->company }}</span>
                                    @if($customer->company)
                                        <span class="client-dropdown__company">{{ trim($customer->first_name . ' ' . $customer->last_name) }}</span>
                                    @endif
                                </div>
                            @endforeach
                            <div class="client-dropdown__empty" style="display:none">Sin resultados</div>
                        </div>
                    </div>
                    <input type="hidden" name="customer_id" id="customerIdInput" value="{{ old('customer_id', $prefillCustomer->id ?? '') }}">
                    <span id="customerIdError" class="form-error" style="display:none">Debes seleccionar un cliente registrado.</span>
                    @error('customer_id')<span class="form-error">{{ $message }}</span>@enderror
                </div>

                <div class="form-group">
                    <label class="form-label">Nombre completo <span class="form-req">*</span></label>
                    <input type="text" name="guest_name" id="guestName" class="form-input {{ $errors->has('guest_name') ? 'is-invalid' : '' }}"
                           value="{{ old('guest_name', $prefillCustomer ? trim($prefillCustomer->first_name . ' ' . $prefillCustomer->last_name) : '') }}" required autocomplete="off"
                           placeholder="Nombre y apellidos del receptor">
                    @error('guest_name')<span class="form-error">{{ $message }}</span>@enderror
                </div>

                <div class="form-group">
                    <label class="form-label">Empresa</label>
                    <input type="text" name="guest_company" class="form-input"
                           value="{{ old('guest_company', $prefillCustomer->company ?? '') }}" placeholder="Razón social o nombre comercial">
                </div>

                <div class="form-grid">
                    <div class="form-group">
                        <label class="form-label">Correo electrónico</label>
                        <input type="email" name="guest_email" class="form-input {{ $errors->has('guest_email') ? 'is-invalid' : '' }}"
                               value="{{ old('guest_email', $prefillCustomer->email ?? '') }}" placeholder="correo@empresa.com">
                        @error('guest_email')<span class="form-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-group">
                        <label class="form-label">Teléfono</label>
                        <input type="text" name="guest_phone" class="form-input"
                               value="{{ old('guest_phone', $prefillCustomer->phone ?? '') }}" placeholder="+52 449 000 0000">
                    </div>
                </div>

                {{-- Datos fiscales --}}
                <div class="form-group--highlighted">
                    <span class="form-section-label">Datos Fiscales</span>
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">RFC</label>
                            <input type="text" name="guest_rfc" class="form-input"
                                   value="{{ old('guest_rfc', $prefillCustomer->rfc ?? '') }}" placeholder="XXXX000000XX0">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Válido hasta</label>
                            <input type="date" name="valid_until" class="form-input"
                                   value="{{ old('valid_until') }}">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Tiempo de entrega</label>
                            <input type="text" name="delivery_time" class="form-input" maxlength="150"
                                   value="{{ old('delivery_time') }}" placeholder="Ej. Inmediato, 2 a 3 semanas" list="quoteDeliveryOptions">
                            <datalist id="quoteDeliveryOptions">
                                <option value="Inmediato"><option value="1 a 2 días hábiles"><option value="3 a 5 días hábiles"><option value="1 a 2 semanas"><option value="2 a 3 semanas"><option value="4 a 6 semanas"><option value="Sobre pedido">
                            </datalist>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- ════════════════════════════════════════════
             PASO 2 — Moneda y configuración
        ════════════════════════════════════════════ --}}
        <div class="qwiz-step-panel" data-qwiz-step="2">
            <div class="quotes-card">
                <h2 class="quotes-card__header">Configuración</h2>

                {{-- Servicio ID: servicio web (página de servicio) al que corresponde la cotización. --}}
                <div class="form-group">
                    <label class="form-label">Servicio (web)</label>
                    @include('admin.service-migration._picker', ['value' => old('service_page_id')])
                    @error('service_page_id')<span class="form-error">{{ $message }}</span>@enderror
                    <span class="form-hint" style="font-size:11px;color:#6B7280;">Opcional. Es el Servicio ID que enlaza la cotización con la página de servicio.</span>
                </div>

                {{-- Moneda del documento + tipo de cambio USD→MXN editable
                     por cotización. El valor por defecto viene del tipo de
                     cambio global vigente (Products::exchangeRate()), pero
                     es un campo editable de verdad — se guarda tal cual lo
                     deje el usuario al momento de guardar. --}}
                <div class="form-group">
                    <label class="form-label">Moneda <span class="form-req">*</span></label>
                    <select name="currency" id="quoteCurrency" class="form-input {{ $errors->has('currency') ? 'is-invalid' : '' }}">
                        <option value="MXN" {{ old('currency', 'MXN') === 'MXN' ? 'selected' : '' }}>MXN — Peso mexicano</option>
                        <option value="USD" {{ old('currency') === 'USD' ? 'selected' : '' }}>USD — Dólar estadounidense</option>
                    </select>
                    @error('currency')<span class="form-error">{{ $message }}</span>@enderror
                </div>
                <div class="form-group">
                    <label class="form-label">Tipo de cambio (USD→MXN) <span class="form-req">*</span></label>
                    <input type="number" name="exchange_rate" id="quoteExchangeRate" class="form-input {{ $errors->has('exchange_rate') ? 'is-invalid' : '' }}"
                           value="{{ old('exchange_rate', $defaultExchangeRate) }}"
                           step="0.0001" min="0.01">
                    @error('exchange_rate')<span class="form-error">{{ $message }}</span>@enderror
                </div>
                <p class="form-hint" style="font-size:11px;color:#6B7280;margin:-6px 0 12px;">
                    Este tipo de cambio se usará para convertir los productos en dólares que agregues más adelante.
                </p>

                <div class="form-group">
                    <label class="form-label">IVA (%) <span class="form-req">*</span></label>
                    <input type="number" name="tax_rate" id="taxRate" class="form-input {{ $errors->has('tax_rate') ? 'is-invalid' : '' }}"
                           value="{{ old('tax_rate', 16) }}" step="0.01" min="0" max="100">
                    @error('tax_rate')<span class="form-error">{{ $message }}</span>@enderror
                </div>

                {{-- FIX: solo aplica cuando el cliente seleccionado es
                     persona moral (retiene ISR a quien le presta el
                     servicio, per LISR Art. 106). Deshabilitado por
                     defecto — clientSelect JS lo habilita/limpia según
                     data-tipo-persona del cliente elegido. --}}
                <div class="form-group">
                    <label class="form-label">Retención de ISR persona moral (%)</label>
                    <input type="number" name="isr_retention_rate" id="isrRetentionRate" class="form-input {{ $errors->has('isr_retention_rate') ? 'is-invalid' : '' }}"
                           value="{{ old('isr_retention_rate', 10) }}" step="0.01" min="0" max="100" disabled>
                    @error('isr_retention_rate')<span class="form-error">{{ $message }}</span>@enderror
                </div>

                <div class="form-group">
                    <label class="form-label">Notas internas</label>
                    <textarea name="notes" class="form-textarea" data-qhint
                              placeholder="Observaciones visibles solo para el equipo">{{ old('notes', $prefillNotes ?? '') }}</textarea>
                </div>

                @include('admin.quotes.partials._terms')
            </div>
        </div>

        {{-- ════════════════════════════════════════════
             PASO 3 — Tipo de cotización
        ════════════════════════════════════════════ --}}
        <div class="qwiz-step-panel" data-qwiz-step="3">
            <div class="quotes-card">
                <h2 class="quotes-card__header">Tipo de cotización</h2>
                <p class="qwiz-type-hint">Elige qué vas a cotizar. Esto determina qué buscador verás en el siguiente paso.</p>

                <div class="qwiz-type-cards">
                    <button type="button" class="qwiz-type-card" data-qwiz-type="products">
                        <svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                        <span class="qwiz-type-card__title">Solo productos</span>
                        <span class="qwiz-type-card__desc">Cotización basada únicamente en productos del catálogo.</span>
                    </button>
                    <button type="button" class="qwiz-type-card" data-qwiz-type="services">
                        <svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 12.5 8 15l2 2.5"/><path d="m14 12.5 2 2.5-2 2.5"/><rect width="18" height="18" x="3" y="3" rx="2"/></svg>
                        <span class="qwiz-type-card__title">Solo servicios</span>
                        <span class="qwiz-type-card__desc">Cotización basada únicamente en servicios (ServicePage).</span>
                    </button>
                    <button type="button" class="qwiz-type-card" data-qwiz-type="both">
                        <svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/><path d="m3 12 5 5L19 6"/></svg>
                        <span class="qwiz-type-card__title">Ambos</span>
                        <span class="qwiz-type-card__desc">Combina productos y servicios en la misma cotización.</span>
                    </button>
                </div>
                <span id="qwizTypeError" class="form-error" style="display:none">Selecciona un tipo de cotización para continuar.</span>
            </div>
        </div>

        {{-- ════════════════════════════════════════════
             PASO 4 — Productos y servicios + Resumen
        ════════════════════════════════════════════ --}}
        <div class="qwiz-step-panel" data-qwiz-step="4">
            <div class="quotes-layout">

                {{-- MAIN (columna izquierda) --}}
                <div class="quotes-main">
                    <div class="quotes-card">
                        <h2 class="quotes-card__header">Productos / Servicios</h2>

                        @error('items_json')
                        <div class="alert-error">
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                            </svg>
                            {{ $message }}
                        </div>
                        @enderror

                        <div class="products-toolbar">

                            {{-- Búsqueda inline de productos --}}
                            <details class="accordion-conditions" id="qwizProductAccordion" open>
                                <summary class="accordion-conditions__summary">Buscar productos</summary>
                                <div class="accordion-conditions__body">
                                    <div class="inline-product-search" id="inlineProductSearch">
                                        <div class="inline-product-search__input-wrap">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15"
                                                 viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                 stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"
                                                 class="inline-product-search__icon" aria-hidden="true">
                                                <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                                            </svg>
                                            <input type="text"
                                                   id="inlineProductInput"
                                                   class="inline-product-search__input"
                                                   placeholder="Buscar por nombre, SKU, marca o categoría..."
                                                   autocomplete="off">
                                            <button type="button"
                                                    class="inline-product-search__clear"
                                                    id="inlineProductClear"
                                                    style="display:none"
                                                    aria-label="Limpiar búsqueda">✕</button>
                                        </div>

                                        <div class="inline-product-search__dropdown"
                                             id="inlineProductDropdown"
                                             style="display:none">
                                            <div class="inline-product-search__loading"
                                                 id="inlineProductLoading"
                                                 style="display:none">
                                                <span class="inline-product-search__spinner"></span>
                                                Buscando productos...
                                            </div>
                                            <div class="inline-product-search__empty"
                                                 id="inlineProductEmpty"
                                                 style="display:none">
                                                Sin resultados para "<span id="inlineProductEmptyQuery"></span>"
                                            </div>
                                            {{-- FIX: /admin/* wraps every route (incl. este buscador AJAX) con el
                                                 middleware 'auth' de Laravel además del 'permission' propio — si la
                                                 sesión expira, 'auth' responde 401 real (no 419) porque fetch()
                                                 cuenta como petición AJAX. Antes ese 401 se tragaba en el catch()
                                                 de fetchProducts() y esta caja mostraba "Sin resultados", ocultando
                                                 la causa real. --}}
                                            <div class="inline-product-search__empty"
                                                 id="inlineProductAuthError"
                                                 style="display:none">
                                                Tu sesión expiró. Recarga la página para seguir buscando productos.
                                            </div>
                                            <ul class="inline-product-search__list" id="inlineProductList"></ul>
                                        </div>
                                    </div>
                                </div>
                            </details>

                            {{-- Búsqueda inline de servicios (ServicePage) --}}
                            <details class="accordion-conditions" id="qwizServiceAccordion" open>
                                <summary class="accordion-conditions__summary">Buscar servicios</summary>
                                <div class="accordion-conditions__body">
                                    <div class="inline-product-search" id="inlineServiceSearch">
                                        <div class="inline-product-search__input-wrap">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15"
                                                 viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                 stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"
                                                 class="inline-product-search__icon" aria-hidden="true">
                                                <circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>
                                            </svg>
                                            <input type="text"
                                                   id="inlineServiceInput"
                                                   class="inline-product-search__input"
                                                   placeholder="Buscar servicio por nombre..."
                                                   autocomplete="off">
                                            <button type="button"
                                                    class="inline-product-search__clear"
                                                    id="inlineServiceClear"
                                                    style="display:none"
                                                    aria-label="Limpiar búsqueda">✕</button>
                                        </div>

                                        <div class="inline-product-search__dropdown"
                                             id="inlineServiceDropdown"
                                             style="display:none">
                                            <div class="inline-product-search__empty"
                                                 id="inlineServiceEmpty"
                                                 style="display:none">
                                                Sin resultados para "<span id="inlineServiceEmptyQuery"></span>"
                                            </div>
                                            <div class="inline-product-search__empty"
                                                 id="inlineServiceAuthError"
                                                 style="display:none">
                                                Tu sesión expiró. Recarga la página para seguir buscando servicios.
                                            </div>
                                            <ul class="inline-product-search__list" id="inlineServiceList"></ul>
                                        </div>
                                    </div>
                                </div>
                            </details>

                            <button type="button" class="btn-add-row" onclick="QuoteForm.addFreeRow()">
                                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15"
                                     viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                     stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"
                                     aria-hidden="true">
                                    <path d="M12 5v14"/><path d="M5 12h14"/>
                                </svg>
                                Agregar línea libre
                            </button>

                            {{-- Vista previa del PDF con los datos sin guardar (public/js/quotes.js → admin.quotes.pdf-draft) --}}
                            <button type="button" class="btn-outline qpdf-preview-btn" data-qpdf-preview="{{ route('admin.quotes.pdf-draft') }}" title="Abre en una pestaña nueva el PDF con los datos actuales, sin guardar">
                                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><circle cx="11.5" cy="14.5" r="2.5"/><path d="m13.3 16.3 1.7 1.7"/></svg>
                                Vista previa PDF
                            </button>
                        </div>

                        <div class="products-table-wrap">
                            <table class="products-table">
                                <thead>
                                    <tr>
                                        <th class="col-num">#</th>
                                        <th class="col-name">Producto / Descripción</th>
                                        <th class="col-sku">SKU</th>
                                        <th class="col-qty">Cant.</th>
                                        <th class="col-lead" title="Tiempo de entrega de cada partida">Entrega</th>
                                        <th class="col-price">Precio Unit.</th>
                                        <th class="col-disc">Desc. %</th>
                                        <th class="col-total">Subtotal</th>
                                        <th class="col-del"></th>
                                    </tr>
                                </thead>
                                <tbody id="itemsTableBody">
                                    <tr id="emptyRow" class="products-table-empty">
                                        <td colspan="9">Agrega productos usando los botones de arriba</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <input type="hidden" name="items_json" id="itemsJson">
                    </div>
                </div>

                {{-- SIDEBAR (columna derecha) --}}
                <aside class="summary-panel">
                    <div class="quotes-card">
                        <h2 class="quotes-card__header">Resumen</h2>

                        <div class="summary-totals">
                            <div class="summary-totals__row">
                                <span>Subtotal</span>
                                <span id="displaySubtotal">$0.00</span>
                            </div>
                            <div class="summary-totals__row">
                                <span>Descuento global</span>
                                <span>
                                    <input type="number" name="discount_total" id="discountTotal"
                                           class="discount-input"
                                           value="{{ old('discount_total', 0) }}"
                                           min="0" step="0.01" placeholder="0.00">
                                </span>
                            </div>
                            <div class="summary-totals__row">
                                <span>IVA (<span id="displayTaxRate">16</span>%)</span>
                                <span id="displayTaxTotal">$0.00</span>
                            </div>
                            <div class="summary-totals__row" id="displayRetentionRow" style="display:none">
                                <span>Retención ISR (<span id="displayRetentionRate">0</span>%)</span>
                                <span id="displayRetentionTotal">-$0.00</span>
                            </div>
                        </div>

                        <div class="summary-total-block">
                            <span class="summary-total-block__label">Total</span>
                            <span class="summary-total-block__amount" id="displayTotal">$0.00</span>
                        </div>
                        <p class="iva-note">IVA incluido</p>

                        <button type="submit" class="btn-primary btn-primary--full">
                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/>
                                <polyline points="17 21 17 13 7 13 7 21"/>
                                <polyline points="7 3 7 8 15 8"/>
                            </svg>
                            Guardar Cotización
                        </button>
                        <button type="button" class="btn-outline qpdf-preview-btn qpdf-preview-btn--full" data-qpdf-preview="{{ route('admin.quotes.pdf-draft') }}">
                            <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><circle cx="11.5" cy="14.5" r="2.5"/><path d="m13.3 16.3 1.7 1.7"/></svg>
                            Vista previa PDF
                        </button>
                        <p class="qpdf-preview-note">Se abre en una pestaña nueva con los datos actuales; no guarda la cotización.</p>
                        @if(!$embedMode)<a href="{{ route('admin.quotes.index') }}" class="btn-cancel">Cancelar</a>@endif
                    </div>
                </aside>
            </div>
        </div>

        {{-- ════════════════════════════════════════════
             FOOTER DEL WIZARD
        ════════════════════════════════════════════ --}}
        <div class="qwiz-footer">
            <button type="button" id="qwizBackBtn" class="qwiz-btn--ghost">
                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                Atrás
            </button>
            <button type="button" id="qwizNextBtn" class="qwiz-btn--primary">
                Siguiente
                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
            </button>
            {{-- Solo móvil (≤768px, ver admin-quotes.css): total en vivo + acción
                 principal en la barra fija inferior del paso 4. En escritorio
                 permanecen ocultos y se usa el botón del panel "Resumen". --}}
            <div class="qwiz-footer__total">
                <span class="qwiz-footer__total-label">Total</span>
                <strong class="qwiz-footer__total-amount" id="qwizFooterTotal">$0.00</strong>
            </div>
            <button type="submit" class="qwiz-btn--primary qwiz-footer__submit">
                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                Guardar
            </button>
        </div>
    </form>

    {{-- ════════════════════════════════════════════
         MODAL DE CONFIRMACIÓN AL RETROCEDER
    ════════════════════════════════════════════ --}}
    <div class="qwiz-confirm-backdrop">
        <div class="qwiz-confirm-modal">
            <p>Si regresas, se perderán los productos y servicios que ya agregaste. ¿Continuar?</p>
            <div class="qwiz-confirm-modal__actions">
                <button type="button" id="qwizConfirmNo" class="qwiz-btn--ghost">Cancelar</button>
                <button type="button" id="qwizConfirmYes" class="qwiz-btn--primary">Continuar</button>
            </div>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script src="{{ asset('js/quotes.js') }}?v={{ @filemtime(public_path('js/quotes.js')) }}"></script>
<script>
window.ADMIN_QUOTES_CONFIG = {
    searchUrl: "{{ route('admin.quotes.search-products') }}",
    searchServicesUrl: "{{ route('admin.quotes.search-services') }}"
};

// ── Inline product search ────────────────────────────────
(function () {
    const input    = document.getElementById('inlineProductInput');
    const dropdown = document.getElementById('inlineProductDropdown');
    const list     = document.getElementById('inlineProductList');
    const loading  = document.getElementById('inlineProductLoading');
    const empty    = document.getElementById('inlineProductEmpty');
    const emptyQ   = document.getElementById('inlineProductEmptyQuery');
    const authError = document.getElementById('inlineProductAuthError');
    const clearBtn = document.getElementById('inlineProductClear');
    const SEARCH_URL = window.ADMIN_QUOTES_CONFIG.searchUrl;

    let debounceTimer = null;
    let currentQuery  = '';

    function showLoading() {
        loading.style.display   = 'flex';
        empty.style.display     = 'none';
        authError.style.display = 'none';
        list.style.display      = 'none';
        dropdown.style.display  = 'block';
    }

    function showResults(items) {
        loading.style.display   = 'none';
        authError.style.display = 'none';
        if (items.length === 0) {
            empty.style.display    = 'flex';
            emptyQ.textContent     = currentQuery;
            list.style.display     = 'none';
        } else {
            empty.style.display    = 'none';
            list.style.display     = 'block';
            renderItems(items);
        }
    }

    // FIX: sesión expirada durante la búsqueda — antes fetchProducts()
    // se tragaba el 401 y esto caía en showResults([]), mostrando
    // "Sin resultados" (falso). Ahora se distingue explícitamente.
    function showAuthExpired() {
        loading.style.display   = 'none';
        empty.style.display     = 'none';
        list.style.display      = 'none';
        authError.style.display = 'flex';
    }

    function hideDropdown() {
        dropdown.style.display = 'none';
        list.innerHTML = '';
    }

    function formatPrice(n) {
        return '$' + parseFloat(n).toLocaleString('es-MX', {
            minimumFractionDigits: 2, maximumFractionDigits: 2
        });
    }

    function esc(s) {
        return String(s ?? '').replace(/&/g,'&amp;').replace(/"/g,'&quot;')
                              .replace(/</g,'&lt;').replace(/>/g,'&gt;');
    }

    function renderItems(products) {
        list.innerHTML = '';
        products.forEach(p => {
            const hasStock = p.stock > 0;
            const li = document.createElement('li');
            li.className = 'inline-product-search__item' + (!hasStock ? ' is-out-of-stock' : '');
            const imgSrc = p.image_url ? esc(p.image_url) : '';
            li.innerHTML = `
                <div class="inline-product-search__item-img">
                    ${imgSrc
                        ? `<img src="${imgSrc}" alt="${esc(p.name)}" onerror="this.onerror=null;this.style.display='none';">`
                        : `<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>`
                    }
                </div>
                <div class="inline-product-search__item-info">
                    <span class="inline-product-search__item-name">${esc(p.name)}</span>
                    <span class="inline-product-search__item-sku">SKU: ${esc(p.sku)}</span>
                    <span class="inline-product-search__item-meta">
                        ${[p.category, p.brand].filter(Boolean).map(esc).join(' · ')}
                    </span>
                </div>
                <div class="inline-product-search__item-right">
                    <div class="inline-product-search__item-stock ${hasStock ? 'in-stock' : 'out-of-stock'}">
                        ${hasStock ? p.stock + ' disponibles' : 'Sin stock'}
                    </div>
                    <div class="inline-product-search__item-price">${formatPrice(p.price)}</div>
                    <button type="button"
                            class="inline-product-search__add-btn"
                            aria-label="Agregar ${esc(p.name)}">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                             viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 5v14"/><path d="M5 12h14"/>
                        </svg>
                    </button>
                </div>`;

            li.querySelector('.inline-product-search__add-btn')
              .addEventListener('click', () => {
                  QuoteForm.addRow(p);
                  input.value = '';
                  clearBtn.style.display = 'none';
                  hideDropdown();
                  input.focus();
              });

            list.appendChild(li);
        });
    }

    async function fetchProducts(query) {
        try {
            const url = new URL(SEARCH_URL, window.location.origin);
            url.searchParams.set('q', query);
            // Moneda y tipo de cambio ACTUALES del formulario (no el global)
            // para que el backend convierta cada producto USD por línea.
            const currencyEl = document.getElementById('quoteCurrency');
            const rateEl      = document.getElementById('quoteExchangeRate');
            if (currencyEl) url.searchParams.set('currency', currencyEl.value);
            if (rateEl && rateEl.value) url.searchParams.set('exchange_rate', rateEl.value);
            const res  = await fetch(url.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (res.status === 401) return 'AUTH_EXPIRED';
            if (!res.ok) throw new Error('Server error');
            const data = await res.json();
            return Array.isArray(data) ? data : (data.data ?? []);
        } catch {
            return [];
        }
    }

    input.addEventListener('input', function () {
        const q = this.value.trim();
        clearBtn.style.display = q ? 'block' : 'none';
        clearTimeout(debounceTimer);

        if (q.length < 2) { hideDropdown(); return; }

        currentQuery = q;
        showLoading();
        debounceTimer = setTimeout(async () => {
            const products = await fetchProducts(q);
            if (currentQuery !== q) return;
            if (products === 'AUTH_EXPIRED') showAuthExpired();
            else showResults(products);
        }, 300);
    });

    clearBtn.addEventListener('click', () => {
        input.value = '';
        clearBtn.style.display = 'none';
        hideDropdown();
        input.focus();
    });

    document.addEventListener('click', (e) => {
        if (!e.target.closest('#inlineProductSearch')) hideDropdown();
    });

    input.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') { hideDropdown(); input.blur(); }
    });
})();

// ── Buscador inline de servicios (ServicePage) ──────────
(function () {
    const input    = document.getElementById('inlineServiceInput');
    const dropdown = document.getElementById('inlineServiceDropdown');
    const list     = document.getElementById('inlineServiceList');
    const empty    = document.getElementById('inlineServiceEmpty');
    const emptyQ   = document.getElementById('inlineServiceEmptyQuery');
    const authError = document.getElementById('inlineServiceAuthError');
    const clearBtn = document.getElementById('inlineServiceClear');
    const SEARCH_URL = window.ADMIN_QUOTES_CONFIG.searchServicesUrl;

    let debounceTimer = null;
    let currentQuery  = '';

    function showResults(items) {
        authError.style.display = 'none';
        if (items.length === 0) {
            empty.style.display = 'flex';
            emptyQ.textContent  = currentQuery;
            list.style.display  = 'none';
        } else {
            empty.style.display = 'none';
            list.style.display  = 'block';
            renderItems(items);
        }
        dropdown.style.display = 'block';
    }

    // FIX: mismo caso que en el buscador de productos — 'auth' devuelve
    // 401 real cuando la sesión expira, antes se ocultaba como "Sin
    // resultados".
    function showAuthExpired() {
        empty.style.display     = 'none';
        list.style.display      = 'none';
        authError.style.display = 'flex';
        dropdown.style.display  = 'block';
    }

    function hideDropdown() {
        dropdown.style.display = 'none';
        list.innerHTML = '';
    }

    function formatPrice(n) {
        return '$' + parseFloat(n).toLocaleString('es-MX', {
            minimumFractionDigits: 2, maximumFractionDigits: 2
        });
    }

    function esc(s) {
        return String(s ?? '').replace(/&/g,'&amp;').replace(/"/g,'&quot;')
                              .replace(/</g,'&lt;').replace(/>/g,'&gt;');
    }

    function renderItems(services) {
        list.innerHTML = '';
        services.forEach(s => {
            const li = document.createElement('li');
            li.className = 'inline-product-search__item';
            const imgSrc = s.image_url ? esc(s.image_url) : '';
            li.innerHTML = `
                <div class="inline-product-search__item-img">
                    ${imgSrc
                        ? `<img src="${imgSrc}" alt="${esc(s.name)}" onerror="this.onerror=null;this.style.display='none';">`
                        : `<svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10 12.5 8 15l2 2.5"/><path d="m14 12.5 2 2.5-2 2.5"/><rect width="18" height="18" x="3" y="3" rx="2"/></svg>`
                    }
                </div>
                <div class="inline-product-search__item-info">
                    <span class="inline-product-search__item-name">${esc(s.name)}</span>
                    <span class="inline-product-search__item-sku">Servicio</span>
                </div>
                <div class="inline-product-search__item-right">
                    <div class="inline-product-search__item-price">${formatPrice(s.price)}</div>
                    <button type="button"
                            class="inline-product-search__add-btn"
                            aria-label="Agregar ${esc(s.name)}">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16"
                             viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 5v14"/><path d="M5 12h14"/>
                        </svg>
                    </button>
                </div>`;

            li.querySelector('.inline-product-search__add-btn')
              .addEventListener('click', () => {
                  QuoteForm.addServiceRow(s);
                  input.value = '';
                  clearBtn.style.display = 'none';
                  hideDropdown();
                  input.focus();
              });

            list.appendChild(li);
        });
    }

    async function fetchServices(query) {
        try {
            const url = new URL(SEARCH_URL, window.location.origin);
            url.searchParams.set('q', query);
            const res  = await fetch(url.toString(), {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (res.status === 401) return 'AUTH_EXPIRED';
            if (!res.ok) throw new Error('Server error');
            const data = await res.json();
            return Array.isArray(data) ? data : (data.data ?? []);
        } catch {
            return [];
        }
    }

    input.addEventListener('input', function () {
        const q = this.value.trim();
        clearBtn.style.display = q ? 'block' : 'none';
        clearTimeout(debounceTimer);

        if (q.length < 2) { hideDropdown(); return; }

        currentQuery = q;
        debounceTimer = setTimeout(async () => {
            const services = await fetchServices(q);
            if (currentQuery !== q) return;
            if (services === 'AUTH_EXPIRED') showAuthExpired();
            else showResults(services);
        }, 300);
    });

    clearBtn.addEventListener('click', () => {
        input.value = '';
        clearBtn.style.display = 'none';
        hideDropdown();
        input.focus();
    });

    document.addEventListener('click', (e) => {
        if (!e.target.closest('#inlineServiceSearch')) hideDropdown();
    });

    input.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') { hideDropdown(); input.blur(); }
    });
})();

// ── Buscador de cliente registrado ──────────────────────
(function () {
    const searchInput = document.getElementById('clientSearchInput');
    const dropdown    = document.getElementById('clientDropdown');
    const items       = Array.from(dropdown.querySelectorAll('.client-dropdown__item'));
    const emptyMsg    = dropdown.querySelector('.client-dropdown__empty');

    function filterItems(q) {
        q = q.toLowerCase().trim();
        let visible = 0;
        items.forEach(item => {
            const name    = item.dataset.name.toLowerCase();
            const company = item.dataset.company.toLowerCase();
            const match   = !q || name.includes(q) || company.includes(q);
            item.style.display = match ? '' : 'none';
            if (match) visible++;
        });
        emptyMsg.style.display = visible === 0 ? '' : 'none';
    }

    searchInput.addEventListener('focus', () => {
        filterItems(searchInput.value);
        dropdown.style.display = 'block';
    });

    searchInput.addEventListener('input', () => {
        filterItems(searchInput.value);
        dropdown.style.display = 'block';
    });

    document.addEventListener('click', (e) => {
        if (!e.target.closest('.client-select-wrap')) {
            dropdown.style.display = 'none';
        }
    });

    // Misma lógica para el clic en el buscador y para el prellenado al cargar.
    function selectClient(item) {
        // Rellenar campos del receptor (copia editable, no referencia en vivo)
        document.getElementById('guestName').value                           = item.dataset.name;
        document.querySelector('[name="guest_company"]').value               = item.dataset.company;
        document.querySelector('[name="guest_email"]').value                 = item.dataset.email;
        document.querySelector('[name="guest_phone"]').value                 = item.dataset.phone;
        document.querySelector('[name="guest_rfc"]').value                   = item.dataset.rfc;

        // Guardar el vínculo al cliente registrado
        document.getElementById('customerIdInput').value = item.dataset.id;
        document.getElementById('customerIdError').style.display = 'none';

        // Actualizar el buscador con el nombre seleccionado
        searchInput.value = item.dataset.name + (item.dataset.company ? ' — ' + item.dataset.company : '');
        dropdown.style.display = 'none';

        // FIX: Retención de ISR solo aplica a clientes persona moral —
        // se deshabilita y limpia para persona física (o sin cliente).
        var isrInput = document.getElementById('isrRetentionRate');
        if (isrInput) {
            var isMoral = item.dataset.tipoPersona === 'moral';
            isrInput.disabled = !isMoral;
            if (!isMoral) isrInput.value = '';
            if (window.QuoteForm) window.QuoteForm.calculateGlobalTotals();
        }
    }

    items.forEach(item => {
        item.addEventListener('click', () => selectClient(item));
    });

    // Prellenado: cliente indicado por ?customer_id= (p. ej. desde la Bandeja de leads).
    var prefillId = @json(isset($prefillCustomer) && $prefillCustomer ? (string) $prefillCustomer->id : null);
    if (prefillId) {
        var prefillItem = items.find(i => i.dataset.id === prefillId);
        if (prefillItem) selectClient(prefillItem);
    }
})();

// ── Validación: cotización requiere cliente registrado ──
(function () {
    const form = document.getElementById('quoteForm');
    const customerIdInput = document.getElementById('customerIdInput');
    const customerIdError = document.getElementById('customerIdError');

    form.addEventListener('submit', function (e) {
        if (!customerIdInput.value) {
            e.preventDefault();
            customerIdError.style.display = 'block';
            document.getElementById('clientSearchInput').scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    });
})();
</script>
@vite(['resources/js/admin-quotes.js'])
@vite(['resources/js/admin/wizard-core.js', 'resources/js/admin/quote-wizard.js'])
@endpush
