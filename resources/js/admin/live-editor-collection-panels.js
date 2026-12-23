/**
 * live-editor-collection-panels.js
 *
 * Paneles del editor en vivo exclusivos de Colecciones (paridad con el modal
 * antiguo de admin/collections): "Información general" y "Productos y tipo".
 *
 * Contrato del contexto `ctx` (lo arma service-page-live-editor.js):
 *   editPanel        HTMLElement (#leEditPanel) donde se renderiza el panel
 *   DATA             window.__LIVE_EDITOR__ con las claves:
 *                      generalUrl, settingsUrl, productsSearchUrl,
 *                      productsAddUrl, productsRemoveUrlTemplate (con __ID__),
 *                      productsReorderUrl, ruleOptions {categories, brands}
 *                      [opcional] tagsSuggestUrl (GET ?q= -> ["etiqueta", ...])
 *                      [opcional] tagsF4Url (lupa F4 de etiquetas; requiere sap-f4.js)
 *                      [opcional] previewCountUrl (POST conteo en vivo del borrador)
 *   csrfToken        string
 *   escHtml(s)       escape HTML
 *   field(label, innerHtml, extraClass?)  helper del editor de servicios
 *   markDirty()      (se acepta pero estos paneles guardan por su cuenta)
 *   schedulePreview() refresca el iframe de vista previa
 *   generalData      objeto mutable {name, slug, description, image_url,
 *                    sort_order, is_active, seo_title, seo_description,
 *                    og_image_url, faqs:[{question,answer}], public_path}
 *   collectionState  objeto mutable {type, match_type, rules:[{field,operator,
 *                    value}], products:[{id,name,sku,thumb}]}
 *                    conditions (Collection::editorConditionsState): groups,
 *                    include, exclude, supports_groups, supports_overrides
 *   showToast?(msg, type?)   cae a window.showCenterToast
 *   openDeleteModal?(label, onConfirm)  si existe se usa para quitar productos
 *   pageHeading      HTMLElement del encabezado (opcional)
 *   openImagePicker  function(inputId|null, {onSelect}) (cae a window.openImagePicker)
 */
import Sortable from 'sortablejs';

const RULE_FIELDS = [
    { value: 'tag', label: 'Etiqueta' },
    { value: 'category_id', label: 'Categoría' },
    { value: 'brand_id', label: 'Marca' },
    { value: 'price', label: 'Precio' },
];
const RULE_OPERATORS = [
    { value: 'equals', label: 'Es igual a' },
    { value: 'greater_than', label: 'Mayor que' },
    { value: 'less_than', label: 'Menor que' },
];

const IMG_ICON = '<svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="3" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/></svg>';

export function collectionPanelsDefaults() {
    return {
        generalData: {
            name: '', slug: '', description: '', image_url: '', image_alt: '', sort_order: 0, is_active: true, show_products: true,
            seo_title: '', seo_description: '', og_image_url: '', og_image_alt: '', faqs: [], public_path: '',
        },
        collectionState: {
            type: 'manual',           // 'manual' | 'automatic'
            match_type: null,         // 'all' | 'any' (solo automática; se lee de lo guardado)
            rules: [],                // [{field:'tag|category_id|brand_id|price', operator:'equals|greater_than|less_than', value:''}]
            products: [],             // [{id, name, sku, thumb}] (solo manual)
        },
    };
}

function slugify(value) {
    return String(value ?? '').toLowerCase()
        .normalize('NFD').replace(/[^\x00-\x7F]/g, '')
        .replace(/[^a-z0-9\s-]/g, '')
        .trim().replace(/\s+/g, '-');
}

function toast(ctx, msg, type) {
    if (typeof ctx.showToast === 'function') ctx.showToast(msg, type);
    else if (window.showCenterToast) window.showCenterToast(msg, type);
}

function pickImage(ctx, onSelect) {
    const fn = ctx.openImagePicker || window.openImagePicker;
    if (typeof fn === 'function') fn(null, { onSelect: (v) => onSelect(typeof v === 'string' ? v : (v && (v.url || v.image_url)) || '') });
}

function headerHtml(title, subtitle, iconPath) {
    return `
        <div class="live-editor-panel-header">
            <span class="live-editor-panel-header-info">
                <span class="live-editor-block-icon">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${iconPath}</svg>
                </span>
                <span><strong>${title}</strong><small>${subtitle}</small></span>
            </span>
        </div>`;
}

