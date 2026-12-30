{{-- Pestañas de registros relacionados: tablas ALV compactas (x-sap.mini-table) y secciones laterales
     «list», «kv» y «timeline» del diseño. En Crear todas salen vacías («Sin registros todavía.»). --}}
@php
    $T = $data['tabs'] ?? [];
    $emptyTable = fn ($id, $title, $cols) => ['id' => $id, 'title' => $title, 'columns' => $cols, 'rows' => []];
    $cols4 = [['label' => 'FECHA'], ['label' => 'FOLIO'], ['label' => 'DETALLE'], ['label' => 'ESTADO']];
    $cols5 = array_merge($cols4, [['label' => 'MONTO', 'right' => true]]);
    $defaults = [
        'contactos' => [$emptyTable('contactos', 'Personas de contacto', [['label' => 'NOMBRE'], ['label' => 'CARGO'], ['label' => 'CORREO'], ['label' => 'TELÉFONO'], ['label' => 'PRINCIPAL']])],
        'cotizaciones' => [$emptyTable('cotizaciones', 'Cotizaciones', $cols5)],
        'pedidos' => [$emptyTable('pedidos', 'Pedidos de entrega', $cols5)],
        'servicios' => [$emptyTable('servicios', 'Servicios técnicos y reportes', $cols4)],
        'negocios' => [$emptyTable('negocios', 'Negocios, proyectos y leads', [['label' => 'FECHA'], ['label' => 'FOLIO'], ['label' => 'DETALLE'], ['label' => 'ETAPA / ESTADO'], ['label' => 'MONTO', 'right' => true]])],
        'cobranza' => [$emptyTable('cobranza-cargos', 'Cuentas por cobrar', $cols5), $emptyTable('cobranza-pagos', 'Pagos recibidos', $cols5)],
        'portal' => [$emptyTable('portal-usuarios', 'Usuarios del portal', [['label' => 'NOMBRE'], ['label' => 'CORREO'], ['label' => 'ROL'], ['label' => 'ESTADO'], ['label' => 'ÚLTIMO ACCESO']])],
    ];
    $tablesOf = function ($slug) use ($T, $defaults, $isCreate, $isEdit, $customer) {
        if ($isCreate || ! isset($T[$slug])) {
            $t = $defaults[$slug] ?? [];
            if ($slug === 'cotizaciones' && ! $isCreate && \Illuminate\Support\Facades\Route::has('admin.quotes.create')) {
                $t[0]['action'] = ['label' => '+ Nueva cotización', 'url' => route('admin.quotes.create', ['customer_id' => $customer->id])];
            }
            return $t;
        }
        $tables = $T[$slug]['tables'];
        foreach ($tables as &$tb) {
            if ($tb['id'] === 'contactos') {
                $tb['rows'] = array_map(fn ($r) => ['cells' => $r['cells'], 'url' => $isEdit ? '#contacto-' . $r['id'] : null], $tb['rows']);
                if ($isEdit) $tb['action'] = ['label' => '+ Agregar contacto', 'event' => 'contact-add'];
            }
            if ($tb['id'] === 'portal-usuarios') {
                $tb['rows'] = array_map(fn ($r) => ['cells' => $r['cells'], 'url' => $isEdit ? '#usuario-portal-' . $r['id'] : null], $tb['rows']);
                if ($isEdit) $tb['action'] = ['label' => '+ Nuevo usuario', 'event' => 'portal-user-add'];
            }
        }
        unset($tb);
        return $tables;
    };
    $denied = fn ($slug) => ! $isCreate && ! empty($T[$slug]['denied']);
    $deniedNote = 'Tu rol no tiene permiso para ver esta información.';
    $kv = function (array $rows) {
        $h = '';
        foreach ($rows as $r) {
            $h .= '<div class="prow clf-kv__row"><span class="clf-kv__k">' . e($r[0]) . '</span><span class="clf-kv__v" style="color: ' . e($r[2] ?? '#17191c') . '">' . e($r[1]) . '</span></div>';
        }
        return $h;
    };
@endphp

