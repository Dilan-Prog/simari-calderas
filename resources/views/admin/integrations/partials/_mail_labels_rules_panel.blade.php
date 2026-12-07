{{--
    Pestañas «Etiquetas» y «Reglas» del panel «Correo (buzón IMAP)».
    Variables: $mail (MailAccountController::panelData()), $mailCanEdit.
    Rutas: admin.integrations.mail-labels.*, admin.integrations.mail-rules.*.
--}}
@php
    $mailRuleCtl = \App\Http\Controllers\Backend\Integrations\MailRuleController::class;
    $mailLabels = $mail['labels'];
    $mailRules = $mail['rules'];
    $mailUsers = $mail['users'];
    $mailUserNames = $mailUsers->mapWithKeys(fn ($u) => [$u->id => trim($u->first_name . ' ' . $u->last_name)])->all();
    $mailLabelNames = $mailLabels->pluck('name', 'id')->all();
    $mailRuleOld = old('_rule_form') ? [
        'id'              => old('_rule_id'),
        'name'            => old('name'),
        'priority'        => old('priority'),
        'is_active'       => (bool) old('is_active'),
        'stop_processing' => (bool) old('stop_processing'),
        'conditions'      => array_values((array) old('conditions', [])),
        'actions'         => array_values((array) old('actions', [])),
    ] : null;
    $mailRuleConfig = [
        'fields'        => \App\Models\Mail\EmailRule::FIELDS,
        'ops'           => \App\Models\Mail\EmailRule::OPS,
        'actions'       => \App\Models\Mail\EmailRule::ACTIONS,
        'flagActions'   => $mailRuleCtl::FLAG_ACTIONS,
        'categories'    => \App\Models\Mail\EmailThread::CATEGORIES,
        'labels'        => $mailLabels->map(fn ($l) => ['id' => $l->id, 'name' => $l->name])->values(),
        'users'         => $mailUsers->map(fn ($u) => ['id' => $u->id, 'name' => trim($u->first_name . ' ' . $u->last_name)])->values(),
        'customerNames' => (object) $mail['customerNames'],
        'supplierNames' => (object) $mail['supplierNames'],
        'lookupUrl'     => route('admin.integrations.mail-rules.lookup'),
        'storeUrl'      => route('admin.integrations.mail-rules.store'),
        'updateUrl'     => route('admin.integrations.mail-rules.update', ['rule' => '__ID__']),
        'suggestions'   => $mailRuleCtl::suggestions(),
        'old'           => $mailRuleOld,
    ];
    $mailActionText = function (array $a) use ($mailLabelNames, $mailUserNames, $mail) {
        $type = $a['type'] ?? '';
        $label = \App\Models\Mail\EmailRule::ACTIONS[$type] ?? $type;
        $v = $a['value'] ?? null;
        $val = match ($type) {
            'label'         => $mailLabelNames[$v] ?? '(etiqueta eliminada)',
            'category'      => \App\Models\Mail\EmailThread::CATEGORIES[$v] ?? $v,
            'assign'        => $mailUserNames[$v] ?? ('usuario #' . $v),
            'link_customer' => $mail['customerNames'][$v] ?? ('cliente #' . $v),
            'link_supplier' => $mail['supplierNames'][$v] ?? ('proveedor #' . $v),
            default         => null,
        };

        return $val !== null ? "{$label}: {$val}" : $label;
    };
@endphp