// ════════════════════════════════════════════════════════════════════
// Panel: Información general
// ════════════════════════════════════════════════════════════════════
export function renderCollectionGeneralPanel(ctx) {
    const { editPanel, escHtml, field, generalData } = ctx;
    generalData.faqs = Array.isArray(generalData.faqs) ? generalData.faqs : [];

    const imgField = (id, value, placeholder) => `
        <div class="img-picker-field" style="display:flex;gap:8px;">
            <input type="text" class="users-manager-input" id="${id}" value="${escHtml(value)}" placeholder="${placeholder}" style="flex:1;">
            <button type="button" class="img-picker-trigger-btn" data-pick="${id}">${IMG_ICON} Seleccionar</button>
        </div>`;

    editPanel.innerHTML = `
        ${headerHtml('Información general', 'Nombre, slug, imagen, SEO y preguntas frecuentes', '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>')}
        ${field('Nombre', `<input type="text" class="users-manager-input" id="leColName" value="${escHtml(generalData.name)}">`)}
        ${field('Slug (URL)', `
            <div style="display:flex;gap:8px;">
                <input type="text" class="users-manager-input" id="leColSlug" value="${escHtml(generalData.slug)}" style="flex:1;">
                <button type="button" id="leColSlugGenerate" class="live-editor-btn live-editor-btn--outline" title="Generar a partir del nombre">Generar</button>
            </div>
            <label style="display:flex;align-items:flex-start;gap:8px;margin-top:8px;font-weight:400;font-size:13px;color:#374151;">
                <input type="checkbox" id="leColRedirect" checked style="margin-top:2px;">
                <span>Redirigir la URL anterior (301) si cambias el slug
                    <small style="display:block;color:#6B7280;font-size:12px;">Quien entre a /coleccion/<span id="leColOldSlug">${escHtml(generalData.slug)}</span> llegará a la nueva URL. ${ctx.DATA && ctx.DATA.redirectsUrl ? `<a href="${escHtml(ctx.DATA.redirectsUrl)}" target="_blank" rel="noopener">Administrar redirecciones</a>` : ''}</small>
                </span>
            </label>
            <div id="leColLinks" style="display:none;margin-top:8px;padding:8px 10px;border:1px solid #E5E7EB;border-radius:6px;background:#F9FAFB;font-size:13px;color:#374151;"></div>`)}
        ${field('Descripción', `<textarea class="users-manager-input client-modal-textarea" id="leColDesc" rows="3">${escHtml(generalData.description)}</textarea>`)}
        ${field('URL de imagen', imgField('leColImage', generalData.image_url, 'https://...'))}
        ${field('ALT de la imagen principal', `<input type="text" class="users-manager-input" id="leColImageAlt" maxlength="255" value="${escHtml(generalData.image_alt ?? '')}" placeholder="Describe la imagen (accesibilidad y SEO)">`)}
        ${field('Orden', `<input type="number" min="0" step="1" class="users-manager-input" id="leColSort" value="${escHtml(generalData.sort_order ?? 0)}">`)}
        ${field('Estado', `
            <label style="display:flex;align-items:center;gap:8px;font-weight:400;font-size:13px;color:#374151;">
                <input type="checkbox" id="leColActive" ${generalData.is_active ? 'checked' : ''}> Activa (visible en el sitio público)
            </label>`)}
        ${field('Contenido de la página', `
            <select class="users-manager-select" id="leColShowProducts">
                <option value="1" ${generalData.show_products !== false ? 'selected' : ''}>Con productos</option>
                <option value="0" ${generalData.show_products === false ? 'selected' : ''}>Solo texto (sin productos)</option>
            </select>
            <small style="display:block;margin-top:4px;color:#6B7280;font-size:12px;">"Solo texto" oculta el contador y la cuadrícula de productos en la página pública.</small>`)}
        <div class="show-user-divider" style="margin:10px 0;"></div>
        ${field('Título SEO (máx. 160)', `
            <input type="text" class="users-manager-input" id="leColSeoTitle" value="${escHtml(generalData.seo_title)}" maxlength="160">
            <div class="pform-char-row"><span class="pform-char-count" id="leColSeoTitleCount">0/160</span></div>`)}
        ${field('Descripción SEO (máx. 500)', `
            <textarea class="users-manager-input client-modal-textarea" id="leColSeoDesc" rows="2" maxlength="500">${escHtml(generalData.seo_description)}</textarea>
            <div class="pform-char-row"><span class="pform-char-count" id="leColSeoDescCount">0/500</span></div>`)}
        ${field('Imagen para redes (Open Graph, 1200x630 recomendado)', imgField('leColOg', generalData.og_image_url, 'https://...'))}
        ${field('ALT de la imagen OG', `<input type="text" class="users-manager-input" id="leColOgAlt" maxlength="255" value="${escHtml(generalData.og_image_alt ?? '')}" placeholder="Describe la imagen que se muestra al compartir">`)}
        <div class="show-user-divider" style="margin:10px 0;"></div>
        ${field('Preguntas frecuentes de la colección', `
            <div id="leColFaqRows" class="hs-faq-items"></div>
            <button type="button" id="leColFaqAdd" class="button-secondary size-adjustment" style="margin-top:10px;">+ Agregar pregunta</button>`)}
        <div id="leColErrors" class="user-manager-errors" style="display:none;margin-bottom:10px;"></div>
        <button type="button" id="leColSaveBtn" class="live-editor-btn live-editor-btn--solid live-editor-btn--block">Guardar información general</button>
    `;

    const $ = (id) => editPanel.querySelector('#' + id);

    // Contadores de caracteres (mismo estilo que el modal antiguo).
    const updateCounters = () => {
        $('leColSeoTitleCount').textContent = $('leColSeoTitle').value.length + '/160';
        $('leColSeoDescCount').textContent = $('leColSeoDesc').value.length + '/500';
    };
    $('leColSeoTitle').addEventListener('input', updateCounters);
    $('leColSeoDesc').addEventListener('input', updateCounters);
    updateCounters();

    $('leColSlugGenerate').addEventListener('click', () => {
        $('leColSlug').value = slugify($('leColName').value);
    });

    editPanel.querySelectorAll('[data-pick]').forEach((btn) => {
        btn.addEventListener('click', () => {
            const input = $(btn.dataset.pick);
            pickImage(ctx, (url) => { if (url) input.value = url; });
        });
    });

    // Repetidor de FAQ -- re-renderiza al agregar/quitar (sin <form>).
    const renderFaqs = () => {
        const rows = $('leColFaqRows');
        rows.innerHTML = '';
        generalData.faqs.forEach((item, i) => {
            const row = document.createElement('div');
            row.className = 'hs-faq-row';
            row.innerHTML = `
                <div class="hs-faq-row-head">
                    <span class="hs-faq-row-num">${i + 1}</span>
                    <div class="hs-faq-row-actions">
                        <button type="button" class="hs-faq-btn hs-faq-remove" title="Eliminar">&times;</button>
                    </div>
                </div>
                <input type="text" class="users-manager-input hs-faq-question" placeholder="Pregunta" value="${escHtml(item.question)}">
                <textarea class="users-manager-input client-modal-textarea hs-faq-answer" rows="2" placeholder="Respuesta">${escHtml(item.answer)}</textarea>`;
            row.querySelector('.hs-faq-question').addEventListener('input', (e) => { item.question = e.target.value; });
            row.querySelector('.hs-faq-answer').addEventListener('input', (e) => { item.answer = e.target.value; });
            row.querySelector('.hs-faq-remove').addEventListener('click', () => {
                generalData.faqs.splice(i, 1);
                renderFaqs();
            });
            rows.appendChild(row);
        });
    };
    renderFaqs();
    $('leColFaqAdd').addEventListener('click', () => {
        generalData.faqs.push({ question: '', answer: '' });
        renderFaqs();
    });

    $('leColSaveBtn').addEventListener('click', () => saveCollectionGeneral(ctx));
}

async function saveCollectionGeneral(ctx) {
    const { editPanel, DATA, generalData, csrfToken } = ctx;
    const $ = (id) => editPanel.querySelector('#' + id);
    const btn = $('leColSaveBtn');
    const errorsBox = $('leColErrors');
    errorsBox.style.display = 'none';
    errorsBox.innerHTML = '';
    editPanel.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));

    const payload = {
        name: $('leColName').value,
        slug: $('leColSlug').value,
        redirect_old_slug: $('leColRedirect').checked,
        description: $('leColDesc').value,
        image_url: $('leColImage').value,
        image_alt: $('leColImageAlt').value,
        sort_order: $('leColSort').value,
        is_active: $('leColActive').checked,
        show_products: $('leColShowProducts').value === '1',
        seo_title: $('leColSeoTitle').value,
        seo_description: $('leColSeoDesc').value,
        og_image_url: $('leColOg').value,
        og_image_alt: $('leColOgAlt').value,
        faq_items: generalData.faqs || [],
    };

    btn.disabled = true;
    const originalText = btn.textContent;
    btn.textContent = 'Guardando...';

    try {
        const res = await fetch(DATA.generalUrl, {
            method: 'PUT',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
            body: JSON.stringify(payload),
        });
        if (res.status === 419) {
            errorsBox.innerHTML = '<p>Tu sesión expiró. Recarga la página e intenta de nuevo.</p>';
            errorsBox.style.display = 'block';
            return;
        }
        const data = await res.json();

        if (res.ok) {
            // Se acepta {collection:{...}} (por analogía con servicePage) o los campos planos.
            const saved = data.collection || data.servicePage || data.generalData || null;
            if (saved) Object.assign(generalData, saved);
            else Object.assign(generalData, payload, { faqs: payload.faq_items });

            if (ctx.pageHeading) ctx.pageHeading.textContent = generalData.name;
            const oldSlugEl = $('leColOldSlug');
            if (oldSlugEl) oldSlugEl.textContent = generalData.slug;
            document.title = 'Editor en vivo - ' + generalData.name + ' - Admin';
            const urlEl = document.getElementById('leBrowserUrl');
            if (urlEl && generalData.public_path) urlEl.textContent = 'equitermindustries.com.mx' + generalData.public_path;
            const liveLink = document.getElementById('leViewLiveLink');
            if (liveLink && generalData.public_path) liveLink.href = window.location.origin + generalData.public_path;

            renderInternalLinksNotice(ctx, data.internal_links || null);
            toast(ctx, 'Información general guardada.');
            ctx.schedulePreview();
        } else if (res.status === 422) {
            const errors = data.errors || {};
            errorsBox.innerHTML = Object.values(errors).flat().map((m) => `<p>${ctx.escHtml(m)}</p>`).join('');
            errorsBox.style.display = 'block';
            const map = {
                name: 'leColName', slug: 'leColSlug', description: 'leColDesc', image_url: 'leColImage',
                sort_order: 'leColSort', seo_title: 'leColSeoTitle', seo_description: 'leColSeoDesc', og_image_url: 'leColOg',
            };
            Object.keys(errors).forEach((f) => {
                const el = map[f] ? $(map[f]) : null;
                if (el) el.classList.add('is-invalid');
            });
        } else {
            throw new Error('save-general-failed');
        }
    } catch (err) {
        errorsBox.innerHTML = '<p>No se pudo guardar. Intenta de nuevo.</p>';
        errorsBox.style.display = 'block';
    } finally {
        btn.disabled = false;
        btn.textContent = originalText;
    }
}

