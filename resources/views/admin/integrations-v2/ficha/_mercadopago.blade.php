@php
    $toneFg = ['ok' => '#15803d', 'warn' => '#a16207', 'bad' => '#b91c1c'];
    $rowsApps = array_values(array_map(fn ($a) => ['url' => null, 'cells' => [
        ['v' => $a['name'], 'bold' => true], $a['shop_label'], $a['mode_label'], $a['visible'] ? 'Se muestra' : 'No se muestra',
        $a['ready'] ? ['v' => 'Claves completas', 'chip' => 'ok'] : ['v' => 'Falta ' . implode(' y ', $a['missing']), 'chip' => 'warn'],
    ]], $apps));
@endphp
<div class="pvf-panel" data-sap-tab-panel="resumen" @if ($activeTab !== 'resumen') hidden @endif>
    <div class="pvf-secs">
        <section class="pvf-sec pvf-sec--tables is-main">
            <x-sap.mini-table :table="['id' => 'mp-apps', 'title' => 'Aplicaciones de Mercado Pago', 'footTotals' => false,
                'columns' => [['label' => 'APLICACIÓN'], ['label' => 'QUÉ VE EL CLIENTE'], ['label' => 'MODO'], ['label' => 'EN LA TIENDA'], ['label' => 'CLAVES']], 'rows' => $rowsApps]" />
            <p class="lg-note">Cada aplicación tiene sus propias claves. La tienda solo muestra las que están completas.</p>
        </section>
        <section class="pvf-sec is-side">
            <div class="pvf-sec__head"><span class="pvf-sec__t">Pendientes</span></div>
            @forelse ($pending as [$pt, $ps, $ptone])
                <div class="iv2-pend"><b style="color: {{ $toneFg[$ptone] }}">{{ $pt }}</b><span>{{ $ps }}</span></div>
            @empty
                <div class="pvf-sec__empty">Nada pendiente.</div>
            @endforelse
        </section>
    </div>
</div>

