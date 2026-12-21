/*
 * Reseñas de productos (21 dic 2026) — tienda.
 *  - Formulario del cliente ([data-rv-form]): etiqueta de las estrellas (Malo…Excelente), hover y vista previa de
 *    fotos (hasta 4 contando las que ya subió). Sin JS el formulario funciona igual (radios + input file).
 *  - Ficha del producto ([data-rv-section]): visor de fotos con flechas del teclado y Esc, «Ver las N opiniones»
 *    (carga más desde /producto/{slug}/opiniones) y «Ver todas» de la tira de fotos.
 */
const LABELS = { 1: 'Malo', 2: 'Regular', 3: 'Bueno', 4: 'Muy bueno', 5: 'Excelente' };
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

function initForm(form) {
    const max = parseInt(form.dataset.maxPhotos || '4', 10);
    form.querySelectorAll('[data-rv-stars]').forEach((set) => {
        const labels = [...set.querySelectorAll('label')];
        const inputs = [...set.querySelectorAll('input[type=radio]')];
        const txt = set.querySelector('[data-rv-star-txt]');
        const paint = (n, cls) => labels.forEach((l, i) => l.classList.toggle(cls, i < n));
        const current = () => { const c = inputs.find((i) => i.checked); return c ? +c.value : 0; };
        const sync = () => { const n = current(); paint(n, 'is-on'); if (txt) txt.textContent = n ? LABELS[n] : txt.dataset.empty; };
        labels.forEach((l, i) => {
            l.addEventListener('mouseenter', () => { paint(i + 1, 'is-hover'); if (txt) txt.textContent = LABELS[i + 1]; });
            l.addEventListener('mouseleave', () => { paint(0, 'is-hover'); sync(); });
        });
        inputs.forEach((i) => i.addEventListener('change', sync));
        sync();
    });
    form.querySelectorAll('[data-rv-photos]').forEach((box) => {
        const file = box.querySelector('[data-rv-file]');
        const prev = box.querySelector('[data-rv-preview]');
        if (!file || !prev) return;
        file.addEventListener('change', () => {
            const have = parseInt(box.dataset.have || '0', 10) - box.querySelectorAll('input[name$="[remove_photos][]"]:checked').length;
            const room = Math.max(0, max - have);
            prev.innerHTML = '';
            const files = [...file.files];
            if (files.length > room) {
                const dt = new DataTransfer();
                files.slice(0, room).forEach((f) => dt.items.add(f));
                file.files = dt.files;
                alert(`Puedes subir hasta ${max} fotos por producto; se tomaron las primeras ${room}.`);
            }
            [...file.files].forEach((f) => {
                const img = document.createElement('img');
                img.alt = f.name;
                img.src = URL.createObjectURL(f);
                const wrap = document.createElement('span');
                wrap.className = 'eq-rv-thumb';
                wrap.appendChild(img);
                prev.appendChild(wrap);
            });
        });
    });
}

function starsHtml(n) {
    const pct = Math.max(0, Math.min(100, (n / 5) * 100));
    return `<span class="eq-rvs" role="img" aria-label="${n} de 5 estrellas"><span class="eq-rvs__bg">★★★★★</span><span class="eq-rvs__fg" style="width:${pct}%">★★★★★</span></span>`;
}

function reviewHtml(rv) {
    const shield = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/></svg>';
    const photos = (rv.photos || []).map((p, i) => `<button type="button" class="eq-rv-ph eq-rv-ph--sm" data-rv-photo data-review="${rv.id}" data-src="${esc(p.url)}" aria-label="Ampliar foto ${i + 1} de la opinión de ${esc(rv.name)}"><img src="${esc(p.url)}" alt="Foto de ${esc(rv.name)}" loading="lazy"></button>`).join('');
    return `<article class="eq-rv-item"><div class="eq-rv-item__h">${starsHtml(rv.rating)}${rv.title ? `<h4>${esc(rv.title)}</h4>` : ''}</div>` +
        `<div class="eq-rv-item__meta">${esc(rv.name)} · <time datetime="${esc(rv.iso)}">${esc(rv.date)}</time> <span class="eq-rv-ok">${shield} Compra verificada</span></div>` +
        (rv.body ? `<p class="eq-rv-item__body">${esc(rv.body)}</p>` : '') +
        (photos ? `<div class="eq-rv-item__photos">${photos}</div>` : '') +
        (rv.reply ? `<div class="eq-rv-reply"><b>Respuesta de Equiterm Industries</b><p>${esc(rv.reply)}</p></div>` : '') + '</article>';
}