@foreach (['contactos', 'cotizaciones', 'pedidos', 'servicios', 'negocios', 'cobranza', 'portal'] as $slug)
    <div class="clf-panel" data-sap-tab-panel="{{ $slug }}" @if ($activeTab !== $slug) hidden @endif>
        @if ($denied($slug))
            <p class="clf-tabnote">{{ $deniedNote }}</p>
        @else
            <div class="clf-secs">
                <div class="clf-sec is-main clf-sec--tables">
                    @foreach ($tablesOf($slug) as $tb)
                        <x-sap.mini-table :table="$tb" class="clf-mt" />
                    @endforeach
                    @if ($slug === 'contactos')
                        <div class="clf-sec__note clf-mt-note">El contacto principal es el propio cliente: se edita con Nombre completo, Email y Teléfono de la pestaña General.@if ($isEdit) Doble clic en una fila para editar el contacto.@endif</div>
                    @endif
                </div>

                @if ($slug === 'pedidos')
                    <section class="clf-sec is-side">
                        <div class="clf-sec__head"><span class="clf-sec__t">Reportes de entrega de material</span></div>
                        @php $items = $T['pedidos']['deliveries'] ?? []; @endphp
                        @if (! $isCreate && ! empty($T['pedidos']['deliveriesDenied']))
                            <div class="clf-sec__empty">{{ $deniedNote }}</div>
                        @elseif (! count($items))
                            <div class="clf-sec__empty">Sin registros todavía.</div>
                        @else
                            <ol class="clf-list">
                                @foreach ($items as $i => $b)
                                    @php $t = \App\Support\ClientCatalogs::TONES[$b['chip'][1]] ?? \App\Support\ClientCatalogs::TONES['neu']; @endphp
                                    <li class="prow clf-list__row">
                                        <span class="clf-list__n">{{ $i + 1 }}</span>
                                        <span class="clf-list__main">
                                            @if ($b['url'])<a class="clf-list__t" href="{{ $b['url'] }}">{{ $b['t'] }}</a>@else<span class="clf-list__t">{{ $b['t'] }}</span>@endif
                                            <span class="clf-list__sub">{{ $b['sub'] }}</span>
                                        </span>
                                        <span class="clf-list__chip" style="color: {{ $t[0] }}; background: {{ $t[1] }}">{{ $b['chip'][0] }}</span>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </section>
                @endif

                @if ($slug === 'cobranza')
                    <section class="clf-sec is-side">
                        <div class="clf-sec__head"><span class="clf-sec__t">Resumen de cuenta</span>
                            @if (! empty($T['cobranza']['statementUrl']))<a class="clf-sec__link" href="{{ $T['cobranza']['statementUrl'] }}">Estado de cuenta</a>@endif
                        </div>
                        <div class="clf-kv">{!! $kv($isCreate ? [['Saldo pendiente', '$0.00', '#b91c1c'], ['Pagado en ' . now()->year, '$0.00', '#15803d'], ['Días de crédito', '—']] : ($T['cobranza']['summary'] ?? [])) !!}</div>
                        <div class="clf-sec__note">Cargos = cuentas por cobrar vigentes; Pagos = cobros aplicados. Importes en MXN.</div>
                    </section>
                @endif

                @if ($slug === 'portal')
                    <div class="clf-sec is-side clf-sec--stack">
                        <section class="clf-sec">
                            <div class="clf-sec__head"><span class="clf-sec__t">Roles del portal</span></div>
                            @php $roles = $T['portal']['roles'] ?? []; @endphp
                            @if (count($roles))
                                <div class="clf-kv">{!! $kv(array_map(fn ($r) => [$r['name'], $r['description'] ?: ($r['users'] . ' usuarios'), '#17191c'], $roles)) !!}</div>
                            @else
                                <div class="clf-sec__empty">El cliente aún no tiene roles; se crean los predeterminados con el primer usuario.</div>
                            @endif
                        </section>
                        @unless ($isCreate)
                            @php $acc = $T['portal']['access'] ?? ['enabled' => false, 'hasPassword' => false]; @endphp
                            <section class="clf-sec">
                                <div class="clf-sec__head"><span class="clf-sec__t">Acceso al portal</span></div>
                                <div class="clf-kv">
                                    <div class="clf-kv__row"><span class="clf-kv__k">Portal</span><span class="clf-kv__v" data-portal-state style="color: {{ $acc['enabled'] ? '#15803d' : '#4b5563' }}">{{ $acc['enabled'] ? 'Encendido' : 'Apagado' }}</span></div>
                                    <div class="clf-kv__row"><span class="clf-kv__k">Contraseña del titular</span><span class="clf-kv__v" data-portal-pass style="color: #17191c">{{ $acc['hasPassword'] ? 'Asignada' : 'Sin asignar' }}</span></div>
                                </div>
                                @if ($isEdit)
                                    {{-- Mismas acciones que el candado del listado clásico; se aplican al momento, sin Guardar. --}}
                                    <div class="clf-sec__acts">
                                        <button type="button" class="sap-mt__act" data-portal-toggle>{{ $acc['enabled'] ? 'Desactivar portal' : 'Activar portal' }}</button>
                                        <button type="button" class="sap-mt__act" data-portal-password>{{ $acc['hasPassword'] ? 'Cambiar contraseña' : 'Asignar contraseña' }}</button>
                                    </div>
                                @elseif ($canEdit ?? false)
                                    <div class="clf-sec__note">Para activar o desactivar el portal, entra a Editar.</div>
                                @endif
                            </section>
                        @endunless
                    </div>
                @endif
            </div>
        @endif
    </div>
@endforeach

<div class="clf-panel" data-sap-tab-panel="historial" @if ($activeTab !== 'historial') hidden @endif>
    @if ($denied('historial'))
        <p class="clf-tabnote">Tu rol no tiene permiso para ver la bitácora de clientes.</p>
    @else
        <div class="clf-secs">
            <section class="clf-sec is-main">
                <div class="clf-sec__head"><span class="clf-sec__t">Última actividad</span><span class="clf-sec__meta">Desde Auditoría</span></div>
                @php $events = $T['historial']['items'] ?? []; @endphp
                @if (! count($events))
                    <div class="clf-sec__empty">Sin registros todavía.</div>
                @else
                    <ol class="clf-tl">
                        @foreach ($events as $i => [$when, $who, $what])
                            <li class="clf-tl__item">
                                <div class="clf-tl__rail"><span class="clf-tl__dot" @if ($i === 0) style="background: #f97316" @endif></span><span class="clf-tl__line"></span></div>
                                <div class="clf-tl__body"><span class="clf-tl__what">{{ $what }}</span><span class="clf-tl__who">{{ $who }} · {{ $when }}</span></div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        </div>
    @endif
</div>