<style>
    .mailcfg-chip { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 99px; font-size: 12px; font-weight: 600; color: #fff; }
    .mailcfg-row-form { display: flex; flex-wrap: wrap; gap: 8px; align-items: flex-end; }
    .mailcfg-row-form .pform-field { margin: 0; }
    .mailcfg-color { width: 46px; height: 38px; padding: 2px; border: 1px solid #d1d5db; border-radius: 8px; background: #fff; cursor: pointer; }
    .mailcfg-rule-list li { margin: 0 0 2px; }
    .mailcfg-editor { border: 2px solid #ff6213; border-radius: 12px; padding: 16px 18px; margin: 16px 0; background: #fff; display: none; }
    .mailcfg-editor.show { display: block; }
    .mailcfg-cond { display: grid; grid-template-columns: minmax(150px, 1fr) minmax(130px, 1fr) minmax(160px, 2fr) auto; gap: 8px; margin-bottom: 8px; align-items: start; }
    .mailcfg-act { display: grid; grid-template-columns: minmax(170px, 1fr) minmax(200px, 2fr) auto; gap: 8px; margin-bottom: 8px; align-items: start; }
    @media (max-width: 640px) { .mailcfg-cond, .mailcfg-act { grid-template-columns: 1fr; } }
    .mailcfg-x { background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; height: 38px; width: 38px; cursor: pointer; color: #6b7280; font-size: 16px; }
    .mailcfg-lookup { position: relative; }
    .mailcfg-lookup-list { position: absolute; z-index: 30; left: 0; right: 0; top: 100%; background: #fff; border: 1px solid #e5e7eb; border-radius: 8px; box-shadow: 0 8px 24px rgba(0,0,0,.08); max-height: 220px; overflow-y: auto; display: none; }
    .mailcfg-lookup-list.show { display: block; }
    .mailcfg-lookup-list button { display: block; width: 100%; text-align: left; padding: 8px 10px; border: 0; background: #fff; font-size: 13px; cursor: pointer; }
    .mailcfg-lookup-list button:hover { background: #fff7f2; }
    .mailcfg-sugg { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 10px; }
    .mailcfg-sugg > div { border: 1px dashed #d1d5db; border-radius: 10px; padding: 12px 14px; }
    .mailcfg-sugg strong { display: block; font-size: 14px; margin-bottom: 4px; }
    .mailcfg-inactive td { opacity: .55; }
</style>

{{-- ================= Etiquetas ================= --}}
<div class="integr-tab-content" data-tab-content="etiquetas">
    <div class="pform-panel-wrap">
        <div class="pform-panel">
            <h2 class="pform-panel-title">Etiquetas</h2>
            <p class="pform-hint" style="margin-bottom:16px;">
                Sirven para clasificar conversaciones en la Gestión de correos (a mano o con reglas).
                Al eliminar una etiqueta se quita de las conversaciones; los correos no se borran.
            </p>

            @if ($mailCanEdit)
                <form method="POST" action="{{ route('admin.integrations.mail-labels.store') }}" class="mailcfg-row-form" style="margin-bottom:18px;">
                    @csrf
                    <div class="pform-field" style="flex:1 1 220px;">
                        <label class="pform-label" for="mail_label_new_name">Nueva etiqueta</label>
                        <input type="text" id="mail_label_new_name" name="name" class="pform-input" maxlength="60" required placeholder="Ej. Urgente">
                    </div>
                    <div class="pform-field">
                        <label class="pform-label" for="mail_label_new_color">Color</label>
                        <input type="color" id="mail_label_new_color" name="color" class="mailcfg-color" value="#3b82f6">
                    </div>
                    <div class="pform-field" style="width:110px;">
                        <label class="pform-label" for="mail_label_new_order">Orden</label>
                        <input type="number" id="mail_label_new_order" name="sort_order" class="pform-input" min="0" max="65535" value="100">
                    </div>
                    <button type="submit" class="pform-btn primary">Agregar</button>
                </form>
            @endif

            @if ($mailLabels->isEmpty())
                <p class="mailcfg-muted">Aún no hay etiquetas.</p>
            @else
                <div style="overflow-x:auto;">
                    <table class="mailcfg-table">
                        <thead>
                            <tr><th>Etiqueta</th><th>Color</th><th>Orden</th><th>Conversaciones</th><th></th></tr>
                        </thead>
                        <tbody>
                            @foreach ($mailLabels as $label)
                                <tr>
                                    @if ($mailCanEdit)
                                        <td>
                                            <form method="POST" id="mailLabelForm{{ $label->id }}" action="{{ route('admin.integrations.mail-labels.update', $label) }}">
                                                @csrf @method('PUT')
                                            </form>
                                            <input type="text" name="name" form="mailLabelForm{{ $label->id }}" class="pform-input" maxlength="60" required value="{{ $label->name }}" style="min-width:160px;">
                                        </td>
                                        <td><input type="color" name="color" form="mailLabelForm{{ $label->id }}" class="mailcfg-color" value="{{ $label->color }}"></td>
                                        <td><input type="number" name="sort_order" form="mailLabelForm{{ $label->id }}" class="pform-input" min="0" max="65535" value="{{ $label->sort_order }}" style="width:90px;"></td>
                                    @else
                                        <td><span class="mailcfg-chip" style="background:{{ $label->color }}">{{ $label->name }}</span></td>
                                        <td>{{ $label->color }}</td>
                                        <td>{{ $label->sort_order }}</td>
                                    @endif
                                    <td>{{ number_format($label->threads_count) }}</td>
                                    <td style="white-space:nowrap;">
                                        @if ($mailCanEdit)
                                            <button type="submit" form="mailLabelForm{{ $label->id }}" class="mailcfg-btn-ghost" style="padding:6px 10px;">Guardar</button>
                                            <form method="POST" action="{{ route('admin.integrations.mail-labels.destroy', $label) }}" style="display:inline;"
                                                onsubmit="return confirm('¿Eliminar la etiqueta «{{ addslashes($label->name) }}»?{{ $label->threads_count ? ' Se quitará de ' . $label->threads_count . ' conversación(es).' : '' }}');">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="mailcfg-btn-danger">Eliminar</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</div>

{{-- ================= Reglas ================= --}}
<div class="integr-tab-content" data-tab-content="reglas">
    <div class="pform-panel-wrap">
        <div class="pform-panel">
            <h2 class="pform-panel-title">Reglas</h2>
            <p class="pform-hint" style="margin-bottom:14px;">
                Cuando llega un correo, las reglas activas se revisan en orden de prioridad (número menor primero).
                Si se cumplen <strong>todas</strong> las condiciones de una regla, se aplican sus acciones.
                «Detener aquí» evita que se revisen las reglas siguientes.
            </p>

            @if ($mailCanEdit)
                <div class="mailcfg-actions" style="margin-bottom:14px;">
                    <button type="button" class="pform-btn primary" id="mailRuleNewBtn">+ Nueva regla</button>
                    <form method="POST" action="{{ route('admin.integrations.mail-rules.apply') }}" style="margin:0;"
                        onsubmit="return confirm('¿Aplicar las reglas activas a los últimos {{ $mailRuleCtl::APPLY_LIMIT }} correos importados?');">
                        @csrf
                        <button type="submit" class="mailcfg-btn-ghost">Aplicar a correos existentes</button>
                    </form>
                    <span class="mailcfg-muted">Vuelve a correr las reglas sobre los últimos {{ number_format($mailRuleCtl::APPLY_LIMIT) }} correos.</span>
                </div>
            @endif

            @if (old('_rule_form') && $errors->any())
                <div class="mailcfg-err">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
            @endif

            {{-- Editor (crear / editar) --}}
            @if ($mailCanEdit)
                <div class="mailcfg-editor" id="mailRuleEditor">
                    <form method="POST" id="mailRuleForm" action="{{ route('admin.integrations.mail-rules.store') }}">
                        @csrf
                        <input type="hidden" name="_method" value="POST" id="mailRuleMethod">
                        <input type="hidden" name="_rule_form" value="1">
                        <input type="hidden" name="_rule_id" value="" id="mailRuleId">
                        <h3 style="margin:0 0 12px;font-size:16px;" id="mailRuleTitle">Nueva regla</h3>
                        <div class="mailcfg-grid">
                            <div class="pform-field">
                                <label class="pform-label" for="mail_rule_name">Nombre</label>
                                <input type="text" id="mail_rule_name" name="name" class="pform-input" maxlength="120" required>
                            </div>
                            <div class="pform-field">
                                <label class="pform-label" for="mail_rule_priority">Prioridad</label>
                                <input type="number" id="mail_rule_priority" name="priority" class="pform-input" min="0" max="65535" value="100">
                                <p class="pform-hint">Número menor = se revisa antes.</p>
                            </div>
                        </div>

                        <label class="pform-label">Si se cumplen todas estas condiciones…</label>
                        <div id="mailRuleConds"></div>
                        <button type="button" class="mailcfg-btn-ghost" id="mailRuleAddCond" style="margin-bottom:16px;">+ Condición</button>

                        <label class="pform-label">…hacer esto:</label>
                        <div id="mailRuleActs"></div>
                        <button type="button" class="mailcfg-btn-ghost" id="mailRuleAddAct" style="margin-bottom:16px;">+ Acción</button>

                        <div class="pform-field" style="display:flex;gap:22px;flex-wrap:wrap;">
                            <input type="hidden" name="is_active" value="0">
                            <label class="mailcfg-switch"><input type="checkbox" name="is_active" value="1" id="mail_rule_active" checked> Activa</label>
                            <input type="hidden" name="stop_processing" value="0">
                            <label class="mailcfg-switch"><input type="checkbox" name="stop_processing" value="1" id="mail_rule_stop"> Detener aquí (no revisar más reglas)</label>
                        </div>

                        <div class="mailcfg-actions">
                            <button type="submit" class="pform-btn primary">Guardar regla</button>
                            <button type="button" class="mailcfg-btn-ghost" id="mailRuleCancel">Cancelar</button>
                        </div>
                    </form>
                </div>
            @endif

            @if ($mailRules->isEmpty())
                <p class="mailcfg-muted">Aún no hay reglas.</p>
            @else
                <div style="overflow-x:auto;">
                    <table class="mailcfg-table">
                        <thead>
                            <tr><th>Prioridad</th><th>Regla</th><th>Condiciones</th><th>Acciones</th><th>Activa</th><th></th></tr>
                        </thead>
                        <tbody>
                            @foreach ($mailRules as $rule)
                                <tr class="{{ $rule->is_active ? '' : 'mailcfg-inactive' }}">
                                    <td>{{ $rule->priority }}</td>
                                    <td><strong>{{ $rule->name }}</strong>@if ($rule->stop_processing)<div class="mailcfg-muted">Detiene las siguientes</div>@endif</td>
                                    <td>
                                        <ul class="mailcfg-rule-list" style="margin:0;padding-left:16px;">
                                            @foreach ((array) $rule->conditions as $c)
                                                <li>{{ \App\Models\Mail\EmailRule::FIELDS[$c['field'] ?? ''] ?? ($c['field'] ?? '') }}
                                                    {{ \App\Models\Mail\EmailRule::OPS[$c['op'] ?? ''] ?? ($c['op'] ?? '') }}
                                                    «{{ $c['value'] ?? '' }}»</li>
                                            @endforeach
                                        </ul>
                                    </td>
                                    <td>
                                        <ul class="mailcfg-rule-list" style="margin:0;padding-left:16px;">
                                            @foreach ((array) $rule->actions as $a)
                                                <li>{{ $mailActionText((array) $a) }}</li>
                                            @endforeach
                                        </ul>
                                    </td>
                                    <td>
                                        <label class="mailcfg-switch">
                                            <input type="checkbox" class="mail-rule-toggle" {{ $rule->is_active ? 'checked' : '' }} {{ $mailCanEdit ? '' : 'disabled' }}
                                                data-url="{{ route('admin.integrations.mail-rules.toggle', $rule) }}">
                                        </label>
                                    </td>
                                    <td style="white-space:nowrap;">
                                        @if ($mailCanEdit)
                                            <button type="button" class="mailcfg-btn-ghost mail-rule-edit" style="padding:6px 10px;"
                                                data-rule="{{ json_encode($rule->only(['id', 'name', 'priority', 'is_active', 'stop_processing', 'conditions', 'actions'])) }}">Editar</button>
                                            <form method="POST" action="{{ route('admin.integrations.mail-rules.destroy', $rule) }}" style="display:inline;"
                                                onsubmit="return confirm('¿Eliminar la regla «{{ addslashes($rule->name) }}»?');">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="mailcfg-btn-danger">Eliminar</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @if ($mailCanEdit)
                <h3 class="pform-panel-title" style="font-size:15px;margin:22px 0 8px;padding-top:16px;border-top:1px solid #e5e7eb;">Sugerencias</h3>
                <p class="pform-hint" style="margin-bottom:10px;">Reglas comunes para empezar. No se crean solas: pulsa «Usar» para abrir el editor con la sugerencia y ajústala antes de guardar.</p>
                <div class="mailcfg-sugg">
                    @foreach ($mailRuleCtl::suggestions() as $i => $s)
                        <div>
                            <strong>{{ $s['name'] }}</strong>
                            <p class="mailcfg-muted" style="margin:0 0 8px;">{{ $s['description'] }}</p>
                            <button type="button" class="mailcfg-btn-ghost mail-rule-suggest" data-index="{{ $i }}" style="padding:6px 10px;">Usar esta sugerencia</button>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>

@if ($mailCanEdit)
<script>
(function () {
    const CFG = @json($mailRuleConfig);
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('#mailRuleForm input[name="_token"]')?.value || '';
    const editor = document.getElementById('mailRuleEditor');
    const form = document.getElementById('mailRuleForm');
    const condsBox = document.getElementById('mailRuleConds');
    const actsBox = document.getElementById('mailRuleActs');
    if (!editor || !form) return;

    const el = (tag, attrs = {}, children = []) => {
        const n = document.createElement(tag);
        Object.entries(attrs).forEach(([k, v]) => {
            if (k === 'class') n.className = v; else if (k === 'text') n.textContent = v; else n.setAttribute(k, v);
        });
        children.forEach(c => n.appendChild(c));
        return n;
    };
    const select = (options, value, cls = 'pform-input') => {
        const s = el('select', { class: cls });
        options.forEach(([v, label]) => {
            const o = el('option', { value: v, text: label });
            if (String(v) === String(value ?? '')) o.selected = true;
            s.appendChild(o);
        });
        return s;
    };
    const removeBtn = row => {
        const b = el('button', { type: 'button', class: 'mailcfg-x', title: 'Quitar', text: '×' });
        b.addEventListener('click', () => row.remove());
        return b;
    };

    // ---- Condiciones ----
    const addCond = (c = {}) => {
        const row = el('div', { class: 'mailcfg-cond' });
        const f = select(Object.entries(CFG.fields), c.field || 'from');
        f.dataset.name = 'field';
        const o = select(Object.entries(CFG.ops), c.op || 'contains');
        o.dataset.name = 'op';
        const v = el('input', { type: 'text', class: 'pform-input', maxlength: '255', placeholder: 'valor (ej. @proveedor.com)' });
        v.value = c.value ?? '';
        v.dataset.name = 'value';
        [f, o, v, removeBtn(row)].forEach(n => row.appendChild(n));
        condsBox.appendChild(row);
    };

    // ---- Acciones ----
    const lookupInput = (type, value) => {
        const wrap = el('div', { class: 'mailcfg-lookup' });
        const names = type === 'link_customer' ? CFG.customerNames : CFG.supplierNames;
        const hidden = el('input', { type: 'hidden' });
        hidden.dataset.name = 'value';
        hidden.value = value ?? '';
        const text = el('input', { type: 'text', class: 'pform-input', placeholder: type === 'link_customer' ? 'Buscar cliente (nombre, empresa o correo)…' : 'Buscar proveedor (empresa, contacto o correo)…', autocomplete: 'off' });
        text.value = value ? (names[value] || ('#' + value)) : '';
        const list = el('div', { class: 'mailcfg-lookup-list' });
        let timer = null;
        text.addEventListener('input', () => {
            hidden.value = '';
            clearTimeout(timer);
            const q = text.value.trim();
            if (q.length < 2) { list.classList.remove('show'); return; }
            timer = setTimeout(async () => {
                try {
                    const url = CFG.lookupUrl + '?type=' + (type === 'link_customer' ? 'customer' : 'supplier') + '&q=' + encodeURIComponent(q);
                    const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                    const rows = await res.json();
                    list.innerHTML = '';
                    if (!rows.length) list.appendChild(el('div', { class: 'mailcfg-muted', style: 'padding:8px 10px;', text: 'Sin resultados' }));
                    rows.forEach(r => {
                        const b = el('button', { type: 'button', text: r.label });
                        b.addEventListener('click', () => { hidden.value = r.id; text.value = r.label; list.classList.remove('show'); });
                        list.appendChild(b);
                    });
                    list.classList.add('show');
                } catch (e) {}
            }, 250);
        });
        text.addEventListener('blur', () => setTimeout(() => list.classList.remove('show'), 200));
        [hidden, text, list].forEach(n => wrap.appendChild(n));
        return wrap;
    };
    const valueInput = (type, value) => {
        let node;
        if (type === 'label') {
            node = CFG.labels.length
                ? select([['', '— Elige etiqueta —'], ...CFG.labels.map(l => [l.id, l.name])], value)
                : el('div', { class: 'mailcfg-muted', style: 'padding-top:10px;', text: 'Primero crea etiquetas en la pestaña Etiquetas.' });
        } else if (type === 'category') {
            node = select([['', '— Elige categoría —'], ...Object.entries(CFG.categories)], value);
        } else if (type === 'assign') {
            node = select([['', '— Elige usuario —'], ...CFG.users.map(u => [u.id, u.name])], value);
        } else if (type === 'link_customer' || type === 'link_supplier') {
            return lookupInput(type, value);
        } else {
            return el('div', { class: 'mailcfg-muted', style: 'padding-top:10px;', text: 'Sin valor.' });
        }
        if (node.tagName === 'SELECT') node.dataset.name = 'value';
        return node;
    };
    const addAct = (a = {}) => {
        const row = el('div', { class: 'mailcfg-act' });
        const t = select(Object.entries(CFG.actions), a.type || 'label');
        t.dataset.name = 'type';
        let v = valueInput(t.value, a.value);
        t.addEventListener('change', () => { const nv = valueInput(t.value, null); row.replaceChild(nv, v); v = nv; });
        [t, v, removeBtn(row)].forEach(n => row.appendChild(n));
        actsBox.appendChild(row);
    };

    // ---- Abrir / cerrar ----
    const open = (rule, isEdit) => {
        rule = rule || {};
        document.getElementById('mailRuleTitle').textContent = isEdit ? 'Editar regla' : 'Nueva regla';
        form.action = isEdit ? CFG.updateUrl.replace('__ID__', rule.id) : CFG.storeUrl;
        document.getElementById('mailRuleMethod').value = isEdit ? 'PUT' : 'POST';
        document.getElementById('mailRuleId').value = isEdit ? rule.id : '';
        document.getElementById('mail_rule_name').value = rule.name || '';
        document.getElementById('mail_rule_priority').value = rule.priority ?? 100;
        document.getElementById('mail_rule_active').checked = rule.is_active === undefined ? true : !!rule.is_active;
        document.getElementById('mail_rule_stop').checked = !!rule.stop_processing;
        condsBox.innerHTML = '';
        actsBox.innerHTML = '';
        (rule.conditions && rule.conditions.length ? rule.conditions : [{}]).forEach(addCond);
        (rule.actions && rule.actions.length ? rule.actions : [{}]).forEach(addAct);
        editor.classList.add('show');
        editor.scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    document.getElementById('mailRuleNewBtn')?.addEventListener('click', () => open({}, false));
    document.getElementById('mailRuleCancel')?.addEventListener('click', () => editor.classList.remove('show'));
    document.getElementById('mailRuleAddCond')?.addEventListener('click', () => addCond());
    document.getElementById('mailRuleAddAct')?.addEventListener('click', () => addAct());
    document.querySelectorAll('.mail-rule-edit').forEach(b => b.addEventListener('click', () => {
        try { open(JSON.parse(b.dataset.rule), true); } catch (e) {}
    }));
    document.querySelectorAll('.mail-rule-suggest').forEach(b => b.addEventListener('click', () => {
        const s = CFG.suggestions[Number(b.dataset.index)];
        if (s) open(Object.assign({}, s, { is_active: true }), false);
    }));

    // Antes de enviar: nombres conditions[i][campo] / actions[i][campo] con índices consecutivos.
    form.addEventListener('submit', () => {
        condsBox.querySelectorAll('.mailcfg-cond').forEach((row, i) =>
            row.querySelectorAll('[data-name]').forEach(n => n.name = 'conditions[' + i + '][' + n.dataset.name + ']'));
        actsBox.querySelectorAll('.mailcfg-act').forEach((row, i) => {
            const hasValue = row.querySelector('[data-name="value"]');
            row.querySelectorAll('[data-name]').forEach(n => n.name = 'actions[' + i + '][' + n.dataset.name + ']');
            if (!hasValue) {
                const h = el('input', { type: 'hidden', name: 'actions[' + i + '][value]', value: '' });
                row.appendChild(h);
            }
        });
    });

    // Reabrir con lo capturado si falló la validación.
    if (CFG.old) open(CFG.old, !!CFG.old.id);

    // ---- Activar / desactivar ----
    document.querySelectorAll('.mail-rule-toggle').forEach(chk => chk.addEventListener('change', async () => {
        const fd = new FormData();
        fd.append('_method', 'PATCH');
        fd.append('is_active', chk.checked ? '1' : '0');
        try {
            const res = await fetch(chk.dataset.url, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' } });
            if (!res.ok) throw new Error();
            chk.closest('tr')?.classList.toggle('mailcfg-inactive', !chk.checked);
        } catch (e) {
            chk.checked = !chk.checked;
            alert('No se pudo cambiar la regla.');
        }
    }));
})();
</script>
@endif