function initSection(sec) {
    const dataEl = sec.querySelector('[data-rv-data]');
    const D = dataEl ? JSON.parse(dataEl.textContent) : { reviews: {} };
    const list = sec.querySelector('[data-rv-list]');
    const moreBtn = sec.querySelector('[data-rv-more]');
    let loading = false;

    const loadMore = async () => {
        if (loading || !D.more) return false;
        loading = true;
        if (moreBtn) moreBtn.disabled = true;
        try {
            const r = await fetch(`${D.more}?page=${D.next}`, { headers: { Accept: 'application/json' } });
            const d = await r.json();
            (d.items || []).forEach((rv) => { D.reviews[rv.id] = rv; list.insertAdjacentHTML('beforeend', reviewHtml(rv)); });
            D.next += 1;
            if (!d.more && moreBtn) moreBtn.remove();
            return d.more;
        } catch (e) {
            return false;
        } finally {
            loading = false;
            if (moreBtn) moreBtn.disabled = false;
        }
    };
    if (moreBtn) moreBtn.addEventListener('click', loadMore);
    const all = sec.querySelector('[data-rv-all]');
    if (all) all.addEventListener('click', async (e) => {
        e.preventDefault();
        while (await loadMore()) { /* carga todas */ }
        list.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });

    // Visor de fotos (diseño 7-foto-ampliada): fotos de UNA opinión, flechas y Esc.
    let lb = null;
    let state = null;
    let lastFocus = null;
    const close = () => { if (!lb) return; lb.remove(); lb = null; document.removeEventListener('keydown', onKey); document.body.style.overflow = ''; if (lastFocus) lastFocus.focus(); };
    const show = (i) => {
        const photos = state.rv.photos;
        state.i = (i + photos.length) % photos.length;
        lb.querySelector('[data-lb-img]').src = photos[state.i].url;
        lb.querySelector('[data-lb-img]').alt = `Foto ${state.i + 1} de ${photos.length} de la opinión de ${state.rv.name}`;
        lb.querySelector('[data-lb-count]').textContent = `${state.i + 1} de ${photos.length}`;
        lb.querySelectorAll('[data-lb-thumb]').forEach((b, k) => b.classList.toggle('is-on', k === state.i));
        lb.querySelectorAll('.eq-rv-lb__nav').forEach((b) => { b.hidden = photos.length < 2; });
    };
    function onKey(e) {
        if (e.key === 'Escape') { e.preventDefault(); close(); }
        else if (e.key === 'ArrowRight') { e.preventDefault(); show(state.i + 1); }
        else if (e.key === 'ArrowLeft') { e.preventDefault(); show(state.i - 1); }
        else if (e.key === 'Tab') {
            const f = [...lb.querySelectorAll('button:not([hidden])')];
            if (!f.length) return;
            const idx = f.indexOf(document.activeElement);
            if (e.shiftKey && idx <= 0) { e.preventDefault(); f[f.length - 1].focus(); }
            else if (!e.shiftKey && idx === f.length - 1) { e.preventDefault(); f[0].focus(); }
        }
    }
    const open = (rv, src) => {
        if (!rv || !rv.photos || !rv.photos.length) return;
        lastFocus = document.activeElement;
        state = { rv, i: Math.max(0, rv.photos.findIndex((p) => p.url === src)) };
        lb = document.createElement('div');
        lb.className = 'eq-rv-lb';
        lb.setAttribute('role', 'dialog');
        lb.setAttribute('aria-modal', 'true');
        lb.setAttribute('aria-label', 'Foto de una opinión');
        lb.innerHTML = `<div class="eq-rv-lb__box"><div class="eq-rv-lb__stage"><img data-lb-img alt="">` +
            '<button type="button" class="eq-rv-lb__nav eq-rv-lb__nav--prev" data-lb-prev aria-label="Foto anterior">‹</button>' +
            '<button type="button" class="eq-rv-lb__nav eq-rv-lb__nav--next" data-lb-next aria-label="Foto siguiente">›</button>' +
            '<span class="eq-rv-lb__count" data-lb-count></span></div>' +
            '<div class="eq-rv-lb__side"><div class="eq-rv-lb__top"><span class="eq-rv-lb__eyebrow">FOTO DE UNA OPINIÓN</span><button type="button" class="eq-rv-lb__close" data-lb-close aria-label="Cerrar (Esc)">✕</button></div>' +
            `<div class="eq-rv-item__h">${starsHtml(rv.rating)}${rv.title ? `<h4 class="eq-rv-lb__title">${esc(rv.title)}</h4>` : ''}</div>` +
            `<div class="eq-rv-item__meta">${esc(rv.name)} · ${esc(rv.date)} <span class="eq-rv-ok">Compra verificada</span></div>` +
            (rv.body ? `<p class="eq-rv-item__body">${esc(rv.body)}</p>` : '') +
            '<b style="font-size:13px">Fotos de esta opinión</b><div class="eq-rv-lb__thumbs">' +
            rv.photos.map((p, k) => `<button type="button" data-lb-thumb="${k}" aria-label="Ver foto ${k + 1}"><img src="${esc(p.url)}" alt=""></button>`).join('') + '</div>' +
            '<p class="eq-rv-lb__help">Las fotos pasan por la misma aprobación que el texto. Flechas del teclado para cambiar de foto, Esc para cerrar.</p></div></div>';
        document.body.appendChild(lb);
        document.body.style.overflow = 'hidden';
        lb.addEventListener('click', (e) => {
            if (e.target === lb || e.target.closest('[data-lb-close]')) { close(); return; }
            if (e.target.closest('[data-lb-prev]')) show(state.i - 1);
            else if (e.target.closest('[data-lb-next]')) show(state.i + 1);
            const t = e.target.closest('[data-lb-thumb]');
            if (t) show(+t.dataset.lbThumb);
        });
        document.addEventListener('keydown', onKey);
        show(state.i);
        lb.querySelector('[data-lb-close]').focus();
    };
    sec.addEventListener('click', (e) => {
        const b = e.target.closest('[data-rv-photo]');
        if (!b) return;
        open(D.reviews[b.dataset.review], b.dataset.src);
    });
}

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-rv-form]').forEach(initForm);
    document.querySelectorAll('[data-rv-section]').forEach(initSection);
});