/**
 * Aviso bajo el slug tras cambiarlo: cuántos enlaces internos apuntan aún a
 * /coleccion/{viejo}, la lista (tipo + nombre + Editar) y el botón
 * «Actualizar enlaces» que los reescribe a la URL nueva.
 * info = {links, pages, items:[{type,name,links,edit_url}], path, old_slug, new_path} | null
 */
function renderInternalLinksNotice(ctx, info) {
    const { editPanel, DATA, escHtml, csrfToken } = ctx;
    const box = editPanel.querySelector('#leColLinks');
    if (!box) return;
    if (!info) return; // sin cambio de slug: se deja el aviso anterior (si lo hay)
    box.style.display = 'block';

    if (!info.links) {
        box.innerHTML = `<span style="color:#6B7280;">Ningún enlace interno apunta a ${escHtml(info.path)}.</span>`;
        return;
    }

    const plural = (n, one, many) => `${n} ${n === 1 ? one : many}`;
    const rows = (info.items || []).map((it) => `
        <li style="margin:2px 0;">
            <span style="color:#6B7280;">${escHtml(it.type)}:</span> ${escHtml(it.name)}
            ${it.links > 1 ? `<span style="color:#6B7280;">(${it.links})</span>` : ''}
            ${it.edit_url ? `<a href="${escHtml(it.edit_url)}" target="_blank" rel="noopener" style="margin-left:4px;">Editar</a>` : ''}
        </li>`).join('');
    const more = info.pages > (info.items || []).length
        ? `<li style="color:#6B7280;">… y ${info.pages - info.items.length} más</li>` : '';

    box.innerHTML = `
        <div style="font-weight:600;color:#92400E;">${plural(info.links, 'enlace', 'enlaces')} en ${plural(info.pages, 'página', 'páginas')} ${info.links === 1 ? 'apunta' : 'apuntan'} a ${escHtml(info.path)}</div>
        <ul style="margin:6px 0 8px;padding-left:18px;max-height:160px;overflow:auto;">${rows}${more}</ul>
        <button type="button" id="leColLinksUpdate" class="live-editor-btn live-editor-btn--outline">Actualizar enlaces</button>
        <small style="display:block;margin-top:4px;color:#6B7280;font-size:12px;">Se cambiarán a ${escHtml(info.new_path || '')}</small>`;

    const btn = box.querySelector('#leColLinksUpdate');
    btn.addEventListener('click', async () => {
        btn.disabled = true;
        btn.textContent = 'Actualizando...';
        try {
            const res = await fetch(DATA.internalLinksUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body: JSON.stringify({ old: info.old_slug }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error((data.errors && Object.values(data.errors).flat()[0]) || data.message || 'error');
            box.innerHTML = `<span style="color:#065F46;">Se ${data.updated === 1 ? 'actualizó' : 'actualizaron'} ${plural(data.updated, 'enlace', 'enlaces')} en ${plural(data.pages, 'página', 'páginas')} a ${escHtml(data.new_path)}.</span>`;
            toast(ctx, 'Enlaces actualizados.');
            ctx.schedulePreview();
        } catch (err) {
            btn.disabled = false;
            btn.textContent = 'Actualizar enlaces';
            toast(ctx, 'No se pudieron actualizar los enlaces' + (err && err.message && err.message !== 'error' ? ': ' + err.message : '.'), 'error');
        }
    });
}

// ════════════════════════════════════════════════════════════════════
// Panel: Productos y tipo
// ════════════════════════════════════════════════════════════════════
const MATCH = (v) => (v === 'any' ? 'any' : 'all');

function cleanRules(rules) {
    return (Array.isArray(rules) ? rules : [])
        .filter((r) => r && r.field && String(r.value ?? '').trim() !== '')
        .map((r) => ({ field: r.field, operator: r.operator || 'equals', value: String(r.value).trim() }));
}

/** Grupos con al menos una condición con valor (igual que replaceRuleGroups en el servidor). */
function cleanGroups(groups) {
    return (Array.isArray(groups) ? groups : [])
        .map((g) => ({ match: MATCH(g && g.match), rules: cleanRules(g && g.rules) }))
        .filter((g) => g.rules.length);
}

function overrideRow(p) {
    return {
        id: Number(p.id),
        name: p.name || '',
        sku: p.sku || '',
        thumb: p.thumb || p.cover_image_url || '',
        visible: p.visible !== false,
    };
}

function hiddenProp(obj, key, value) {
    Object.defineProperty(obj, key, { value, writable: true, configurable: true, enumerable: false });
}

/**
 * Pasa el estado del servidor (collectionState.conditions o `conditions` de la
 * respuesta de «ajustes», ver Collection::editorConditionsState) a lo que edita
 * el panel: st.groups [{match, rules}], st.include / st.exclude [{id,name,sku,thumb,visible}].
 * La coincidencia entre grupos se lee de lo guardado, nunca de un default.
 */
function loadConditions(st, conditions) {
    const c = conditions && typeof conditions === 'object' ? conditions : null;
    if (c) st.conditions = c;
    hiddenProp(st, 'supportsGroups', !!(c && c.supports_groups));
    hiddenProp(st, 'supportsOverrides', !!(c && c.supports_overrides));

    if (st.match_type !== 'any' && st.match_type !== 'all') {
        st.match_type = c && c.match_type ? MATCH(c.match_type) : 'all';
    }
    const source = c && Array.isArray(c.groups)
        ? c.groups
        : (Array.isArray(st.rules) && st.rules.length ? [{ match: st.match_type, rules: st.rules }] : []);
    st.groups = source.map((g) => ({
        match: MATCH(g && g.match),
        rules: (Array.isArray(g && g.rules) ? g.rules : []).map((r) => ({
            field: r.field || 'tag', operator: r.operator || 'equals', value: r.value == null ? '' : String(r.value),
        })),
    }));
    st.include = (c && Array.isArray(c.include) ? c.include : []).map(overrideRow);
    st.exclude = (c && Array.isArray(c.exclude) ? c.exclude : []).map(overrideRow);
    hiddenProp(st, '_condLoaded', true);
}

// Foto de lo GUARDADO en el servidor, la misma forma que el payload de
// "Guardar reglas". Manual: solo el tipo (las reglas guardadas se conservan).
function settingsSnapshot(st) {
    const type = st.type === 'automatic' ? 'automatic' : 'manual';
    if (type !== 'automatic') return { type };
    const groups = cleanGroups(st.groups);
    let matchType;
    if (st.supportsGroups) {
        // Entre grupos solo importa con 2+ grupos (con uno el selector ni se muestra).
        matchType = groups.length > 1 ? MATCH(st.match_type) : null;
    } else {
        // Sin la migración hay un solo grupo: su «Todas/Cualquiera» ES la coincidencia.
        matchType = groups[0] ? groups[0].match : MATCH(st.match_type);
    }
    return {
        type,
        match_type: matchType,
        groups,
        include_ids: st.supportsOverrides ? (st.include || []).map((p) => p.id) : [],
        exclude_ids: st.supportsOverrides ? (st.exclude || []).map((p) => p.id) : [],
    };
}

function rememberSavedSettings(st) {
    hiddenProp(st, '_saved', JSON.stringify(settingsSnapshot(st)));
}

/**
 * ¿El panel "Productos y tipo" tiene cambios sin guardar? El botón grande
 * "Guardar cambios" solo re-envía tipo/reglas/excepciones si es así: nunca
 * debe re-escribirlos con el estado de la pantalla cuando nadie los tocó.
 */
export function collectionSettingsDirty(st) {
    if (!st || !st._saved) return false;
    return JSON.stringify(settingsSnapshot(st)) !== st._saved;
}

export function renderCollectionProductsPanel(ctx) {
    const { editPanel, escHtml, collectionState: st } = ctx;
    st.rules = Array.isArray(st.rules) ? st.rules : [];
    st.products = Array.isArray(st.products) ? st.products : [];
    st.type = st.type === 'automatic' ? 'automatic' : 'manual';
    // La primera vez, collectionState es exactamente lo que vino del servidor
    // (DATA.collectionState): se carga y se guarda como referencia.
    if (!st._condLoaded) loadConditions(st, st.conditions);
    if (!st._saved) rememberSavedSettings(st);

    editPanel.innerHTML = `
        ${headerHtml('Productos y tipo', 'Productos manuales o reglas automáticas', '<path d="m7.5 4.27 9 5.15"/><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"/><path d="m3.3 7 8.7 5 8.7-5"/><path d="M12 22V12"/>')}
        <div class="le-cg-typebar">
            <span class="le-cg-label">Tipo</span>
            <div class="le-cg-seg" id="leColTypeSeg" role="group" aria-label="Tipo de colección">
                <button type="button" data-type="manual">Manual</button>
                <button type="button" data-type="automatic">Automática</button>
            </div>
        </div>
        <p class="le-cg-sub le-cg-hint" id="leColTypeHint"></p>
        <div id="leColManualWrap"></div>
        <div id="leColAutoWrap"></div>
        <div id="leColRulesErrors" class="user-manager-errors" style="display:none;margin:10px 0;"></div>
        <button type="button" id="leColSettingsSave" class="live-editor-btn live-editor-btn--solid live-editor-btn--block">Guardar reglas</button>
    `;

    const typeSeg = editPanel.querySelector('#leColTypeSeg');
    const typeHint = editPanel.querySelector('#leColTypeHint');
    const manualWrap = editPanel.querySelector('#leColManualWrap');
    const autoWrap = editPanel.querySelector('#leColAutoWrap');
    const saveBtn = editPanel.querySelector('#leColSettingsSave');
    const errorsBox = editPanel.querySelector('#leColRulesErrors');

    const refreshSaveBtn = () => {
        const auto = st.type === 'automatic';
        saveBtn.textContent = auto ? 'Guardar reglas' : 'Guardar tipo';
        // En manual los productos se guardan al instante: el botón solo hace
        // falta si se cambió el tipo (de automática a manual).
        saveBtn.style.display = auto || collectionSettingsDirty(st) ? '' : 'none';
    };

    let auto = null;
    const toggleType = () => {
        typeSeg.querySelectorAll('button').forEach((b) => b.classList.toggle('is-active', b.dataset.type === st.type));
        typeHint.textContent = st.type === 'automatic'
            ? 'Automática: entran los productos que cumplen las condiciones. Arma grupos para mezclar «y» con «o».'
            : 'Manual: eliges los productos uno por uno.';
        manualWrap.style.display = st.type === 'manual' ? '' : 'none';
        autoWrap.style.display = st.type === 'automatic' ? '' : 'none';
        refreshSaveBtn();
        if (st.type === 'automatic' && auto) auto.changed();
    };
    typeSeg.querySelectorAll('button').forEach((b) => b.addEventListener('click', () => {
        if (st.type === b.dataset.type) return;
        st.type = b.dataset.type; // se persiste con "Guardar reglas" / "Guardar tipo"
        toggleType();
    }));

    renderManual(ctx, manualWrap);
    auto = renderAutomatic(ctx, autoWrap, refreshSaveBtn);
    toggleType();

    saveBtn.addEventListener('click', async () => {
        errorsBox.style.display = 'none';
        errorsBox.innerHTML = '';

        const snap = settingsSnapshot(st);
        const payload = { type: snap.type };
        if (snap.type === 'automatic') {
            payload.match_type = snap.match_type || MATCH(st.match_type);
            payload.groups = snap.groups;
            if (st.supportsOverrides) {
                payload.include_ids = snap.include_ids;
                payload.exclude_ids = snap.exclude_ids;
            }
        }

        saveBtn.disabled = true;
        const original = saveBtn.textContent;
        saveBtn.textContent = 'Guardando...';
        try {
            const res = await fetch(ctx.DATA.settingsUrl, {
                method: 'PUT',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': ctx.csrfToken, 'Accept': 'application/json' },
                body: JSON.stringify(payload),
            });
            const data = await res.json().catch(() => ({}));
            if (res.ok && data.success !== false) {
                // El servidor responde con lo que quedó guardado.
                st.type = data.type || st.type;
                st.match_type = data.match_type || null;
                if (Array.isArray(data.rules)) {
                    st.rules = data.rules.map((r) => ({ field: r.field, operator: r.operator, value: r.value }));
                }
                loadConditions(st, data.conditions || null);
                rememberSavedSettings(st);
                toast(ctx, st.type === 'automatic' ? 'Tipo y reglas guardados.' : 'Tipo guardado.');
                saveBtn.disabled = false;
                renderCollectionProductsPanel(ctx);
                ctx.schedulePreview();
                return;
            }
            if (res.status === 422) {
                errorsBox.innerHTML = Object.values(data.errors || {}).flat().map((m) => `<p>${escHtml(m)}</p>`).join('')
                    || `<p>${escHtml(data.message || 'Revisa las condiciones.')}</p>`;
                errorsBox.style.display = 'block';
            } else {
                throw new Error('save-settings-failed');
            }
        } catch (e) {
            errorsBox.innerHTML = '<p>No se pudo guardar. Intenta de nuevo.</p>';
            errorsBox.style.display = 'block';
        }
        saveBtn.disabled = false;
        saveBtn.textContent = original;
    });
}

// ── Manual ───────────────────────────────────────────────────────────
function renderManual(ctx, wrap) {
    const { DATA, csrfToken, escHtml, collectionState: st } = ctx;
    const jsonHeaders = { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' };

    wrap.innerHTML = `
        <div class="live-editor-field">
            <label>Agregar producto</label>
            <input type="text" class="users-manager-input" id="leColProdSearch" placeholder="Buscar por nombre o SKU..." autocomplete="off">
            <div id="leColProdResults" style="display:none;margin-top:6px;border:1px solid #e5e7eb;border-radius:8px;background:#fff;max-height:240px;overflow:auto;"></div>
        </div>
        <div class="live-editor-field">
            <label>Productos de la colección (<span id="leColProdCount">0</span>)</label>
            <p class="hs-config-note" style="margin:0 0 8px;">Arrastra para reordenar. Los cambios se guardan al instante.</p>
            <div id="leColProdList"></div>
        </div>`;

    const search = wrap.querySelector('#leColProdSearch');
    const results = wrap.querySelector('#leColProdResults');
    const list = wrap.querySelector('#leColProdList');
    const countEl = wrap.querySelector('#leColProdCount');

    const thumbHtml = (thumb) => thumb
        ? `<img src="${escHtml(thumb)}" alt="" style="width:36px;height:36px;object-fit:cover;border-radius:6px;flex:none;">`
        : '<span style="width:36px;height:36px;border-radius:6px;background:#f3f4f6;flex:none;"></span>';

    const renderList = () => {
        countEl.textContent = st.products.length;
        if (!st.products.length) {
            list.innerHTML = '<p class="hs-config-note">Esta colección todavía no tiene productos. Usa el buscador de arriba para agregar.</p>';
            return;
        }
        list.innerHTML = st.products.map((p) => `
            <div class="le-col-prod-row hs-repeat-row" data-id="${p.id}" style="display:flex;align-items:center;gap:8px;padding:6px 8px;margin-bottom:6px;">
                <span class="le-col-prod-handle" style="cursor:grab;color:#9ca3af;font-size:16px;line-height:1;" title="Arrastrar">&#8942;&#8942;</span>
                ${thumbHtml(p.thumb)}
                <span style="flex:1;min-width:0;">
                    <strong style="display:block;font-size:13px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">${escHtml(p.name)}</strong>
                    <small style="color:#6b7280;">SKU: ${escHtml(p.sku || '—')}</small>
                </span>
                <button type="button" class="hs-faq-btn le-col-prod-remove" title="Quitar">&times;</button>
            </div>`).join('');
        list.querySelectorAll('.le-col-prod-remove').forEach((btn) => {
            btn.addEventListener('click', () => {
                const id = btn.closest('.le-col-prod-row').dataset.id;
                const prod = st.products.find((p) => String(p.id) === String(id));
                if (typeof ctx.openDeleteModal === 'function') ctx.openDeleteModal(prod ? prod.name : 'este producto', () => removeProduct(id));
                else removeProduct(id);
            });
        });
        if (sortable) sortable.destroy();
        sortable = Sortable.create(list, {
            animation: 150,
            handle: '.le-col-prod-handle',
            draggable: '.le-col-prod-row',
            onEnd: persistOrder,
        });
    };
    let sortable = null;

    async function persistOrder() {
        const order = Array.from(list.querySelectorAll('.le-col-prod-row')).map((r) => parseInt(r.dataset.id, 10));
        const previous = st.products.slice();
        st.products = order.map((id) => previous.find((p) => Number(p.id) === id)).filter(Boolean);
        try {
            const res = await fetch(DATA.productsReorderUrl, { method: 'POST', headers: jsonHeaders, body: JSON.stringify({ order }) });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.success) {
                st.products = previous;
                renderList();
                toast(ctx, data.message || 'No se pudo guardar el nuevo orden.', 'error');
            } else {
                toast(ctx, 'Orden actualizado.');
                ctx.schedulePreview();
            }
        } catch (e) {
            st.products = previous;
            renderList();
            toast(ctx, 'Error de conexión al guardar el orden.', 'error');
        }
    }

    async function removeProduct(id) {
        try {
            // Laravel DELETE directo con JSON; el method-spoofing también funcionaría.
            const res = await fetch(DATA.productsRemoveUrlTemplate.replace('__ID__', encodeURIComponent(id)), {
                method: 'DELETE', headers: jsonHeaders,
            });
            const data = await res.json().catch(() => ({}));
            if (res.ok && data.success) {
                st.products = st.products.filter((p) => String(p.id) !== String(id));
                renderList();
                toast(ctx, 'Producto quitado de la colección.');
                ctx.schedulePreview();
            } else {
                toast(ctx, data.message || 'No se pudo quitar el producto.', 'error');
            }
        } catch (e) {
            toast(ctx, 'Error de conexión al quitar el producto.', 'error');
        }
    }

    async function addProduct(prod) {
        results.style.display = 'none';
        search.value = '';
        try {
            const res = await fetch(DATA.productsAddUrl, { method: 'POST', headers: jsonHeaders, body: JSON.stringify({ product_id: prod.id }) });
            const data = await res.json().catch(() => ({}));
            if (res.ok && data.success) {
                const p = data.product || prod;
                st.products.push({ id: p.id, name: p.name, sku: p.sku, thumb: p.cover_image_url || p.thumb || '' });
                renderList();
                toast(ctx, 'Producto agregado a la colección.');
                ctx.schedulePreview();
            } else {
                const msg = data.message || (data.errors && Object.values(data.errors).flat()[0]) || 'No se pudo agregar el producto.';
                toast(ctx, msg, 'error');
            }
        } catch (e) {
            toast(ctx, 'Error de conexión al agregar el producto.', 'error');
        }
    }

    let timer = null;
    let reqId = 0;
    search.addEventListener('input', () => {
        clearTimeout(timer);
        const q = search.value.trim();
        if (q.length < 2) { results.style.display = 'none'; return; }
        timer = setTimeout(async () => {
            const my = ++reqId;
            try {
                const url = new URL(DATA.productsSearchUrl, window.location.origin);
                url.searchParams.set('q', q);
                const res = await fetch(url.toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (!res.ok || my !== reqId) return;
                const products = await res.json();
                const assigned = new Set(st.products.map((p) => String(p.id)));
                const rows = products.filter((p) => !assigned.has(String(p.id)));
                results.style.display = 'block';
                if (!rows.length) {
                    results.innerHTML = '<p class="hs-config-note" style="padding:8px 10px;margin:0;">Sin resultados.</p>';
                    return;
                }
                results.innerHTML = rows.map((p, i) => `
                    <div class="le-col-prod-result" data-i="${i}" style="display:flex;align-items:center;gap:8px;padding:6px 10px;cursor:pointer;border-bottom:1px solid #f3f4f6;">
                        ${thumbHtml(p.cover_image_url)}
                        <span style="flex:1;min-width:0;">
                            <strong style="display:block;font-size:13px;">${escHtml(p.name)}</strong>
                            <small style="color:#6b7280;">SKU: ${escHtml(p.sku || '—')}</small>
                        </span>
                    </div>`).join('');
                results.querySelectorAll('.le-col-prod-result').forEach((el) => {
                    el.addEventListener('mouseenter', () => { el.style.background = '#f9fafb'; });
                    el.addEventListener('mouseleave', () => { el.style.background = ''; });
                    el.addEventListener('click', () => addProduct(rows[parseInt(el.dataset.i, 10)]));
                });
            } catch (e) {
                // búsqueda fallida: se ignora en silencio
            }
        }, 250);
    });

    renderList();
}

// ── Automática: grupos de condiciones + incluir/excluir ──────────────
const TRASH_ICON = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>';
const SEARCH_ICON = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>';

function renderAutomatic(ctx, wrap, onChange) {
    const { DATA, csrfToken, escHtml, collectionState: st } = ctx;
    const opts = DATA.ruleOptions || { categories: [], brands: [] };
    const newRule = () => ({ field: 'tag', operator: 'equals', value: '' });
    if (!st.groups.length) st.groups.push({ match: MATCH(st.match_type), rules: [newRule()] });

    wrap.innerHTML = `
        <div class="le-cg-between" id="leColBetween">
            <span class="le-cg-label">Entre grupos, cumplir</span>
            <div class="le-cg-seg le-cg-seg--sm" id="leColBetweenSeg" role="group" aria-label="Coincidencia entre grupos">
                <button type="button" data-m="all">Todos los grupos</button>
                <button type="button" data-m="any">Cualquier grupo</button>
            </div>
            <small class="le-cg-formula" id="leColBetweenFormula"></small>
        </div>
        <div id="leColGroups"></div>
        <button type="button" class="le-cg-addgroup" id="leColGroupAdd">+ Agregar grupo</button>
        <p class="le-cg-sub le-cg-note" id="leColGroupsNote" style="display:none;">Los grupos de condiciones se activan cuando se corra su migración en el servidor. Por ahora la colección usa un solo grupo.</p>
        <div class="le-cg-reads" id="leColReads"></div>
        <p class="le-cg-count" id="leColCount"></p>

        <div id="leColOverrides">
            <section class="le-cg-card" data-mode="include">
                <h4>Incluir manualmente <span class="le-cg-n" data-count></span></h4>
                <p class="le-cg-sub">Entran aunque no cumplan las reglas. No se cambian sus etiquetas.</p>
                <div class="le-cg-search">
                    <input type="text" class="users-manager-input" placeholder="Buscar producto por nombre o SKU..." autocomplete="off" data-search>
                    <span class="le-cg-search-ico">${SEARCH_ICON}</span>
                </div>
                <div class="le-cg-results" data-results style="display:none;"></div>
                <div data-list></div>
            </section>
            <section class="le-cg-card" data-mode="exclude">
                <h4>Excluir <span class="le-cg-n" data-count></span></h4>
                <p class="le-cg-sub">No aparecen aunque cumplan las reglas.</p>
                <div class="le-cg-search">
                    <input type="text" class="users-manager-input" placeholder="Buscar producto por nombre o SKU..." autocomplete="off" data-search>
                    <span class="le-cg-search-ico">${SEARCH_ICON}</span>
                </div>
                <div class="le-cg-results" data-results style="display:none;"></div>
                <div data-list></div>
            </section>
        </div>
        <p class="le-cg-sub le-cg-note" id="leColOverridesNote" style="display:none;">Incluir o excluir productos a mano estará disponible cuando se corra la migración de excepciones en el servidor.</p>
        <section class="le-cg-card">
            <h4>Resultado</h4>
            <p class="le-cg-result" id="leColResult"></p>
        </section>`;

    const groupsEl = wrap.querySelector('#leColGroups');
    const betweenEl = wrap.querySelector('#leColBetween');
    const betweenSeg = wrap.querySelector('#leColBetweenSeg');
    const formulaEl = wrap.querySelector('#leColBetweenFormula');
    const addGroupBtn = wrap.querySelector('#leColGroupAdd');
    const readsEl = wrap.querySelector('#leColReads');
    const countEl = wrap.querySelector('#leColCount');
    const resultEl = wrap.querySelector('#leColResult');

    const join = (m) => `<b class="le-cg-conn">${m === 'any' ? 'O' : 'Y'}</b>`;
    const nameOf = (list, id) => {
        const o = (list || []).find((x) => String(x.id) === String(id));
        return o ? o.name : `#${id}`;
    };
    const money = (v) => {
        const n = Number(v);
        return Number.isFinite(n) ? '$' + n.toLocaleString('es-MX', { minimumFractionDigits: 0, maximumFractionDigits: 2 }) : v;
    };
    const ruleText = (r) => {
        const v = String(r.value).trim();
        switch (r.field) {
            case 'category_id': return `categoría ${escHtml(nameOf(opts.categories, v))}`;
            case 'brand_id': return `marca ${escHtml(nameOf(opts.brands, v))}`;
            case 'price': {
                const op = r.operator === 'greater_than' ? 'mayor que' : (r.operator === 'less_than' ? 'menor que' : 'igual a');
                return `precio ${op} ${escHtml(money(v))}`;
            }
            default: return `etiqueta ${escHtml(v)}`;
        }
    };

    // ── «Se lee así», conteo y resultado ─────────────────────────────
    let lastCount = null;
    let countTimer = null;
    let countReq = 0;

    const renderReads = () => {
        const groups = cleanGroups(st.groups);
        if (!groups.length) {
            readsEl.innerHTML = '<b>Se lee así:</b> sin condiciones, entran todos los productos visibles del catálogo.';
        } else {
            const parts = groups.map((g) => {
                const txt = g.rules.map(ruleText).join(` ${join(g.match)} `);
                return groups.length > 1 && g.rules.length > 1 ? `(${txt})` : txt;
            });
            readsEl.innerHTML = `<b>Se lee así:</b> ${parts.join(` ${join(st.supportsGroups ? st.match_type : 'all')} `)}.`;
        }
        if (st.supportsOverrides && (st.include.length || st.exclude.length)) {
            const bits = [];
            if (st.include.length) bits.push(`entran además ${st.include.length} producto${st.include.length === 1 ? '' : 's'} incluido${st.include.length === 1 ? '' : 's'} a mano`);
            if (st.exclude.length) bits.push(`se quita${st.exclude.length === 1 ? '' : 'n'} ${st.exclude.length} excluido${st.exclude.length === 1 ? '' : 's'}`);
            readsEl.innerHTML += ` ${bits.join(' y ').replace(/^./, (c) => c.toUpperCase())}.`;
        }
    };

    const renderCount = () => {
        const inc = st.supportsOverrides ? st.include.length : 0;
        const exc = st.supportsOverrides ? st.exclude.length : 0;
        const hasCount = lastCount && typeof lastCount.count === 'number';
        const rulesN = hasCount ? lastCount.rules_count : '…';
        const totalN = hasCount ? lastCount.count : '…';
        if (!DATA.previewCountUrl) {
            countEl.style.display = 'none';
        } else if (lastCount === 'error') {
            countEl.innerHTML = 'No se pudo calcular cuántos productos coinciden.';
        } else {
            countEl.innerHTML = `Coinciden <strong>${rulesN} producto${rulesN === 1 ? '' : 's'}</strong> con estas reglas${hasCount && !lastCount.has_rules ? ' (sin condiciones: todo el catálogo visible)' : ''}`;
        }
        const rulesTxt = DATA.previewCountUrl && lastCount !== 'error' ? `${rulesN} por reglas` : 'Lo que cumpla las reglas';
        const totalTxt = DATA.previewCountUrl && lastCount !== 'error'
            ? ` = <strong>${totalN} producto${totalN === 1 ? '' : 's'}</strong> en la colección.`
            : ' forma la colección.';
        resultEl.innerHTML = st.supportsOverrides
            ? `${rulesTxt} + ${inc} incluido${inc === 1 ? '' : 's'} − ${exc} excluido${exc === 1 ? '' : 's'}${totalTxt}`
            : `${rulesTxt}${totalTxt}`;
        if (hasCount && st.supportsOverrides && (inc || exc) && lastCount.count !== lastCount.rules_count + inc - exc) {
            resultEl.innerHTML += '<small class="le-cg-result-note">Los incluidos que ya cumplían, los excluidos que no cumplían y los productos ocultos en la tienda no se cuentan dos veces.</small>';
        }
    };

    const scheduleCount = () => {
        if (!DATA.previewCountUrl || st.type !== 'automatic') return;
        clearTimeout(countTimer);
        countTimer = setTimeout(async () => {
            const my = ++countReq;
            const snap = settingsSnapshot({ ...st, type: 'automatic', supportsGroups: st.supportsGroups, supportsOverrides: st.supportsOverrides });
            const body = { match_type: snap.match_type || MATCH(st.match_type), groups: snap.groups };
            if (st.supportsOverrides) {
                body.include_ids = snap.include_ids;
                body.exclude_ids = snap.exclude_ids;
            }
            try {
                const res = await fetch(DATA.previewCountUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: JSON.stringify(body),
                });
                const data = await res.json().catch(() => ({}));
                if (my !== countReq) return;
                lastCount = res.ok && typeof data.count === 'number' ? data : 'error';
            } catch (e) {
                if (my !== countReq) return;
                lastCount = 'error';
            }
            renderCount();
        }, 600);
    };

    // Cualquier cambio del borrador: frase, conteo (con espera) y botón de guardar.
    const changed = () => {
        renderReads();
        renderCount();
        scheduleCount();
        if (typeof onChange === 'function') onChange();
    };

    // ── Grupos y condiciones ─────────────────────────────────────────
    const optionsFor = (list, selected) =>
        '<option value=""></option>' + (list || []).map((o) => `<option value="${o.id}" ${String(selected) === String(o.id) ? 'selected' : ''}>${escHtml(o.name)}</option>`).join('');

    // Lupa F4 (sap-f4.js): los <select data-f4> se pintan solos; la etiqueta lleva su propio botón.
    const hasF4 = () => !!(window.SAP && window.SAP.f4 && window.SAP.f4.open);
    const openTagF4 = (input) => {
        window.SAP.f4.open({
            title: 'Seleccionar etiqueta',
            url: DATA.tagsF4Url,
            selected: input.value ? [input.value] : [],
            onSelect: (rows) => {
                if (!rows || !rows[0]) return;
                input.value = String(rows[0].id);
                input.dispatchEvent(new Event('change', { bubbles: true }));
            },
            // Al botón, no al campo: enfocarlo abriría la lista de sugerencias.
            onClose: () => input.parentElement.querySelector('.le-cg-f4__lupa')?.focus(),
        });
    };

    const valueHtml = (rule) => {
        switch (rule.field) {
            case 'category_id':
            case 'brand_id': {
                const list = rule.field === 'category_id' ? opts.categories : opts.brands;
                const name = rule.field === 'category_id' ? 'Categoría' : 'Marca';
                if (hasF4()) {
                    return `<select class="users-manager-select le-rule-value" data-f4 aria-label="${name}" data-placeholder="Elegir ${name.toLowerCase()}… (F4)">${optionsFor(list, rule.value)}</select>`;
                }
                const ph = rule.field === 'category_id' ? 'Buscar categoría...' : 'Buscar marca...';
                return `<input type="text" class="users-manager-input le-rule-filter" placeholder="${ph}" autocomplete="off" style="margin-bottom:4px;">
                        <select class="users-manager-select le-rule-value">${optionsFor(list, rule.value)}</select>`;
            }
            case 'price':
                return `<input type="number" class="users-manager-input le-rule-value" step="0.01" placeholder="0.00" value="${escHtml(rule.value)}">`;
            default: {
                // Search-select de etiquetas: rule-value-picker.js (global) busca en
                // el servidor cuando el usuario deja de escribir (data-rvp-delay).
                const input = `<input type="text" class="users-manager-input le-rule-value${DATA.tagsSuggestUrl ? ' rvp-input' : ''}" placeholder="Escribe para buscar una etiqueta..." autocomplete="off" data-no-link="1"
                        data-rvp-mode="ajax" data-rvp-endpoint="${escHtml(DATA.tagsSuggestUrl || '')}" data-rvp-delay="3000" value="${escHtml(rule.value)}">`;
                return DATA.tagsF4Url && hasF4()
                    ? `<span class="le-cg-f4">${input}<button type="button" class="le-cg-f4__lupa" title="Elegir etiqueta (F4)" aria-label="Elegir etiqueta (F4)">${SEARCH_ICON}</button></span>`
                    : input;
            }
        }
    };

    const segHtml = (current, items) => items.map(([v, label]) =>
        `<button type="button" data-m="${v}" class="${current === v ? 'is-active' : ''}">${label}</button>`).join('');

    const ruleRow = (group, rule, ri) => {
        const isPrice = rule.field === 'price';
        if (!isPrice) rule.operator = 'equals';
        const row = document.createElement('div');
        row.className = 'le-cg-rule';
        row.innerHTML = `
            <div class="le-cg-rule-top">
                <select class="users-manager-select le-rule-field" data-f4 aria-label="Campo">
                    ${RULE_FIELDS.map((f) => `<option value="${f.value}" ${rule.field === f.value ? 'selected' : ''}>${f.label}</option>`).join('')}
                </select>
                <select class="users-manager-select le-rule-operator" data-f4 aria-label="Operador">
                    ${RULE_OPERATORS.filter((o) => isPrice || o.value === 'equals').map((o) => `<option value="${o.value}" ${rule.operator === o.value ? 'selected' : ''}>${o.label.toLowerCase()}</option>`).join('')}
                </select>
                <button type="button" class="le-cg-trash" title="Quitar condición" aria-label="Quitar condición">${TRASH_ICON}</button>
            </div>
            <div class="le-rule-value-wrap">${valueHtml(rule)}</div>`;

        row.querySelector('.le-cg-trash').addEventListener('click', () => { group.rules.splice(ri, 1); renderGroups(); });
        row.querySelector('.le-rule-field').addEventListener('change', (e) => {
            rule.field = e.target.value;
            rule.value = '';
            rule.operator = 'equals';
            renderGroups();
        });
        row.querySelector('.le-rule-operator').addEventListener('change', (e) => { rule.operator = e.target.value; changed(); });

        const valueEl = row.querySelector('.le-rule-value');
        const onValue = () => { if (rule.value !== valueEl.value) { rule.value = valueEl.value; changed(); } };
        valueEl.addEventListener('input', onValue);
        valueEl.addEventListener('change', onValue);

        const lupa = row.querySelector('.le-cg-f4__lupa');
        if (lupa) {
            lupa.addEventListener('click', () => openTagF4(valueEl));
            valueEl.addEventListener('keydown', (e) => {
                if (e.key !== 'F4' && !(e.altKey && e.key === 'ArrowDown')) return;
                e.preventDefault();
                e.stopPropagation();
                openTagF4(valueEl);
            });
        }

        const filter = row.querySelector('.le-rule-filter');
        if (filter) {
            filter.addEventListener('input', () => {
                const term = filter.value.trim().toLowerCase();
                Array.from(valueEl.options).forEach((o) => {
                    o.hidden = !!term && !!o.value && !o.textContent.toLowerCase().includes(term);
                });
                const first = Array.from(valueEl.options).find((o) => o.value && !o.hidden);
                if (term && first && !valueEl.selectedOptions[0]?.textContent.toLowerCase().includes(term)) {
                    valueEl.value = first.value;
                    onValue();
                }
            });
            const cur = valueEl.selectedOptions[0];
            if (cur && cur.value) filter.value = cur.textContent;
        }
        return row;
    };

    const sep = (m, cls) => {
        const el = document.createElement('div');
        el.className = `le-cg-sep ${cls}${m === 'any' ? ' is-or' : ''}`;
        el.innerHTML = `<span>${m === 'any' ? 'O' : 'Y'}</span>`;
        return el;
    };

    function renderGroups() {
        const many = st.groups.length > 1;
        groupsEl.innerHTML = '';
        st.groups.forEach((group, gi) => {
            if (gi > 0) groupsEl.appendChild(sep(st.match_type, 'le-cg-sep--group'));
            const card = document.createElement('div');
            card.className = 'le-cg-group';
            card.innerHTML = `
                <div class="le-cg-group-head">
                    <strong>${st.supportsGroups || many ? `Grupo ${gi + 1}` : 'Condiciones'}</strong>
                    ${many ? '<button type="button" class="le-cg-link-danger" data-remove-group>Quitar grupo</button>' : ''}
                </div>
                <div class="le-cg-inner">
                    <span>Dentro del grupo, cumplir</span>
                    <div class="le-cg-seg le-cg-seg--sm" role="group" aria-label="Coincidencia dentro del grupo ${gi + 1}">${segHtml(group.match, [['all', 'Todas'], ['any', 'Cualquiera']])}</div>
                </div>
                <div class="le-cg-rules"></div>
                <button type="button" class="le-cg-addrule">+ Condición</button>`;
            const rulesEl = card.querySelector('.le-cg-rules');
            group.rules.forEach((rule, ri) => {
                if (ri > 0) rulesEl.appendChild(sep(group.match, 'le-cg-sep--rule'));
                rulesEl.appendChild(ruleRow(group, rule, ri));
            });
            if (!group.rules.length) rulesEl.innerHTML = '<p class="le-cg-sub" style="margin:4px 0 0;">Sin condiciones en este grupo.</p>';

            card.querySelectorAll('.le-cg-inner [data-m]').forEach((b) => b.addEventListener('click', () => {
                if (group.match === b.dataset.m) return;
                group.match = b.dataset.m;
                renderGroups();
            }));
            card.querySelector('.le-cg-addrule').addEventListener('click', () => { group.rules.push(newRule()); renderGroups(); });
            const rm = card.querySelector('[data-remove-group]');
            if (rm) rm.addEventListener('click', () => { st.groups.splice(gi, 1); renderGroups(); });
            groupsEl.appendChild(card);
        });

        betweenEl.style.display = st.supportsGroups && many ? '' : 'none';
        betweenSeg.querySelectorAll('[data-m]').forEach((b) => b.classList.toggle('is-active', b.dataset.m === MATCH(st.match_type)));
        formulaEl.innerHTML = '= ' + st.groups.map((g, i) => `Grupo ${i + 1}`).join(` ${join(st.match_type)} `);
        addGroupBtn.style.display = st.supportsGroups ? '' : 'none';
        wrap.querySelector('#leColGroupsNote').style.display = st.supportsGroups ? 'none' : '';
        changed();
    }

    betweenSeg.querySelectorAll('[data-m]').forEach((b) => b.addEventListener('click', () => {
        if (MATCH(st.match_type) === b.dataset.m) return;
        st.match_type = b.dataset.m;
        renderGroups();
    }));
    addGroupBtn.addEventListener('click', () => {
        if (!st.supportsGroups) return;
        st.groups.push({ match: 'any', rules: [newRule()] });
        renderGroups();
    });

    // ── Incluir / Excluir ────────────────────────────────────────────
    const thumbHtml = (thumb) => thumb
        ? `<img src="${escHtml(thumb)}" alt="" class="le-cg-thumb">`
        : '<span class="le-cg-thumb"></span>';

    const setupOverride = (card) => {
        const mode = card.dataset.mode;
        const other = mode === 'include' ? 'exclude' : 'include';
        const search = card.querySelector('[data-search]');
        const results = card.querySelector('[data-results]');
        const list = card.querySelector('[data-list]');
        const countBadge = card.querySelector('[data-count]');

        const renderList = () => {
            const rows = st[mode];
            countBadge.textContent = `(${rows.length})`;
            list.innerHTML = rows.length
                ? rows.map((p) => `
                    <div class="le-cg-prod" data-id="${p.id}">
                        ${thumbHtml(p.thumb)}
                        <span class="le-cg-prod-info">
                            <strong>${escHtml(p.name || `Producto #${p.id}`)}</strong>
                            <small>${escHtml(p.sku || '—')}${p.visible === false ? ' · <em class="le-cg-hidden">oculto en la tienda</em>' : ''}</small>
                        </span>
                        <button type="button" class="le-cg-x ${mode === 'exclude' ? 'is-exclude' : ''}" title="Quitar" aria-label="Quitar ${escHtml(p.name)}">&times;</button>
                    </div>`).join('')
                : `<p class="le-cg-sub" style="margin:6px 0 0;">${mode === 'include' ? 'Ningún producto incluido a mano.' : 'Ningún producto excluido.'}</p>`;
            list.querySelectorAll('.le-cg-x').forEach((btn) => btn.addEventListener('click', () => {
                const id = Number(btn.closest('.le-cg-prod').dataset.id);
                st[mode] = st[mode].filter((p) => p.id !== id);
                renderList();
                changed();
            }));
        };

        const add = (prod) => {
            results.style.display = 'none';
            search.value = '';
            const row = overrideRow(prod);
            if (st[mode].some((p) => p.id === row.id)) return;
            // Un producto no puede estar incluido y excluido a la vez: pasa de una lista a la otra.
            if (st[other].some((p) => p.id === row.id)) {
                st[other] = st[other].filter((p) => p.id !== row.id);
                overrideApi[other]();
            }
            st[mode].push(row);
            renderList();
            changed();
        };

        let timer = null;
        let reqId = 0;
        search.addEventListener('input', () => {
            clearTimeout(timer);
            const q = search.value.trim();
            if (q.length < 2) { results.style.display = 'none'; return; }
            timer = setTimeout(async () => {
                const my = ++reqId;
                try {
                    const url = new URL(DATA.productsSearchUrl, window.location.origin);
                    url.searchParams.set('q', q);
                    const res = await fetch(url.toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    if (!res.ok || my !== reqId) return;
                    const products = await res.json();
                    const taken = new Set(st[mode].map((p) => String(p.id)));
                    const rows = (Array.isArray(products) ? products : []).filter((p) => !taken.has(String(p.id)));
                    results.style.display = 'block';
                    if (!rows.length) {
                        results.innerHTML = '<p class="le-cg-sub" style="padding:8px 10px;margin:0;">Sin resultados.</p>';
                        return;
                    }
                    results.innerHTML = rows.map((p, i) => `
                        <button type="button" class="le-cg-result-row" data-i="${i}">
                            ${thumbHtml(p.cover_image_url)}
                            <span class="le-cg-prod-info">
                                <strong>${escHtml(p.name)}</strong>
                                <small>${escHtml(p.sku || '—')}${st[other].some((o) => o.id === Number(p.id)) ? ` · ${mode === 'include' ? 'ahora excluido' : 'ahora incluido'}` : ''}</small>
                            </span>
                        </button>`).join('');
                    results.querySelectorAll('.le-cg-result-row').forEach((el) => {
                        el.addEventListener('click', () => add(rows[parseInt(el.dataset.i, 10)]));
                    });
                } catch (e) {
                    // búsqueda fallida: se ignora en silencio
                }
            }, 250);
        });
        search.addEventListener('keydown', (e) => { if (e.key === 'Escape') results.style.display = 'none'; });

        renderList();
        return renderList;
    };

    const overrideApi = {};
    const overridesEl = wrap.querySelector('#leColOverrides');
    if (st.supportsOverrides) {
        overridesEl.querySelectorAll('.le-cg-card[data-mode]').forEach((card) => {
            overrideApi[card.dataset.mode] = setupOverride(card);
        });
    } else {
        overridesEl.style.display = 'none';
        wrap.querySelector('#leColOverridesNote').style.display = '';
    }

    renderGroups();
    return { changed };
}
