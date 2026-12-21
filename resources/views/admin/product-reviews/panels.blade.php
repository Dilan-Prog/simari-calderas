{{-- Reseñas de productos · panel de la ficha (diseño 2-ficha). Variables de ProductReviewsV2\FichaController::render.
     El contenido del cliente es de solo lectura; se edita solo la respuesta pública y el motivo (rechazar / ocultar). --}}
@php
    $KV = 'admin.logistics-v2.partials._kv';
    $TL = 'admin.logistics-v2.partials._timeline';
    $tones = ['ok' => ['#15803d', '#e6f4ea'], 'warn' => ['#a16207', '#fef3c7'], 'bad' => ['#b91c1c', '#fde8e8'], 'neu' => ['#4b5563', '#f0f1f3']];
    $st = $tones[$r->statusTone()] ?? $tones['neu'];
    $motivos = \App\Support\ProductReviews::MOTIVOS;
    $deliveredAt = $item['delivered_at'] ?? null;
@endphp

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/product-reviews.css') }}?v={{ @filemtime(public_path('css/admin/sap/product-reviews.css')) }}">
@endpush

<div class="pyf-secs rvf" data-sap-tab-panel="general" data-rv-ficha data-moderate-url="{{ $moderateUrl }}" data-store-url="{{ $storeUrl }}" data-can-edit="{{ $canEdit ? '1' : '0' }}">
    <section class="pyf-sec pyf-sec--main rvf-main" aria-label="Reseña">
        <div class="rvf-title">
            <span class="rvf-pill" style="color: {{ $st[0] }}; background: {{ $st[1] }};">{{ $r->statusLabel() }}</span>
            <span class="rvf-verified">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/></svg>
                Compra verificada
            </span>
        </div>
        <div class="rvf-rating">
            <span class="rvf-stars" role="img" aria-label="{{ $r->rating }} de 5 estrellas">@for ($i = 1; $i <= 5; $i++)<span class="{{ $i <= $r->rating ? 'is-on' : '' }}">★</span>@endfor</span>
            <b>{{ $r->rating }} de 5</b>
            <span class="rvf-muted">· {{ \App\Support\SapDate::d($r->created_at) }} · {{ $r->origin === 'cuenta' ? 'llegó desde Mi cuenta' : 'llegó por el enlace del pedido' }} {{ $number }}</span>
        </div>
        @if ($r->status_reason && in_array($r->status, ['rechazada', 'oculta'], true))
            <p class="rvf-reason">Motivo: <b>{{ $motivos[$r->status_reason] ?? $r->status_reason }}</b></p>
        @endif

        <div class="rvf-block">
            <span class="rvf-lbl">Título</span>
            <p class="rvf-titletxt">{{ $r->title ?: '(sin título)' }}</p>
        </div>
        <div class="rvf-block">
            <span class="rvf-lbl">Comentario del cliente <span class="rvf-muted">(no se edita: solo se publica, rechaza u oculta)</span></span>
            <div class="rvf-comment">{{ $r->body ?: '(sin comentario)' }}</div>
        </div>
        <div class="rvf-block">
            <span class="rvf-lbl">Fotos del cliente · {{ $r->photos->count() }}</span>
            @if ($r->photos->isEmpty())
                <p class="rvf-muted">El cliente no subió fotos.</p>
            @else
                <div class="rvf-photos">
                    @foreach ($r->photos as $p)
                        <a class="rvf-photo" href="{{ $p->url() }}" target="_blank" rel="noopener" title="Abrir la foto {{ $loop->iteration }} en otra pestaña">
                            <img src="{{ $p->url() }}" alt="Foto {{ $loop->iteration }} del cliente" loading="lazy">
                        </a>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="pyf-fld is-full rvf-block" id="respuesta" data-fid="reply" data-tab="general" data-label="Respuesta pública">
            <label class="rvf-lbl" for="fld-reply">Respuesta pública de Equiterm</label>
            <span class="rvf-muted rvf-hint">Se muestra debajo de la reseña, firmada como «Equiterm Industries».</span>
            <textarea id="fld-reply" name="reply" class="pyf-in pyf-in--area rvf-reply" rows="4" maxlength="2000" @if (! $canEdit) readonly @endif
                      placeholder="Escribe una respuesta amable y útil (opcional)…">{{ $r->reply }}</textarea>
            @if ($r->replied_at)<span class="rvf-muted rvf-hint">Respondida el {{ \App\Support\SapDate::dt($r->replied_at) }}</span>@endif
            <span class="pyf-fld__msg" id="msg-reply" role="alert" hidden></span>
        </div>

        @if ($canEdit)
            <div class="pyf-fld rvf-block rvf-motivo" data-fid="motivo" data-tab="general" data-label="Motivo">
                <label class="rvf-lbl" for="fld-motivo">Motivo (si rechazas u ocultas)</label>
                <select id="fld-motivo" name="motivo" class="pyf-in" data-f4 data-f4-block data-f4-title="Seleccionar motivo" aria-label="Motivo">
                    <option value="">Elige un motivo…</option>
                    @foreach ($motivos as $k => $l)
                        <option value="{{ $k }}" @selected($r->status_reason === $k)>{{ $l }}</option>
                    @endforeach
                </select>
                <span class="pyf-fld__msg" id="msg-motivo" role="alert" hidden></span>
            </div>
        @endif
    </section>

    <div class="rvf-side">
        <section class="pyf-sec pyf-sec--side" aria-label="Cliente">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Cliente</span></div>
            @include($KV, ['rows' => [
                ['Nombre a mostrar', $r->display_name],
                ['Cliente', $customerName ?: '—'],
                ['Correo', \App\Support\ProductReviews::maskEmail($r->customer->email ?? ($order['contact']['email'] ?? null))],
                ['Origen', $r->origin === 'cuenta' ? 'Mi cuenta' : 'Enlace del pedido'],
            ]])
        </section>
        <section class="pyf-sec pyf-sec--side" aria-label="Compra">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Compra</span></div>
            @include($KV, ['rows' => [
                ['Pedido', $number, null, \App\Http\Controllers\Backend\ProductReviewsV2\ListController::orderUrl($r)],
                ['Entregado', $deliveredAt ? \App\Support\SapDate::d($deliveredAt) : 'Sin entrega registrada'],
                ['Producto', trim(($r->product->name ?? '') . ' · ' . ($r->product->sku ?? ''), ' ·')],
                ['Cantidad', $item ? rtrim(rtrim(number_format($item['qty'], 2), '0'), '.') . ' ' . $item['unit'] : '—'],
            ]])
        </section>
        <section class="pyf-sec pyf-sec--side" aria-label="Producto en la tienda">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Producto en la tienda</span></div>
            @include($KV, ['rows' => array_values(array_filter([
                ['Promedio actual', $summary ? number_format($summary['avg'], 1) . ' de 5' : 'Sin reseñas publicadas'],
                ['Publicadas', (string) ($summary['count'] ?? 0)],
                $after ? ['Al aprobarla', $after] : null,
                $storeUrl ? ['Ficha', 'Abrir en la tienda ↗', null, $storeUrl] : null,
            ]))])
        </section>
        <section class="pyf-sec pyf-sec--side" aria-label="Historial">
            <div class="pyf-sec__h"><span class="pyf-sec__t">Historial</span></div>
            @include($TL, ['items' => $history, 'empty' => 'Sin movimientos todavía.'])
        </section>
    </div>
</div>

@push('scripts')
    <script src="{{ asset('js/admin/sap/product-reviews-ficha.js') }}?v={{ @filemtime(public_path('js/admin/sap/product-reviews-ficha.js')) }}"></script>
@endpush