@foreach ($apps as $role => $a)
    @php
        $tab = \App\Http\Controllers\Backend\IntegrationsV2\IntegrationsCatalog::MP_ROLES[$role][1];
        $order = $a['mode'] === 'live' ? ['live', 'sandbox'] : ['sandbox', 'live'];
    @endphp
    <div class="pvf-panel" data-sap-tab-panel="{{ $tab }}" @if ($activeTab !== $tab) hidden @endif>
        <div class="pvf-secs">
            <section class="pvf-sec is-main">
                <div class="pvf-sec__head"><span class="pvf-sec__t">Modo de {{ $a['name'] }}</span>
                    @if ($canEdit)<button type="button" class="sbtn iv2-btn" data-iv2-test="{{ $role }}">Probar conexión</button>@endif
                </div>
                <div class="pvf-form">
                    @include('admin.integrations-v2.ficha._field', ['k' => "{$role}.mode", 'l' => 'Modo activo', 'type' => 'select', 'req' => true, 'full' => true, 'value' => $a['mode'], 'options' => ['sandbox' => 'Pruebas (no se cobra dinero)', 'live' => 'Producción (cobros reales)']])
                </div>
                <div class="pvf-sec__note">«Probar conexión» usa las claves ya guardadas del modo activo y no hace ningún cobro.</div>
            </section>
            <section class="pvf-sec is-side">
                <div class="pvf-sec__head"><span class="pvf-sec__t">Estado</span></div>
                <div class="lg-kv iv2-kv">
                    <div class="lg-kv__row"><span class="lg-kv__k">Claves</span><span class="lg-kv__v" style="color: {{ $toneFg[$a['ready'] ? 'ok' : 'warn'] }}">{{ $a['ready'] ? 'Completas' : 'Falta ' . implode(' y ', $a['missing']) }}</span></div>
                    <div class="lg-kv__row"><span class="lg-kv__k">En la tienda</span><span class="lg-kv__v" style="color: {{ $toneFg[$a['visible'] ? 'ok' : 'warn'] }}">{{ $a['visible'] ? 'Se muestra como «' . $a['shop_label'] . '»' : 'No se muestra' }}</span></div>
                    <div class="lg-kv__row"><span class="lg-kv__k">Firma del webhook</span><span class="lg-kv__v" style="color: {{ $toneFg[$a['webhook'][1]] }}">{{ $a['webhook'][0] }}</span></div>
                    @if ($a['from_env'])<div class="lg-kv__row"><span class="lg-kv__k">Access Token en uso</span><span class="lg-kv__v">El del servidor (.env)</span></div>@endif
                </div>
            </section>
            @foreach ($order as $set)
                @php $has = $a['sets'][$set]['public_key'] !== '' || $a['sets'][$set]['token_hint']; @endphp
                <section class="pvf-sec is-main iv2-set">
                    <div class="pvf-sec__head"><span class="pvf-sec__t">{{ $set === 'live' ? 'Claves de producción' : 'Claves de prueba' }}</span>
                        <span class="pvf-sec__meta">{{ $set === $a['mode'] ? 'En uso' : 'Sin usar' }}</span>
                        @if ($canEdit && $has)<button type="button" class="sbtn iv2-btn is-danger" data-iv2-clear="{{ $role }}" data-which="{{ $set }}" data-what="las claves de {{ $set === 'live' ? 'producción' : 'prueba' }} de {{ $a['name'] }}">Quitar claves</button>@endif
                    </div>
                    <div class="pvf-form">
                        @include('admin.integrations-v2.ficha._field', ['k' => "{$role}.{$set}_public_key", 'l' => 'Public Key', 'mono' => true, 'full' => true, 'value' => $a['sets'][$set]['public_key'], 'hint' => $role === 'api' ? 'La usa el formulario de tarjeta de la tienda' : 'Checkout Pro cobra solo con el Access Token'])
                        @include('admin.integrations-v2.ficha._field', ['k' => "{$role}.{$set}_access_token", 'l' => 'Access Token', 'type' => 'secret', 'full' => true, 'saved' => $a['sets'][$set]['token_hint'], 'hint' => 'Se guarda cifrado'])
                    </div>
                </section>
            @endforeach
        </div>
    </div>
@endforeach

<div class="pvf-panel" data-sap-tab-panel="webhook" @if ($activeTab !== 'webhook') hidden @endif>
    <div class="pvf-secs">
        <section class="pvf-sec is-main">
            <div class="pvf-sec__head"><span class="pvf-sec__t">Firma secreta</span></div>
            <div class="pvf-form">
                @foreach ($apps as $role => $a)
                    @include('admin.integrations-v2.ficha._field', ['k' => "{$role}.webhook_secret", 'l' => 'Firma de ' . $a['name'], 'type' => 'secret', 'full' => true, 'saved' => $a['webhook_hint'], 'hint' => $a['webhook'][0]])
                    @if ($canEdit && $a['webhook_hint'])<div class="iv2-inline"><button type="button" class="sbtn iv2-btn is-danger" data-iv2-clear="{{ $role }}" data-which="webhook" data-what="la firma de {{ $a['name'] }}">Quitar firma de {{ $a['name'] }}</button></div>@endif
                @endforeach
            </div>
            <div class="pvf-sec__note">Cópiala de tu cuenta de Mercado Pago, en los webhooks de cada aplicación. Guarda las dos: con una sola, los avisos de la otra se rechazan.</div>
        </section>
        <section class="pvf-sec is-side">
            <div class="pvf-sec__head"><span class="pvf-sec__t">URL para pegar en Mercado Pago</span><button type="button" class="sbtn iv2-btn" data-iv2-copy="{{ $webhookUrl }}">Copiar URL</button></div>
            <div class="iv2-url">{{ $webhookUrl }}</div>
            <div class="pvf-sec__note">Se usa la misma en las dos aplicaciones. Por ahí Mercado Pago avisa cuando un pago cambia de estado.</div>
        </section>
    </div>
</div>
