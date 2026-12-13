/*
 * Clientes v2 › Análisis químico: gráficas portadas del «chN» del diseño (VentasCRM-clients.dc.html).
 * SVG + divs con posición absoluta, sin librería. Vistas Tendencia · Variable · Distribución y periodo
 * 3 m · 6 m · 12 m (corte = fecha del último registro menos N meses; entran d > corte).
 * Datos: data-analysis del partial (ClientWaterAnalysisData). Cada registro trae v (valores), r (rango
 * [lo, hi] de cada valor: el del registro o el global del parámetro) y s (estado de cada valor, calculado
 * en el servidor con la regla del diseño: out / warn / ok, o none si no tiene rango).
 */
(function () {
    'use strict';

    var MES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    var PERS = [['3m', '3 m', 3], ['6m', '6 m', 6], ['12m', '12 m', 12]];
    var PAL = ['#f97316', '#475569', '#94a3b8', '#0f766e', '#cbd5e1'];
    var ST = [['ok', 'Dentro de rango', '#15803d'], ['warn', 'Alerta', '#d97706'], ['out', 'Fuera de rango', '#b91c1c'], ['none', 'Sin rango', '#94a3b8']];
    var RANK = { none: 0, ok: 1, warn: 2, out: 3 };

    function say(tone, msg) { if (window.SAP && SAP.status) SAP.status(msg, tone, { timeout: 6000 }); }
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function chDate(iso, y) { var p = String(iso).split('-'); return (+p[2] < 10 ? '0' : '') + (+p[2]) + ' ' + MES[+p[1] - 1] + (y ? ' ' + p[0] : ''); }
    function chFmt(n, dec) { return (+n).toLocaleString('es-MX', { minimumFractionDigits: 0, maximumFractionDigits: dec === undefined ? 1 : dec }); }
    function chNice(lo, hi, n) { var span = hi - lo || 1; var raw = span / n; var p = Math.pow(10, Math.floor(Math.log10(raw))); var f = raw / p; var step = (f <= 1 ? 1 : f <= 2 ? 2 : f <= 2.5 ? 2.5 : f <= 5 ? 5 : 10) * p; return { lo: Math.floor(lo / step) * step, hi: Math.ceil(hi / step) * step, step: step }; }
    function cutOf(end, months) { var ep = end.split('-').map(Number); var m = ep[1] - months; var y = ep[0]; while (m < 1) { m += 12; y--; } return y + '-' + (m < 10 ? '0' : '') + m + '-' + (ep[2] < 10 ? '0' : '') + ep[2]; }
    function has(o, k) { return o && Object.prototype.hasOwnProperty.call(o, k); }
    function num(v) { return typeof v === 'number' && isFinite(v); }
    function rangeTxt(lo, hi, u) { return (lo === null ? '…' : String(+lo)) + '–' + (hi === null ? '…' : String(+hi)) + (u ? ' ' + u : ''); }

    function init(root) {
        if (root.__aq) return;
        root.__aq = true;
        var data;
        try { data = JSON.parse(root.getAttribute('data-analysis') || '{}'); } catch (e) { return; }
        var vars = data.vars || [];
        var all = (data.records || []).slice().sort(function (a, b) { return a.d < b.d ? -1 : (a.d > b.d ? 1 : 0); });
        var title = data.title || 'Gráficas';
        var st = { view: 'trend', per: data.defPeriod || '6m', hide: {}, v: '' };
        var body = root.querySelector('[data-aq-view-body]');
        var rangeEl = root.querySelector('[data-aq-range]');
        var end = all.length ? all[all.length - 1].d : '2026-01-01';
        var isS = function (r) { return !!r.main; };

        root.querySelectorAll('[data-aq-view]').forEach(function (b) {
            b.addEventListener('click', function () { st.view = b.getAttribute('data-aq-view'); render(); });
        });
        root.querySelectorAll('[data-aq-per]').forEach(function (b) {
            b.addEventListener('click', function () {
                var p = PERS.filter(function (x) { return x[0] === b.getAttribute('data-aq-per'); })[0];
                if (!p) return;
                st.per = p[0];
                render();
                var k = all.filter(function (r) { return isS(r) && r.d > cutOf(end, p[2]); }).length;
                say('info', title + ': periodo de ' + p[1].replace(' m', ' meses') + ' (' + k + ' registros)');
            });
        });
        body.addEventListener('click', function (e) {
            var c = e.target.closest('[data-aq-chip]');
            if (!c) return;
            var k = c.getAttribute('data-aq-chip');
            var vd = vars.filter(function (x) { return x.k === k; })[0];
            var on = !st.hide[k];
            var h = Object.assign({}, st.hide); h[k] = on;
            var tv = vars.filter(function (x) { return x.trend !== false; });
            if (tv.every(function (x) { return h[x.k]; })) { say('warn', 'Deja al menos una variable visible'); return; }
            st.hide = h;
            render();
            say('info', vd.n + (on ? ' oculta' : ' visible') + ' en la tendencia');
            var again = body.querySelector('[data-aq-chip="' + k + '"]');
            if (again) again.focus();
        });
        body.addEventListener('change', function (e) {
            if (!e.target.matches('[data-aq-var]')) return;
            st.v = e.target.value;
            render();
            var sel = body.querySelector('[data-aq-var]'); if (sel) sel.focus();
            say('info', 'Variable: ' + ((vars.filter(function (x) { return x.k === st.v; })[0] || {}).n || ''));
        });

        function render() {
            var per = PERS.filter(function (p) { return p[0] === st.per; })[0] || PERS[1];
            var cut = cutOf(end, per[2]);
            var inPer = all.filter(function (r) { return r.d > cut; });
            var rows = inPer.filter(isS);
            var n = rows.length;
            var xOf = function (i) { return n <= 1 ? 50 : 3 + (i / (n - 1)) * 94; };
            // Con muchos registros (reportes diarios) se muestra una fecha cada «paso» para que no se encimen.
            var stepX = Math.max(1, Math.ceil(n / 10));
            var xTicks = rows.map(function (r, i) { return { t: chDate(r.d), left: xOf(i) }; }).filter(function (t, i) { return i % stepX === 0 || i === n - 1; });
            var yPos = function (v, lo, hi) { return (1 - (v - lo) / ((hi - lo) || 1)) * 100; };
            var rng = function (r, vd) { var x = has(r.r, vd.k) ? r.r[vd.k] : [vd.lo, vd.hi]; return { lo: x[0] === null || x[0] === undefined ? null : +x[0], hi: x[1] === null || x[1] === undefined ? null : +x[1] }; };
            var pct = function (g, v) { return ((v - g.lo) / ((g.hi - g.lo) || 1)) * 100; };
            var edge = function (r, vd) { return has(r.s, vd.k) ? r.s[vd.k] : 'none'; };

            root.querySelectorAll('[data-aq-view]').forEach(function (b) { b.setAttribute('aria-selected', b.getAttribute('data-aq-view') === st.view ? 'true' : 'false'); });
            root.querySelectorAll('[data-aq-per]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-aq-per') === per[0] ? 'true' : 'false'); });
            rangeEl.textContent = n ? chDate(rows[0].d, true) + ' – ' + chDate(rows[n - 1].d, true) + ' · ' + n + (n === 1 ? ' registro' : ' registros') : 'Sin registros en el periodo';

            var xAxis = '<div class="cl-aq-xax" aria-hidden="true">' + xTicks.map(function (t) { return '<span class="cl-aq-xtick" style="left:' + t.left + '%">' + esc(t.t) + '</span>'; }).join('') + '</div>';
            var tip = function (x, y, t1, t2, t3, t3c) {
                var pos = (x > 70 ? 'right:-8px;' : 'left:-8px;') + (y < 45 ? 'top:16px;' : 'bottom:16px;');
                return '<span class="cl-aq-tip" role="tooltip" style="' + pos + '"><b>' + esc(t1) + '</b><span>' + esc(t2) + '</span><em style="color:' + t3c + '">' + esc(t3) + '</em></span>';
            };
            var path = function (pts) { return pts.map(function (p, i) { return (i ? 'L' : 'M') + p[0].toFixed(2) + ' ' + p[1].toFixed(2); }).join(' '); };
            var html = '';

            if (st.view === 'trend') {
                var tv = vars.filter(function (vd) { return vd.trend !== false; });
                if (!tv.length) {
                    html = '<span class="cl-aq-note">Ninguna variable tiene rango permitido completo; usa la vista Variable.</span>';
                } else {
                    var chips = tv.map(function (vd) {
                        var on = !st.hide[vd.k];
                        var u = vd.lo !== null && vd.hi !== null ? vd.n + ' (' + rangeTxt(vd.lo, vd.hi, vd.u) + ')' : vd.n;
                        return '<button type="button" class="cl-aq-chip" data-aq-chip="' + esc(vd.k) + '" aria-pressed="' + on + '" title="' + esc(u) + '"' + (on ? ' style="border-color:' + vd.c + '"' : '') + '><span class="cl-aq-chip__dot" aria-hidden="true"' + (on ? ' style="background:' + vd.c + '"' : '') + '></span>' + esc(u) + '</button>';
                    }).join('');
                    var shown = tv.filter(function (vd) { return !st.hide[vd.k]; });
                    var lo = -25, hi = 125;
                    shown.forEach(function (vd) { rows.forEach(function (r) { var v = r.v[vd.k]; if (!num(v)) return; var g = rng(r, vd); if (g.lo === null || g.hi === null) return; var p = pct(g, v); if (p < lo) lo = p; if (p > hi) hi = p; }); });
                    var nk = chNice(lo, hi, 5); lo = nk.lo; hi = nk.hi;
                    var yTicks = []; for (var t = lo; t <= hi + 1e-9; t += nk.step) yTicks.push({ t: chFmt(t, 0) + '%', top: yPos(t, lo, hi) });
                    var bandTop = yPos(100, lo, hi), bandH = yPos(0, lo, hi) - yPos(100, lo, hi);
                    var lines = '', pts = '';
                    shown.forEach(function (vd) {
                        var lp = [];
                        rows.forEach(function (r, i) {
                            var v = r.v[vd.k]; if (!num(v)) return;
                            var g = rng(r, vd); if (g.lo === null || g.hi === null) return;
                            var p = pct(g, v), e = edge(r, vd), y = yPos(p, lo, hi), x = xOf(i);
                            lp.push([x, y]);
                            var t1 = vd.n + ': ' + chFmt(v, 2) + (vd.u ? ' ' + vd.u : '');
                            var t2 = chDate(r.d, true) + ' · ' + chFmt(p, 0) + '% del rango ' + rangeTxt(g.lo, g.hi, vd.u);
                            var t3 = e === 'out' ? 'Fuera de rango' : (e === 'warn' ? 'Alerta: cerca del límite' : 'Dentro de rango');
                            var t3c = e === 'out' ? '#fca5a5' : (e === 'warn' ? '#fcd34d' : '#86efac');
                            pts += '<button type="button" class="cl-aq-pt" aria-label="' + esc(t1 + ', ' + t2 + ', ' + t3) + '" style="left:' + x + '%;top:' + y + '%;background:' + vd.c + ';border-color:' + (e === 'out' ? '#b91c1c' : '#ffffff') + '">' + tip(x, y, t1, t2, t3, t3c) + '</button>';
                        });
                        if (lp.length) lines += '<svg class="cl-aq-svg" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><path d="' + path(lp) + '" fill="none" stroke="' + vd.c + '" stroke-width="2" stroke-dasharray="' + (vd.dash || 'none') + '" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"></path></svg>';
                    });
                    html = '<div class="cl-aq-chips" role="group" aria-label="Variables visibles (clic para mostrar u ocultar)">' + chips + '</div>' +
                        '<div class="cl-aq-plot">' +
                        '<div class="cl-aq-yax" aria-hidden="true">' + yTicks.map(function (t) { return '<span class="cl-aq-ytick" style="top:' + t.top + '%">' + esc(t.t) + '</span>'; }).join('') + '</div>' +
                        '<div class="cl-aq-main"><div class="cl-aq-area" role="img" aria-label="Tendencia de las variables como porcentaje de su rango permitido">' +
                        '<div class="cl-aq-band" aria-hidden="true" style="top:' + bandTop + '%;height:' + bandH + '%"></div>' +
                        yTicks.map(function (t) { return '<div class="cl-aq-grid" aria-hidden="true" style="top:' + t.top + '%"></div>'; }).join('') +
                        lines + pts + '</div>' + xAxis + '</div></div>' +
                        '<span class="cl-aq-note">Escala: % del rango permitido de cada variable (0% = límite inferior, 100% = límite superior). La franja verde es el rango; fuera de ella, fuera de especificación.</span>';
                }
            }

            if (st.view === 'var') {
                var vk = st.v && vars.some(function (x) { return x.k === st.v; }) ? st.v : (vars[0] ? vars[0].k : '');
                var vd = vars.filter(function (x) { return x.k === vk; })[0];
                var opts = vars.map(function (x) { return '<option value="' + esc(x.k) + '"' + (x.k === vk ? ' selected' : '') + '>' + esc(x.n + (x.u ? ' (' + x.u + ')' : '')) + '</option>'; }).join('');
                html = '<div class="cl-aq-vrow"><label class="cl-aq-vlabel">Variable <select class="cl-aq-select" data-aq-var>' + opts + '</select></label>' +
                    '<span class="cl-aq-leg"><span class="cl-aq-leg__band" aria-hidden="true"></span>Rango permitido</span>' +
                    '<span class="cl-aq-leg"><span class="cl-aq-leg__dot" aria-hidden="true"></span>Dentro</span>' +
                    '<span class="cl-aq-leg"><span class="cl-aq-leg__dot cl-aq-leg__dot--bad" aria-hidden="true"></span>Fuera de rango</span></div>';
                if (vd) {
                    var vr = rows.filter(function (r) { return num(r.v[vd.k]); });
                    var vs = vr.map(function (r) { return r.v[vd.k]; });
                    var hasR = vd.lo !== null && vd.hi !== null;
                    var base = vs.length ? vs.slice() : [];
                    if (vd.lo !== null) base.push(vd.lo);
                    if (vd.hi !== null) base.push(vd.hi);
                    if (!base.length) base = [0, 1];
                    var vlo = Math.min.apply(null, base), vhi = Math.max.apply(null, base);
                    var pad = (vhi - vlo) * 0.12 || 1;
                    var nk2 = chNice(Math.max(vd.min === null || vd.min === undefined ? -Infinity : vd.min, vlo - pad), vhi + pad, 5); vlo = nk2.lo; vhi = nk2.hi;
                    var vTicks = []; for (var t2 = vlo; t2 <= vhi + 1e-9; t2 += nk2.step) vTicks.push({ t: chFmt(t2, 2), top: yPos(t2, vlo, vhi) });
                    var band = hasR ? '<div class="cl-aq-band" aria-hidden="true" style="top:' + yPos(vd.hi, vlo, vhi) + '%;height:' + (yPos(vd.lo, vlo, vhi) - yPos(vd.hi, vlo, vhi)) + '%"></div>' : '';
                    var lp2 = [], vpts = '';
                    rows.forEach(function (r, i) {
                        var v = r.v[vd.k]; if (!num(v)) return;
                        var e = edge(r, vd), bad = e === 'out', y = yPos(v, vlo, vhi), x = xOf(i), g = rng(r, vd);
                        lp2.push([x, y]);
                        var c = bad ? '#b91c1c' : (e === 'none' ? '#64748b' : '#15803d');
                        var t1 = vd.n + ': ' + chFmt(v, 2) + (vd.u ? ' ' + vd.u : '');
                        var tt2 = chDate(r.d, true) + ' · registró ' + (r.tec || '—');
                        var t3 = bad ? 'Fuera de rango (' + rangeTxt(g.lo, g.hi, '') + ')' : (e === 'warn' ? 'Alerta: cerca del límite' : (e === 'none' ? 'Sin rango permitido' : 'Dentro de rango'));
                        var t3c = bad ? '#fca5a5' : (e === 'warn' ? '#fcd34d' : (e === 'none' ? '#cbd2db' : '#86efac'));
                        vpts += '<button type="button" class="cl-aq-pt' + (bad ? ' cl-aq-pt--big' : '') + '" aria-label="' + esc(t1 + ', ' + tt2 + ', ' + t3) + '" style="left:' + x + '%;top:' + y + '%;background:' + c + '">' +
                            '<span class="cl-aq-pt__lbl" aria-hidden="true"' + (bad ? ' style="color:#b91c1c"' : '') + '>' + esc(chFmt(v, 2)) + '</span>' + tip(x, y, t1, tt2, t3, t3c) + '</button>';
                    });
                    html += '<div class="cl-aq-plot cl-aq-plot--var">' +
                        '<div class="cl-aq-yax" aria-hidden="true">' + vTicks.map(function (t) { return '<span class="cl-aq-ytick" style="top:' + t.top + '%">' + esc(t.t) + '</span>'; }).join('') + '</div>' +
                        '<div class="cl-aq-main"><div class="cl-aq-area" role="img" aria-label="Valores de la variable elegida con su rango permitido">' + band +
                        vTicks.map(function (t) { return '<div class="cl-aq-grid" aria-hidden="true" style="top:' + t.top + '%"></div>'; }).join('') +
                        (lp2.length ? '<svg class="cl-aq-svg" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true"><path d="' + path(lp2) + '" fill="none" stroke="#f97316" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke"></path></svg>' : '') +
                        vpts + '</div>' + xAxis + '</div></div>';
                    if (vs.length) {
                        var nOut = vr.filter(function (r) { return edge(r, vd) === 'out'; }).length;
                        var u = vd.u ? ' ' + vd.u : '';
                        var stats = [
                            { l: 'Rango permitido', v: vd.lo !== null || vd.hi !== null ? rangeTxt(vd.lo, vd.hi, vd.u) : 'Sin rango', c: '#15803d' },
                            { l: 'Mínimo', v: chFmt(Math.min.apply(null, vs), 2) + u, c: '#17191c' },
                            { l: 'Máximo', v: chFmt(Math.max.apply(null, vs), 2) + u, c: '#17191c' },
                            { l: 'Promedio', v: chFmt(vs.reduce(function (a, b) { return a + b; }, 0) / vs.length, 2) + u, c: '#17191c' },
                            { l: 'Fuera de rango', v: nOut + ' de ' + vs.length, c: nOut ? '#b91c1c' : '#15803d' }
                        ];
                        html += '<div class="cl-aq-stats">' + stats.map(function (k) { return '<div class="cl-aq-stat"><span class="cl-aq-stat__l">' + esc(k.l) + '</span><span class="cl-aq-stat__v" style="color:' + k.c + '">' + esc(k.v) + '</span></div>'; }).join('') + '</div>';
                    }
                }
            }

            if (st.view === 'dist') {
                var rowSt = function (r) { var w = 'none'; vars.forEach(function (vd) { if (!num(r.v[vd.k])) return; var e = edge(r, vd); if (RANK[e] > RANK[w]) w = e; }); return w; };
                var pies = [
                    { t: 'Resultado de los análisis', sub: (data.mainLabel || 'Agua de caldera') + ', según el rango de cada variable', by: 'status', totL: 'análisis' },
                    { t: 'Registros por técnico', sub: 'Todas las muestras del periodo', by: 'tec', all: true },
                    { t: 'Registros por tipo de muestra', sub: 'Todas las muestras del periodo', by: 'tipo', all: true, colors: { 'Reporte diario (portal)': '#f97316', 'Caldera': '#475569', 'Monitoreo (sin equipo)': '#94a3b8' } }
                ];
                html = '<div class="cl-aq-pies">' + pies.map(function (pd) {
                    var items;
                    if (pd.by === 'status') {
                        items = ST.map(function (x) { return [x[1], rows.filter(function (r) { return rowSt(r) === x[0]; }).length, x[2], x[0]]; })
                            .filter(function (x) { return x[3] !== 'none' || x[1] > 0; }); // «Sin rango» solo si hay
                    } else {
                        var src = pd.all ? inPer : rows; var m = {}; var order = [];
                        src.forEach(function (r) { var k = r[pd.by] || '—'; if (!m[k]) { m[k] = 0; order.push(k); } m[k]++; });
                        items = order.sort(function (a, b) { return m[b] - m[a]; }).map(function (k, i) { return [k, m[k], (pd.colors && pd.colors[k]) || PAL[i % PAL.length]]; });
                    }
                    var tot = items.reduce(function (a, x) { return a + x[1]; }, 0); var acc = 0;
                    var segs = items.filter(function (x) { return x[1] > 0; }).map(function (x) {
                        var p = tot ? (x[1] / tot) * 100 : 0; var d = Math.max(p - 0.6, 0.01);
                        var s = '<svg viewBox="0 0 42 42"><circle cx="21" cy="21" r="15.915" fill="none" stroke="' + x[2] + '" stroke-width="6" stroke-dasharray="' + d.toFixed(2) + ' ' + (100 - d).toFixed(2) + '" stroke-dashoffset="' + (25 - acc).toFixed(2) + '"></circle></svg>';
                        acc += p; return s;
                    }).join('');
                    var aria = pd.t + ': ' + items.map(function (x) { return x[0] + ' ' + x[1]; }).join(', ');
                    return '<figure class="cl-aq-pie" role="img" aria-label="' + esc(aria) + '">' +
                        '<figcaption class="cl-aq-pie__cap">' + esc(pd.t) + '<span class="cl-aq-pie__sub">' + esc(pd.sub) + '</span></figcaption>' +
                        '<div class="cl-aq-pie__row"><div class="cl-aq-donut" aria-hidden="true"><svg viewBox="0 0 42 42"><circle cx="21" cy="21" r="15.915" fill="none" stroke="#eef0f2" stroke-width="6"></circle></svg>' + segs +
                        '<div class="cl-aq-donut__c"><span class="cl-aq-donut__n">' + tot + '</span><span class="cl-aq-donut__l">' + esc(pd.totL || 'registros') + '</span></div></div>' +
                        '<ul class="cl-aq-legend">' + items.map(function (x) {
                            return '<li><span class="cl-aq-legend__sw" aria-hidden="true" style="background:' + x[2] + '"></span><span class="cl-aq-legend__n">' + esc(x[0]) + '</span><b>' + x[1] + '</b><span class="cl-aq-legend__p">' + (tot ? Math.round((x[1] / tot) * 100) + '%' : '0%') + '</span></li>';
                        }).join('') + '</ul></div></figure>';
                }).join('') + '</div>';
            }

            body.innerHTML = html;
        }

        render();
    }

    function boot(scope) { (scope || document).querySelectorAll('[data-cl-aq-chart]').forEach(init); }
    window.ClientsAnalysis = { init: boot };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { boot(); }); else boot();
})();
