@props([
    'table' => [],   // ver la forma abajo
])
@php
    /*
     * Tabla ALV compacta de solo lectura (registros relacionados de una ficha), portada del «tbN» del
     * diseño aprobado (VentasCRM-clients.dc.html): columna de fila, encabezados que ordenan, primera
     * columna «mono» como enlace (folio), clic selecciona, doble clic abre, barra Detalle · Orden asc ·
     * Orden desc · Exportar (.xlsx) · Imprimir y pie con «N registros», total por cada columna de dinero
     * e info de la selección. Sin filas: «Sin registros todavía.». La lógica vive en sap-minitable.js.
     * Componente compartido de la capa SAP (Clientes, Cotizaciones, Negocios…).
     *
     * Forma de $table:
     *   id       string   clave única en la página (p. ej. 'cotizaciones')
     *   title    string   «Cotizaciones»
     *   meta     ?string  texto gris a la derecha («11 en total»)
     *   prop     bool     chip «propuesta»
     *   columns  list<{label:string, right?:bool, type?:'text'|'date'|'money'|'number'}>
     *   rows     list<{cells:list<string|{v:string, sort?:string|float, n?:float, mono?:bool, chip?:'ok'|'bad'|'warn'|'info'|'neu'|'brand', bold?:bool, muted?:bool}>, url?:?string}>
     *   action   ?{label:string, url?:string, event?:string}   botón a la derecha de la barra
     *   openLabel ?string  «la cotización» (mensajes)
     *   footTotals bool    (por omisión true) suma las columnas de dinero
     */
    $t = $table + ['id' => 'tabla', 'title' => '', 'meta' => null, 'prop' => false, 'columns' => [], 'rows' => [], 'action' => null, 'openLabel' => null, 'footTotals' => true];
    $cols = array_values($t['columns']);
    $rows = array_values($t['rows']);
    $norm = function ($c) {
        if (is_array($c)) return $c + ['v' => ''];
        return ['v' => (string) ($c ?? '')];
    };
    $tones = [
        'ok' => ['#15803d', '#e6f4ea', '#16a34a'], 'bad' => ['#b91c1c', '#fde8e8', '#dc2626'], 'warn' => ['#a16207', '#fef3c7', '#f59e0b'],
        'info' => ['#1d4ed8', '#e8effd', '#2563eb'], 'neu' => ['#4b5563', '#f0f1f3', '#9ca3af'], 'brand' => ['#c2410c', '#ffedd5', '#f97316'],
    ];
    // Columna enlace: la primera no alineada a la derecha con alguna celda «mono».
    $linkCol = -1;
    foreach ($cols as $i => $c) {
        if (! empty($c['right'])) continue;
        foreach ($rows as $r) { $x = $norm($r['cells'][$i] ?? ''); if (! empty($x['mono'])) { $linkCol = $i; break 2; } }
    }
    // Solo los encabezados escritos todo en mayúsculas pasan a «Tipo oración»; los de mayúsculas mixtas (pH, CaCO₃) se respetan.
    $head = fn ($h) => $h !== mb_strtoupper($h) ? $h : mb_strtoupper(mb_substr(mb_strtolower($h), 0, 1)) . mb_substr(mb_strtolower($h), 1);
    $foot = [];
    if ($t['footTotals']) {
        foreach ($cols as $i => $c) {
            if (empty($c['right'])) continue;
            $tot = 0; $any = false; $money = false;
            foreach ($rows as $r) {
                $x = $norm($r['cells'][$i] ?? '');
                $n = $x['n'] ?? null;
                if ($n === null && preg_match('/-?[\d,]+(\.\d+)?/', str_replace(' ', '', $x['v']), $m)) $n = (float) str_replace(',', '', $m[0]);
                if ($n !== null) { $tot += $n; $any = true; if (str_contains($x['v'], '$')) $money = true; }
            }
            if ($any && $money) $foot[] = [$head($c['label']) . ' total', '$' . number_format($tot, 2)];
        }
    }
    $n = count($rows);
