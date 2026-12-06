// Bandeja de leads: compositor de WhatsApp (plantillas aprobadas, parametros y modo Mensaje / Plantilla).
// Antes vivia en linea en index.blade.php y solo se conectaba al cargar la pagina; ahora lead-switch.js
// reemplaza el compositor al cambiar de chat sin recargar y vuelve a llamar initComposer().
export function initComposer() {
    const composer = document.querySelector('[data-lw-composer]');
    if (!composer || composer.dataset.lwComposerReady) return;
    composer.dataset.lwComposerReady = '1';

    const pane = composer.querySelector('[data-pane="whatsapp"]');
    const tab = composer.querySelector('.lw-tabs [data-tab="whatsapp"]');
    let loaded = false;

    function syncMode() {
        if (!pane) return;
        const checked = pane.querySelector('[data-wa-mode]:checked');
        // Sin selector (WhatsApp QR) el modo siempre es texto.
        const mode = checked ? checked.value : (pane.querySelector('[data-wa-mode]') ? 'template' : 'text');
        pane.querySelectorAll('[data-wa-part]').forEach((p) => { p.hidden = p.dataset.waPart !== mode; });
        const tpl = pane.querySelector('[data-wa-template]');
        if (tpl) tpl.disabled = mode !== 'template';
        pane.querySelectorAll('[data-wa-params] input').forEach((i) => { i.disabled = mode !== 'template'; });
        const txt = pane.querySelector('textarea[name="text"]');
        if (txt) txt.required = mode === 'text' && !txt.disabled;
    }

    function loadTemplates() {
        if (loaded || !pane) return;
        const select = pane.querySelector('[data-wa-template]');
        if (!select) return;
        loaded = true;
        const params = pane.querySelector('[data-wa-params]');
        const lang = pane.querySelector('[data-wa-language]');
        const hint = pane.querySelector('[data-wa-hint]');
        const firstName = pane.dataset.waFirstName || '';
        let templates = [];

        function renderParams() {
            const t = templates.find((x) => x.name === select.value);
            params.innerHTML = '';
            if (lang) lang.value = (t && t.language) || 'es_MX';
            ((t && t.params) || []).forEach((label, i) => {
                const l = document.createElement('label');
                l.textContent = label + ' ';
                const inp = document.createElement('input');
                inp.className = 'erp-input';
                inp.type = 'text';
                inp.name = 'params[]';
                inp.maxLength = 1024;
                inp.required = true;
                if (i === 0 && /nombre/i.test(label)) inp.value = firstName;
                l.appendChild(inp);
                params.appendChild(l);
            });
            syncMode();
        }

        fetch(pane.dataset.waTemplates, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
            .then((r) => r.json())
            .then((data) => {
                templates = data.templates || [];
                select.innerHTML = '';
                const first = document.createElement('option');
                first.value = '';
                first.textContent = templates.length ? 'Elige una plantilla aprobada…' : 'No hay plantillas aprobadas';
                select.appendChild(first);
                templates.forEach((t) => {
                    const o = document.createElement('option');
                    o.value = t.name;
                    o.textContent = t.label + ' (' + t.name + ')';
                    select.appendChild(o);
                });
                if (select.dataset.old) select.value = select.dataset.old;
                if (!templates.length && hint) {
                    hint.hidden = false;
                    hint.textContent = 'Crea y aprueba plantillas en Meta (WhatsApp Manager). Aparecerán aquí en unos minutos.';
                }
                renderParams();
            })
            .catch(() => { select.innerHTML = '<option value="">No se pudieron cargar las plantillas</option>'; });
        select.addEventListener('change', renderParams);
    }

    if (tab) tab.addEventListener('click', () => { loadTemplates(); syncMode(); });
    if (tab && tab.classList.contains('is-on')) { loadTemplates(); syncMode(); }
    if (pane) pane.addEventListener('change', syncMode);
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initComposer);
else initComposer();
