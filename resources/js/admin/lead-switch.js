// Bandeja de leads: cambiar de chat sin recargar la pagina.
// Al hacer clic en un chat de la lista se pide la misma URL en segundo plano (Laravel arma la vista igual
// que siempre) y se reemplazan solo las partes del lead: conversacion, compositor, ficha, modal de correo
// y modal de tarea. La URL se actualiza con history.pushState, asi que recargar, copiar el enlace y
// Atras / Adelante siguen funcionando. Si algo falla se navega normal (como antes).
import { restoreSections } from './lead-inbox-ui.js';
import { initComposer } from './lead-composer.js';

const drafts = new Map(); // lead id -> { whatsapp, nota }: lo escrito sin enviar se conserva al ir y volver
let controller = null;

const shellEl = () => document.querySelector('.lw-shell[data-lw]');

function leadIdOf(url) {
    try { return new URL(url, location.href).searchParams.get('lead'); } catch { return null; }
}

function currentLeadId() {
    return leadIdOf(location.href) || leadIdOf(document.querySelector('.lw-row.is-active')?.getAttribute('href') || '');
}

// Solo se activa en la bandeja con un chat abierto: ahi ya estan cargados los scripts de los modales.
function enabled() {
    const shell = shellEl();
    return !!(shell && shell.querySelector('.lw-conv') && document.querySelector('[data-lwm]') && document.querySelector('[data-task-modal="lead"]'));
}

function composerFields() {
    const c = document.querySelector('[data-lw-composer]');
    return {
        whatsapp: c?.querySelector('[data-pane="whatsapp"] textarea[name="text"]'),
        nota: c?.querySelector('[data-pane="nota"] textarea[name="body"]'),
    };
}

function saveDraft(id) {
    if (!id) return;
    const f = composerFields();
    const d = { whatsapp: f.whatsapp?.value || '', nota: f.nota?.value || '' };
    if (d.whatsapp.trim() || d.nota.trim()) drafts.set(id, d);
    else drafts.delete(id);
}

function restoreDraft(id) {
    const d = id && drafts.get(id);
    if (!d) return;
    const f = composerFields();
    if (f.whatsapp && !f.whatsapp.disabled && d.whatsapp) f.whatsapp.value = d.whatsapp;
    if (f.nota && d.nota) f.nota.value = d.nota;
}

function swapInner(selector, next) {
    const a = document.querySelector(selector);
    const b = next.querySelector(selector);
    if (!a || !b) return null;
    a.className = b.className;
    a.innerHTML = b.innerHTML;
    return a;
}

// Los <script> insertados con innerHTML no se ejecutan: se recrean (redactor de correo del modal).
function runScripts(root) {
    root.querySelectorAll('script').forEach((old) => {
        if (old.src) return;
        const s = document.createElement('script');
        s.textContent = old.textContent;
        old.replaceWith(s);
    });
}

function markActive(id) {
    document.querySelectorAll('.lw-row').forEach((r) => {
        r.classList.toggle('is-active', leadIdOf(r.getAttribute('href') || '') === id);
    });
}

function apply(doc, id) {
    const shell = shellEl();
    const next = doc.querySelector('.lw-shell[data-lw]');
    if (!shell || !next || !next.querySelector('.lw-conv [data-lw-composer]')) return false;

    // Contenedor del shell: has-lead (vista movil) viene del servidor; el panel de datos movil se cierra.
    shell.className = next.className;

    // Lista y contadores (como el refresco en vivo), conservando el scroll de la lista.
    const rows = document.querySelector('.lw-rows');
    const top = rows ? rows.scrollTop : 0;
    ['.lw-tiles', '.lw-chips', '.lw-rows', '.lw-kpis'].forEach((sel) => swapInner(sel, next));
    if (rows) rows.scrollTop = top;
    markActive(id);

    // Boton "Abrir ficha completa" de la cabecera.
    const full = shell.querySelector('.lw-full-btn');
    const nextFull = next.querySelector('.lw-full-btn');
    if (full && nextFull) full.href = nextFull.getAttribute('href');

    // Conversacion completa (cabecera, etapas, hilo y compositor).
    swapInner('.lw-conv', next);
    const thread = shell.querySelector('[data-lw-thread]');
    if (thread) thread.scrollTop = thread.scrollHeight;

    // Ficha del lead, con las secciones abiertas / cerradas como las dejaste.
    const info = swapInner('.lw-info', next);
    if (info) restoreSections(info);

    // Modal de correo del lead (su redactor se vuelve a conectar).
    const mail = document.querySelector('[data-lwm]');
    const nextMail = next.querySelector('[data-lwm]');
    if (mail && nextMail) {
        if (!mail.hidden) document.documentElement.classList.remove('lwm-lock');
        const fresh = document.importNode(nextMail, true);
        mail.replaceWith(fresh);
        runScripts(fresh);
    }

    // Modal de tarea (fuera del shell).
    const extra = document.querySelector('[data-lw-lead-extra]');
    const nextExtra = doc.querySelector('[data-lw-lead-extra]');
    if (extra && nextExtra) {
        extra.innerHTML = nextExtra.innerHTML;
        extra.querySelectorAll('script').forEach((s) => s.remove()); // solo hay avisos de carga completa
    }

    if (doc.title) document.title = doc.title;
    initComposer();
    restoreDraft(id);
    return true;
}

async function open(url, push) {
    const id = leadIdOf(url);
    if (!id) { location.href = url; return; }

    saveDraft(currentLeadId());
    controller?.abort();
    controller = new AbortController();
    const { signal } = controller;

    markActive(id);
    document.querySelector('.lw-conv')?.classList.add('is-switching');
    window.dispatchEvent(new CustomEvent('lw:switching', { detail: { lead: id } }));

    try {
        const res = await fetch(url, { signal, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } });
        if (!res.ok || res.redirected) throw new Error('switch failed');
        const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
        if (signal.aborted) return;
        if (!apply(doc, id)) throw new Error('unexpected page');
        if (push) history.pushState({ lwLead: id }, '', url);
        window.dispatchEvent(new CustomEvent('lw:switched', { detail: { lead: id } }));
    } catch (err) {
        if (err?.name === 'AbortError') return;
        location.href = url; // respaldo: navegacion normal
    } finally {
        if (!signal.aborted) {
            document.querySelector('.lw-conv')?.classList.remove('is-switching');
            controller = null;
        }
    }
}

document.addEventListener('click', (e) => {
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const row = e.target.closest?.('a.lw-row');
    if (!row || row.target || !enabled()) return;
    const url = new URL(row.href, location.href);
    if (url.origin !== location.origin || url.pathname !== location.pathname) return;
    const id = url.searchParams.get('lead');
    if (!id) return;
    e.preventDefault();
    if (id === currentLeadId() && !controller) return; // ya es el chat abierto
    open(url.toString(), true);
});

window.addEventListener('popstate', () => {
    if (!enabled()) return;
    const id = leadIdOf(location.href);
    if (!id) { location.reload(); return; }
    open(location.href, false);
});

if (shellEl() && currentLeadId()) {
    try { history.replaceState({ lwLead: currentLeadId() }, '', location.href); } catch { /* noop */ }
}