@endphp
<section {{ $attributes->merge(['class' => 'sap-mt']) }} data-sap-mt="{{ $t['id'] }}" data-title="{{ $t['title'] }}" @if ($t['openLabel']) data-open-label="{{ $t['openLabel'] }}" @endif>
    <div class="sap-mt__head">
        <h3 class="sap-mt__title">{{ $t['title'] }}</h3>
        @if ($t['prop'])<span class="sap-mt__prop">propuesta</span>@endif
        @if ($t['meta'])<span class="sap-mt__meta">{{ $t['meta'] }}</span>@endif
    </div>
    <div class="sap-mt__bar" role="toolbar" aria-label="Barra de la tabla {{ $t['title'] }}">
        @if ($n)
            <button type="button" class="sap-mt__btn" data-mt="detail" aria-label="Detalle">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16ZM21 21l-4.35-4.35M11 8v6M8 11h6"></path></svg>
                <span class="sap-mt__tip" role="tooltip"><b>Detalle</b><span>Elige una fila y ábrela. También: doble clic en la fila o clic en el folio.</span><em>Doble clic</em></span>
            </button>
            <span class="sap-mt__sep" aria-hidden="true"></span>
            <button type="button" class="sap-mt__btn" data-mt="asc" aria-label="Orden ascendente">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 8 4-4 4 4M7 4v16M11 12h4M11 16h7M11 20h10"></path></svg>
                <span class="sap-mt__tip" role="tooltip"><b>Orden ascendente</b><span>Ordena de menor a mayor. Clic en un encabezado elige la columna.</span></span>
            </button>
            <button type="button" class="sap-mt__btn" data-mt="desc" aria-label="Orden descendente">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 16 4 4 4-4M7 20V4M11 4h10M11 8h7M11 12h4"></path></svg>
                <span class="sap-mt__tip" role="tooltip"><b>Orden descendente</b><span>Ordena de mayor a menor.</span></span>
            </button>
            <span class="sap-mt__sep" aria-hidden="true"></span>
            <button type="button" class="sap-mt__btn" data-mt="xlsx" aria-label="Exportar a hoja de cálculo">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7ZM14 2v4a2 2 0 0 0 2 2h4M8 13h2M14 13h2M8 17h2M14 17h2"></path></svg>
                <span class="sap-mt__tip" role="tooltip"><b>Exportar a hoja de cálculo</b><span>Descarga las {{ $n }} {{ $n === 1 ? 'fila' : 'filas' }} de «{{ $t['title'] }}» en .xlsx.</span></span>
            </button>
            <button type="button" class="sap-mt__btn" data-mt="print" aria-label="Imprimir">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2M6 9V3a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v6M7 14h10a1 1 0 0 1 1 1v6a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-6a1 1 0 0 1 1-1z"></path></svg>
                <span class="sap-mt__tip" role="tooltip"><b>Imprimir</b><span>Imprime la tabla tal como se ve, con su orden.</span></span>
            </button>
        @endif
        @if ($t['action'])
            @if (! empty($t['action']['url']))
                <a class="sap-mt__act" href="{{ $t['action']['url'] }}">{{ $t['action']['label'] }}</a>
            @else
                <button type="button" class="sap-mt__act" data-mt-event="{{ $t['action']['event'] ?? '' }}">{{ $t['action']['label'] }}</button>
            @endif
        @endif
    </div>
    @if ($n)
        <div class="sap-mt__wrap">
            <table class="sap-mt__table" role="grid" aria-label="{{ $t['title'] }}: clic selecciona la fila, doble clic la abre, clic en un encabezado ordena">
                <thead>
                    <tr>
                        <th scope="col" class="sap-mt__rn">#</th>
                        @foreach ($cols as $i => $c)
                            <th scope="col" aria-sort="none" data-col="{{ $i }}" data-type="{{ $c['type'] ?? (! empty($c['right']) ? 'number' : 'text') }}" @class(['is-right' => ! empty($c['right'])])>
                                <button type="button" class="sap-mt__hb" title="Ordenar por {{ mb_strtolower($head($c['label'])) }}"><span>{{ $head($c['label']) }}</span><svg class="sap-mt__arrow" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="#c2410c" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d=""></path></svg></button>
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $ri => $r)
                        <tr class="sap-mt__tr" aria-selected="false" data-ri="{{ $ri }}" @if (! empty($r['url'])) data-url="{{ $r['url'] }}" @endif>
                            <th scope="row" class="sap-mt__rn">{{ $ri + 1 }}</th>
                            @foreach ($cols as $i => $c)
                                @php
                                    $x = $norm($r['cells'][$i] ?? '');
                                    $tone = ! empty($x['chip']) ? ($tones[$x['chip']] ?? $tones['neu']) : null;
                                    $isLink = $i === $linkCol && ! empty($x['mono']) && $x['v'] !== '';
                                    $sort = $x['sort'] ?? ($x['n'] ?? $x['v']);
                                @endphp
                                <td data-sort="{{ $sort }}" @if (mb_strlen($x['v']) > 22) title="{{ $x['v'] }}" @endif
                                    @class(['is-right' => ! empty($c['right']), 'is-mono' => ! empty($x['mono']) || ! empty($c['right']), 'is-bold' => ! empty($x['bold']), 'is-muted' => ! empty($x['muted'])])>
                                    @if ($isLink)
                                        <a class="sap-mt__a" href="{{ $r['url'] ?? '#' }}" title="Abrir {{ $x['v'] }}">{{ $x['v'] }}</a>
                                    @elseif ($tone && $x['v'] !== '')
                                        <span class="sap-mt__chip" style="background: {{ $tone[1] }}; color: {{ $tone[0] }}"><span class="sap-mt__dot" style="background: {{ $tone[2] }}" aria-hidden="true"></span>{{ $x['v'] }}</span>
                                    @else
                                        <span>{{ $x['v'] }}</span>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="sap-mt__foot" role="status" aria-label="Pie de la tabla {{ $t['title'] }}">
            <span><b>{{ $n }} {{ $n === 1 ? 'registro' : 'registros' }}</b></span>
            @foreach ($foot as [$l, $v])<span>{{ $l }}: <b class="sap-mt__num">{{ $v }}</b></span>@endforeach
            <span class="sap-mt__sel" data-mt-sel>Clic selecciona · doble clic abre</span>
        </div>
    @else
        <div class="sap-mt__empty">Sin registros todavía.</div>
    @endif
</section>
