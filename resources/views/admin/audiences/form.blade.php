@extends('admin.layouts.master')
@section('title')
    {{ $audience->exists ? 'Editar audiencia' : 'Nueva audiencia' }} - Admin
@endsection
@include('admin.audiences._styles')
@section('content')
    @php
        $isEdit = $audience->exists;
        $rules = old('rules') ? (json_decode(old('rules'), true) ?: []) : ($audience->rules ?: []);
        $entity = old('entity', $audience->entity ?: 'leads');
        $match = old('match', $audience->match ?: 'all');
    @endphp
    <div class="erp-page">
        <x-erp.page-header
            :title="$isEdit ? 'Editar audiencia' : 'Nueva audiencia'"
            desc="Combina reglas para definir quién entra. La vista previa se actualiza mientras editas."
            :crumbs="[['Marketing', null], ['Audiencias', route('admin.audiences.index')], [$isEdit ? $audience->name : 'Nueva', null]]" />

        @if ($errors->any())
            <div class="crm-flash err" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
        @endif

        <form method="POST" id="audForm"
            action="{{ $isEdit ? route('admin.audiences.update', $audience) : route('admin.audiences.store') }}"
            data-preview-url="{{ route('admin.audiences.preview') }}">
            @csrf
            @if ($isEdit) @method('PUT') @endif
            <input type="hidden" name="rules" id="audRules" value="{{ json_encode($rules) }}">

            <div class="aud-split">
                <div>
                    <x-erp.card title="Datos de la audiencia">
                        <div class="erp-form-grid">
                            <label class="erp-field">Nombre
                                <input class="erp-input" type="text" name="name" maxlength="150" required value="{{ old('name', $audience->name) }}" placeholder="Ej. Distribuidores sin seguimiento">
                            </label>
                            <label class="erp-field">Tipo de contactos
                                <select class="erp-select" name="entity" id="audEntity">
                                    @foreach (\App\Models\Audience::ENTITIES as $k => $label)
                                        <option value="{{ $k }}" @selected($entity === $k)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                        </div>
                        <label class="erp-field" style="margin-top: 14px;">Descripción <small>(opcional)</small>
                            <textarea class="erp-input" name="description" rows="2" maxlength="1000">{{ old('description', $audience->description) }}</textarea>
                        </label>
                    </x-erp.card>

                    <x-erp.card title="Reglas" sub="Las reglas de «Leads» solo aplican a leads y las de «Clientes» solo a clientes.">
                        <div class="aud-match" role="radiogroup" aria-label="Coincidencia" style="margin-bottom: 12px;">
                            <label><input type="radio" name="match" value="all" @checked($match === 'all')> Cumplir <b>todas</b> las reglas</label>
                            <label><input type="radio" name="match" value="any" @checked($match === 'any')> Cumplir <b>cualquiera</b></label>
                        </div>
                        <div id="audRuleList"></div>
                        <p class="aud-hint" id="audNoRules">Sin reglas: entran todos los contactos del tipo elegido.</p>
                        <button type="button" class="erp-btn" id="audAddRule" style="margin-top: 6px;">+ Agregar regla</button>
                    </x-erp.card>

                    <div class="erp-form-actions">
                        <a href="{{ $isEdit ? route('admin.audiences.show', $audience) : route('admin.audiences.index') }}" class="erp-btn">Cancelar</a>
                        <button type="submit" class="erp-btn erp-btn--primary">{{ $isEdit ? 'Guardar cambios' : 'Crear audiencia' }}</button>
                    </div>
                </div>

                <aside class="aud-preview" aria-live="polite">
                    <x-erp.card title="Vista previa">
                        <div class="aud-preview-count" id="audPrevCount">—</div>
                        <div class="aud-hint" id="audPrevCaption">contactos coinciden</div>
                        <ul class="aud-preview-list" id="audPrevList"></ul>
                    </x-erp.card>
                </aside>
            </div>
        </form>
    </div>

    <script type="application/json" id="audCatalog">{!! json_encode($catalog, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) !!}</script>
    <script>
    (function () {
        const catalog = JSON.parse(document.getElementById('audCatalog').textContent);
        const byKey = Object.fromEntries(catalog.map((f) => [f.key, f]));
        const form = document.getElementById('audForm');
        const list = document.getElementById('audRuleList');
        const hidden = document.getElementById('audRules');
        const entitySel = document.getElementById('audEntity');
        const noRules = document.getElementById('audNoRules');
        const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
        let rules = [];
        try { rules = JSON.parse(hidden.value) || []; } catch (e) { rules = []; }

        const el = (tag, attrs = {}, children = []) => {
            const n = document.createElement(tag);
            Object.entries(attrs).forEach(([k, v]) => {
                if (k === 'class') n.className = v; else if (k === 'text') n.textContent = v; else n.setAttribute(k, v);
            });
            [].concat(children).forEach((c) => c && n.appendChild(c));
            return n;
        };

        const allowedGroups = () => ({ leads: ['common', 'leads'], customers: ['common', 'customers'], both: ['common', 'leads', 'customers'] })[entitySel.value];

        function fieldSelect(rule) {
            const sel = el('select', { class: 'erp-select', 'aria-label': 'Campo' });
            const groups = allowedGroups();
            const seen = {};
            catalog.forEach((f) => {
                if (!groups.includes(f.group) && f.key !== rule.field) return;
                if (!seen[f.group]) { seen[f.group] = el('optgroup', { label: f.groupLabel }); sel.appendChild(seen[f.group]); }
                const o = el('option', { value: f.key, text: f.label });
                if (f.key === rule.field) o.selected = true;
                seen[f.group].appendChild(o);
            });
            return sel;
        }

        function valueInput(rule, field, op) {
            const wrap = el('div');
            const v = rule.value;
            const changed = () => { sync(); };
            if (op.input === 'none') { wrap.appendChild(el('span', { class: 'aud-hint', text: '' })); return wrap; }
            if (op.input === 'text') {
                const i = el('input', { class: 'erp-input', type: 'text', maxlength: '150', placeholder: 'Texto…', 'aria-label': 'Valor' });
                i.value = typeof v === 'string' ? v : '';
                i.addEventListener('input', () => { rule.value = i.value; changed(); });
                wrap.appendChild(i); return wrap;
            }
            if (op.input === 'number') {
                const isMoney = field.key.includes('purchases');
                const isDays = ['within', 'older'].includes(op.key) || field.key === 'customer.quoted_within';
                const i = el('input', { class: 'erp-input', type: 'number', min: '0', step: isMoney ? '0.01' : '1', inputmode: 'decimal', 'aria-label': 'Valor' });
                i.value = (v !== null && v !== undefined && typeof v !== 'object') ? v : '';
                i.addEventListener('input', () => { rule.value = i.value; changed(); });
                const box = el('div', { class: 'aud-suffix' });
                if (isMoney) box.appendChild(el('span', { text: '$' }));
                box.appendChild(i);
                box.appendChild(el('span', { text: isDays ? 'días' : (isMoney ? 'MXN' : '') }));
                wrap.appendChild(box); return wrap;
            }
            if (op.input === 'daterange') {
                const cur = (v && typeof v === 'object' && !Array.isArray(v)) ? v : { from: '', to: '' };
                rule.value = cur;
                const a = el('input', { class: 'erp-input', type: 'date', 'aria-label': 'Desde' });
                const b = el('input', { class: 'erp-input', type: 'date', 'aria-label': 'Hasta' });
                a.value = cur.from || ''; b.value = cur.to || '';
                a.addEventListener('change', () => { rule.value = { from: a.value, to: b.value }; changed(); });
                b.addEventListener('change', () => { rule.value = { from: a.value, to: b.value }; changed(); });
                wrap.appendChild(el('div', { class: 'aud-range' }, [a, el('span', { text: 'a' }), b])); return wrap;
            }
            if (op.input === 'select') {
                const s = el('select', { class: 'erp-select', 'aria-label': 'Valor' });
                field.options.forEach((o) => { const opt = el('option', { value: o.value, text: o.label }); if (String(v) === o.value) opt.selected = true; s.appendChild(opt); });
                if (!field.options.some((o) => String(v) === o.value)) rule.value = field.options[0]?.value ?? '';
                s.addEventListener('change', () => { rule.value = s.value; changed(); });
                wrap.appendChild(s); return wrap;
            }
            // multi
            const selected = new Set((Array.isArray(v) ? v : []).map(String));
            rule.value = Array.from(selected);
            const det = el('details', { class: 'aud-multi' });
            const sum = el('summary');
            const paint = () => {
                const labels = field.options.filter((o) => selected.has(o.value)).map((o) => o.label);
                sum.textContent = labels.length ? labels.join(', ') : 'Elegir…';
            };
            const box = el('div', { class: 'aud-multi-list' });
            if (!field.options.length) box.appendChild(el('div', { class: 'aud-multi-empty', text: field.key === 'tags' ? 'Aún no hay etiquetas.' : 'Sin opciones.' }));
            field.options.forEach((o) => {
                const cb = el('input', { type: 'checkbox', value: o.value });
                cb.checked = selected.has(o.value);
                cb.addEventListener('change', () => {
                    cb.checked ? selected.add(o.value) : selected.delete(o.value);
                    rule.value = Array.from(selected); paint(); changed();
                });
                const lab = el('label', {}, [cb]);
                if (o.color && /^#[0-9a-fA-F]{3,8}$/.test(o.color)) {
                    const dot = el('i'); dot.style.cssText = 'width:9px;height:9px;border-radius:50%;display:inline-block;background:' + o.color; lab.appendChild(dot);
                }
                lab.appendChild(document.createTextNode(o.label));
                box.appendChild(lab);
            });
            paint();
            det.appendChild(sum); det.appendChild(box);
            wrap.appendChild(det); return wrap;
        }

        function renderRule(rule, idx) {
            let field = byKey[rule.field];
            if (!field) { field = catalog.find((f) => allowedGroups().includes(f.group)); rule.field = field.key; }
            let op = field.ops.find((o) => o.key === rule.op) || field.ops[0];
            rule.op = op.key;

            const fSel = fieldSelect(rule);
            fSel.addEventListener('change', () => { rule.field = fSel.value; rule.op = byKey[rule.field].ops[0].key; rule.value = null; render(); sync(); });
            const oSel = el('select', { class: 'erp-select', 'aria-label': 'Operador' });
            field.ops.forEach((o) => { const opt = el('option', { value: o.key, text: o.label }); if (o.key === op.key) opt.selected = true; oSel.appendChild(opt); });
            oSel.addEventListener('change', () => {
                const prev = op.input; rule.op = oSel.value; const next = field.ops.find((o) => o.key === rule.op).input;
                if (prev !== next) rule.value = null;
                render(); sync();
            });
            const rm = el('button', { type: 'button', class: 'aud-rule-remove', title: 'Quitar regla', 'aria-label': 'Quitar regla', text: '×' });
            rm.addEventListener('click', () => { rules.splice(idx, 1); render(); sync(); });

            return el('div', { class: 'aud-rule' }, [fSel, oSel, valueInput(rule, field, op), rm]);
        }

        function render() {
            list.innerHTML = '';
            rules.forEach((r, i) => list.appendChild(renderRule(r, i)));
            noRules.style.display = rules.length ? 'none' : '';
        }

        let timer = null, seq = 0;
        function sync() {
            hidden.value = JSON.stringify(rules);
            clearTimeout(timer);
            timer = setTimeout(preview, 400);
        }

        const prevCount = document.getElementById('audPrevCount');
        const prevList = document.getElementById('audPrevList');
        const prevCaption = document.getElementById('audPrevCaption');
        async function preview() {
            const mine = ++seq;
            prevList.classList.add('aud-loading');
            try {
                const res = await fetch(form.dataset.previewUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ entity: entitySel.value, match: form.querySelector('input[name=match]:checked')?.value || 'all', rules }),
                });
                if (mine !== seq) return;
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const data = await res.json();
                prevCount.textContent = Number(data.count).toLocaleString('es-MX');
                prevCaption.textContent = data.count === 1 ? 'contacto coincide' : 'contactos coinciden' + (data.count > data.members.length ? ' · primeros ' + data.members.length : '');
                prevList.innerHTML = '';
                data.members.forEach((m) => {
                    const li = el('li');
                    const head = el('div', { class: 'aud-pname' });
                    head.appendChild(el('span', { class: 'aud-type aud-type--' + m.type, text: m.type === 'lead' ? 'Lead' : 'Cliente' }));
                    head.appendChild(document.createTextNode(' '));
                    const a = el('a', { href: m.url, target: '_blank', rel: 'noopener', class: 'crm-link', text: m.name || '—' });
                    head.appendChild(a);
                    li.appendChild(head);
                    const sub = [m.company, m.email, m.phone].filter(Boolean).join(' · ');
                    if (sub) li.appendChild(el('div', { class: 'aud-psub', text: sub }));
                    if (m.tags && m.tags.length) {
                        const t = el('div');
                        m.tags.forEach((tg) => {
                            const chip = el('span', { class: 'aud-tag' });
                            const dot = el('i'); dot.style.background = /^#[0-9a-fA-F]{3,8}$/.test(tg.color || '') ? tg.color : '#9ca3af';
                            chip.appendChild(dot); chip.appendChild(document.createTextNode(tg.name));
                            t.appendChild(chip);
                        });
                        li.appendChild(t);
                    }
                    prevList.appendChild(li);
                });
                if (!data.members.length) prevList.appendChild(el('li', { class: 'aud-psub', text: 'Nadie coincide todavía con estas reglas.' }));
            } catch (e) {
                if (mine === seq) { prevCount.textContent = '—'; prevCaption.textContent = 'No se pudo calcular la vista previa.'; }
            } finally {
                if (mine === seq) prevList.classList.remove('aud-loading');
            }
        }

        document.getElementById('audAddRule').addEventListener('click', () => {
            const f = catalog.find((x) => allowedGroups().includes(x.group));
            rules.push({ field: f.key, op: f.ops[0].key, value: null });
            render(); sync();
        });
        entitySel.addEventListener('change', () => { render(); sync(); });
        form.querySelectorAll('input[name=match]').forEach((r) => r.addEventListener('change', sync));
        document.addEventListener('click', (e) => {
            document.querySelectorAll('.aud-multi[open]').forEach((d) => { if (!d.contains(e.target)) d.removeAttribute('open'); });
        });
        form.addEventListener('submit', () => { hidden.value = JSON.stringify(rules); });

        render();
        sync();
    })();
    </script>
@endsection
