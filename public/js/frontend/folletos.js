/* Visor de folletos. Cada hoja llega como HTML (612 x 792 pt = 816 x 1056 px) y se pinta en un shadow root
   escalado; así el texto se ve nítido con zoom y los enlaces de los productos funcionan. */
(() => {
    const $ = (id) => document.getElementById('fol-' + id);
    // Navegadores sin shadow DOM declarativo: se arma a mano para las portadas.
    document.querySelectorAll('.fol-host > template[shadowrootmode]').forEach((t) => { t.parentNode.attachShadow({ mode: 'open' }).append(t.content); t.remove(); });
    if (!$('v') || !$('data')) return;

    const D = JSON.parse($('data').textContent);
    const PW = 816, PH = 1056;
    const v = $('v'), sg = $('sg'), bk = $('bk'), zm = $('zm'), all = $('all'), hits = $('hits');
    const calm = matchMedia('(prefers-reduced-motion:reduce)');
    const cache = {};           // slug -> { pages, text, css, nodes }
    let c = null;               // folleto abierto
    let p = 1, two = true, z = 1, x = 0, y = 0, W = 0, H = 0, busy = false, back = null, pushed = false, turn = 0;

    const esc = (s) => s.replace(/[&<>"]/g, (m) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[m]));
    const norm = (s) => s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    const isOpen = () => v.classList.contains('on');
    const total = () => (c && c.pages ? c.pages.length : 0);

    /* ----- hojas ----- */
    function host(n) {
        const h = document.createElement('div');
        h.className = 'fol-host';
        const r = h.attachShadow({ mode: 'open' });
        r.innerHTML = '<style>:host{all:initial;display:block}a{cursor:pointer}img{-webkit-user-drag:none}' + c.css + '</style>' + c.pages[n - 1];
        r.querySelectorAll('a[href]').forEach((a) => { a.draggable = false; if (!/^#p\d+$/.test(a.getAttribute('href'))) { a.target = '_blank'; a.rel = 'noopener'; } });
        return h;
    }
    // Las hojas del libro se reutilizan al pasar de una a otra; así no se vuelven a cargar sus fotos.
    const page = (n) => c.nodes[n] || (c.nodes[n] = host(n));
    function mini(n) {
        const m = document.createElement('span');
        m.className = 'fol-mini'; m.inert = true; m.setAttribute('aria-hidden', 'true');
        m.append(host(n));
        return m;
    }

    /* ----- libro ----- */
    const single = () => sg.clientWidth < 760 || sg.clientWidth < sg.clientHeight;
    const spread = (n) => {
        if (!two) return [null, n];
        if (n <= 1) return [null, 1];
        if (n % 2) n--;
        return [n, n + 1 <= total() ? n + 1 : null];
    };
    const seen = () => spread(p).filter(Boolean);
    const shift = ([l, r]) => (two ? (l ? (r ? 0 : W / 2) : -W / 2) : 0);
    function half(side, n) {
        const d = document.createElement('div');
        d.className = `fol-hf fol-${side}` + (n ? '' : ' e');
        d.style.cssText = `width:${W}px;left:${two && side === 'R' ? W : 0}px`;
        if (n) d.append(page(n));
        return d;
    }
    function size() {
        two = !single();
        const small = sg.clientWidth < 760, m = small ? 10 : 84;
        const aw = (sg.clientWidth - m * 2) / (two ? 2 : 1), ah = zm.clientHeight - (small ? 20 : 44);
        H = Math.max(80, Math.min(ah, (aw * PH) / PW));
        W = Math.floor((H * PW) / PH);
        bk.style.width = (two ? W * 2 : W) + 'px';
        bk.style.height = Math.floor(H) + 'px';
        bk.style.setProperty('--s', W / PW);
        bk.classList.toggle('one', !two);
    }
    function draw() {
        const s = spread(p);
        bk.replaceChildren(...(two ? [half('L', s[0])] : []), half('R', s[1]));
        bk.style.transform = `translateX(${shift(s)}px)`;
        ui();
    }
    function ui() {
        if (!total()) return;
        const s = seen(), end = s.at(-1);
        if (document.activeElement !== $('p')) $('p').value = s.join('–');
        $('total').textContent = total();
        $('prev').disabled = $('start').disabled = s[0] <= 1;
        $('next').disabled = $('last').disabled = end >= total();
        $('pc').textContent = Math.round(z * 100) + '%';
        $('out').disabled = z <= 1;
        $('in').disabled = z >= 4;
        sg.classList.toggle('z', z > 1);
        all.querySelectorAll('button').forEach((b, i) => (s.includes(i + 1) ? b.setAttribute('aria-current', 'page') : b.removeAttribute('aria-current')));
        const u = c.url + (s[0] > 1 ? '?pagina=' + s[0] : '');
        $('copy').dataset.u = u;
        $('wa').href = 'https://wa.me/?text=' + encodeURIComponent(`${c.title} de Equiterm Industries: ${u}`);
        if (location.href !== u) history.replaceState(history.state, '', u);
        // Se arma por adelantado lo que sigue para que la vuelta de hoja no espere.
        for (const n of [end + 1, end + 2, s[0] - 1, s[0] - 2]) if (n > 0 && n <= total()) page(n);
    }
    function go(n, anim = true) {
        if (busy || !total()) return;
        n = Math.max(1, Math.min(total(), n));
        const a = spread(p), b = spread(n);
        zset(1);
        if (a + '' === b + '') { p = n; return ui(); }
        const f = n > p, id = ++turn;
        p = n;
        if (!anim || calm.matches) return draw();
        busy = true;
        const done = () => { if (id === turn) { busy = false; if (isOpen()) draw(); } };
        if (!two) {
            draw();
            bk.animate([{ transform: `translateX(${f ? 60 : -60}px)`, opacity: 0.2 }, { transform: 'none', opacity: 1 }], { duration: 240, easing: 'ease-out' }).onfinish = () => { busy = false; };
            return;
        }
        const leaf = document.createElement('div'), front = document.createElement('div'), rear = document.createElement('div');
        leaf.className = 'fol-lf';
        leaf.style.cssText = `width:${W}px;left:${f ? W : 0}px;transform-origin:${f ? 'left' : 'right'}`;
        rear.className = 'bc';
        const fr = f ? a[1] : a[0], re = f ? b[0] : b[1];
        if (fr) front.append(page(fr));
        if (re) rear.append(page(re));
        leaf.append(front, rear);
        bk.replaceChildren(half('L', f ? a[0] : b[0]), half('R', f ? b[1] : a[1]), leaf);
        bk.style.transform = `translateX(${shift(b)}px)`;
        ui();
        leaf.animate([{ transform: 'rotateY(0)' }, { transform: `rotateY(${f ? -180 : 180}deg)` }], { duration: 620, easing: 'cubic-bezier(.45,.05,.25,1)', fill: 'forwards' }).onfinish = done;
    }
    const step = (d) => { const s = seen(); go(d > 0 ? s.at(-1) + 1 : s[0] - 1); };
    function zset(n, nx = x, ny = y) {
        z = Math.max(1, Math.min(4, n));
        if (z === 1) nx = ny = 0;
        const mx = Math.max(0, (bk.offsetWidth * z - sg.clientWidth) / 2 + 40), my = Math.max(0, (bk.offsetHeight * z - zm.clientHeight) / 2 + 40);
        x = Math.max(-mx, Math.min(mx, nx));
        y = Math.max(-my, Math.min(my, ny));
        zm.style.transform = z === 1 ? '' : `translate(${x}px,${y}px) scale(${z})`;
        ui();
    }

    /* ----- paneles ----- */
    function pops(k) {
        hits.classList.toggle('on', k === 'hits');
        $('menu').classList.toggle('on', k === 'menu');
        $('share').setAttribute('aria-expanded', k === 'menu');
    }
    const lazy = new IntersectionObserver((es) => es.forEach((e) => {
        if (!e.isIntersecting || !total()) return;
        lazy.unobserve(e.target);
        e.target.append(host(+e.target.parentNode.dataset.p));
    }), { root: all, rootMargin: '300px' });
    function thumbs() {
        lazy.disconnect();
        all.firstElementChild.innerHTML = c.pages.map((_, i) => `<li><button type="button" data-p="${i + 1}"><span class="fol-mini" inert aria-hidden="true"></span>Página ${i + 1}</button></li>`).join('');
        all.querySelectorAll('.fol-mini').forEach((m) => lazy.observe(m));
    }
    function grid(on) {
        all.classList.toggle('on', on);
        $('thumbs').setAttribute('aria-pressed', on);
        $('prev').style.visibility = $('next').style.visibility = on ? 'hidden' : '';
        if (on) all.querySelector('[aria-current]')?.focus();
    }
    let tt;
    const toast = (s) => { $('toast').textContent = s; $('toast').classList.add('on'); clearTimeout(tt); tt = setTimeout(() => $('toast').classList.remove('on'), 2200); };

    /* ----- abrir, cargar y cerrar ----- */
    function state(kind) {
        v.classList.toggle('wait', !!kind);
        $('state').classList.toggle('on', !!kind);
        if (kind === 'load') $('state').innerHTML = '<span class="fol-spin"></span><p>Abriendo el folleto…</p>';
        if (kind === 'error') {
            $('state').innerHTML = '<p>No pudimos abrir el folleto. Revisa tu conexión e inténtalo de nuevo, o descarga el PDF.</p><button type="button">Reintentar</button>';
            $('state').querySelector('button').onclick = load;
        }
        if (!kind) $('state').innerHTML = '';
    }
    async function load() {
        const mine = c;
        if (!mine.pages) {
            state('load');
            try {
                const r = await fetch(mine.hojas, { headers: { Accept: 'application/json' } });
                if (!r.ok) throw new Error(r.status);
                const j = await r.json();
                if (!j.pages?.length) throw new Error('vacío');
                Object.assign(mine, { pages: j.pages, text: j.text || [], css: j.css || '', nodes: {} });
            } catch {
                if (c === mine && isOpen()) state('error');
                return;
            }
        }
        if (c !== mine || !isOpen()) return;
        state();
        p = Math.max(1, Math.min(total(), p));
        size(); thumbs(); draw();
    }
    // Lo demás de la página queda fuera del foco y del lector de pantalla mientras el visor está abierto.
    const rest = (on) => [...document.body.children].forEach((e) => {
        if (e === v || /^(SCRIPT|STYLE|LINK|NOSCRIPT)$/.test(e.tagName)) return;
        if (on && !e.inert) { e.inert = true; e.dataset.fol = ''; } else if (!on && 'fol' in e.dataset) { e.inert = false; delete e.dataset.fol; }
    });
    function open(slug, n = 1, from = null, push = false) {
        const f = D.folletos.find((i) => i.slug === slug);
        if (!f) return false;
        c = cache[slug] || (cache[slug] = f);
        back = from || back; p = n; busy = false; turn++;
        $('t').textContent = c.title;
        $('chip').hidden = !c.logo;
        if (c.logo) { $('logo').src = c.logo; $('logo').alt = c.brand; }
        $('pdf').href = c.pdf;
        $('q').value = '';
        pops(); grid(false);
        bk.replaceChildren();
        zm.style.transform = ''; z = 1; x = y = 0;
        if (push) { history.pushState({ folleto: slug }, '', c.url); pushed = true; }
        v.classList.add('on');
        document.body.classList.add('fol-lock');
        rest(true);
        $('close').focus();
        load();
        return true;
    }
    function hide() {
        if (!isOpen()) return;
        if (document.fullscreenElement) document.exitFullscreen();
        v.classList.remove('on');
        document.body.classList.remove('fol-lock');
        rest(false);
        (back?.isConnected ? back : document.querySelector('.fol a[data-folleto].fol-btn'))?.focus({ preventScroll: true });
    }
    // Cerrar equivale a «Atrás» si el visor se abrió desde la página; si se llegó directo, solo cambia la dirección.
    function close() {
        hide();
        if (pushed) { pushed = false; history.back(); } else history.replaceState(null, '', D.inicio);
    }
    const fromUrl = () => D.folletos.find((f) => new URL(f.url).pathname === location.pathname);
    addEventListener('popstate', () => {
        const f = fromUrl();
        if (f) { pushed = !!history.state?.folleto; open(f.slug, +new URLSearchParams(location.search).get('pagina') || 1); } else { pushed = false; hide(); }
    });

    document.addEventListener('click', (e) => {
        const a = e.target.closest?.('[data-folleto]');
        if (a && !e.ctrlKey && !e.metaKey && !e.shiftKey && !e.altKey && open(a.dataset.folleto, 1, a, true)) e.preventDefault();
    });
    $('close').onclick = close;
    $('prev').onclick = () => step(-1);
    $('next').onclick = () => step(1);
    $('start').onclick = () => go(1);
    $('last').onclick = () => go(total());
    $('in').onclick = () => zset(z + 0.5);
    $('out').onclick = () => zset(z - 0.5);
    $('thumbs').onclick = () => grid(!all.classList.contains('on'));
    all.onclick = (e) => { const b = e.target.closest('[data-p]'); if (b) { grid(false); go(+b.dataset.p, false); $('thumbs').focus(); } };
    if (!document.fullscreenEnabled) $('full').hidden = true;
    $('full').onclick = () => (document.fullscreenElement ? document.exitFullscreen() : v.requestFullscreen().catch(() => toast('Tu navegador no permite pantalla completa aquí')));
    $('p').onfocus = (e) => e.target.select();
    $('p').onchange = (e) => { const n = parseInt(e.target.value, 10); e.target.blur(); if (n) go(n); else ui(); };
    $('p').onblur = ui;
    $('share').onclick = () => pops($('menu').classList.contains('on') ? '' : 'menu');
    $('wa').onclick = () => pops();
    $('copy').onclick = async (e) => {
        const u = e.currentTarget.dataset.u;
        try { await navigator.clipboard.writeText(u); } catch {
            const t = document.createElement('textarea');
            t.value = u; v.append(t); t.select(); document.execCommand('copy'); t.remove();
        }
        pops(); $('share').focus(); toast('Enlace copiado');
    };

    /* ----- buscador ----- */
    function find() {
        const raw = $('q').value.trim(), q = norm(raw);
        if (q.length < 2 || !total()) return pops();
        const list = [];
        c.text.forEach((t, i) => {
            const T = norm(t), k = T.indexOf(q);
            if (k < 0) return;
            let n = 0;
            for (let j = k; j > -1; j = T.indexOf(q, j + q.length)) n++;
            const s = Math.max(0, k - 34);
            const cut = T.length === t.length
                ? (s ? '…' : '') + esc(t.slice(s, k)) + '<mark>' + esc(t.slice(k, k + q.length)) + '</mark>' + esc(t.slice(k + q.length, k + q.length + 56)) + '…'
                : esc(t.slice(0, 90)) + '…';
            list.push([i + 1, n, cut]);
        });
        const box = $('q').parentElement;
        hits.style.left = innerWidth > 759 ? Math.min(box.offsetLeft, innerWidth - 394) + 'px' : '';
        hits.innerHTML = list.length
            ? list.map(([n, k, s]) => `<button type="button" data-p="${n}"><span><b>Página ${n}${k > 1 ? ` (${k} veces)` : ''}</b>${s}</span></button>`).join('')
            : `<p>No encontramos «${esc(raw)}» en este folleto. Prueba con el modelo o la marca.</p>`;
        hits.querySelectorAll('button').forEach((b) => b.prepend(mini(+b.dataset.p)));
        pops('hits');
    }
    let ft;
    $('q').oninput = () => { clearTimeout(ft); ft = setTimeout(find, 120); };
    $('q').onfocus = find;
    $('q').onkeydown = (e) => { if (e.key === 'Enter') { clearTimeout(ft); find(); hits.querySelector('button')?.click(); } };
    hits.onclick = (e) => {
        const b = e.target.closest('[data-p]');
        if (!b) return;
        pops(); grid(false); go(+b.dataset.p);
        ($('next').disabled ? $('close') : $('next')).focus();
    };
    v.addEventListener('pointerdown', (e) => { if (!e.target.closest('.fol-pop,.fol-find,#fol-share')) pops(); });

    /* ----- teclado y foco ----- */
    document.addEventListener('keydown', (e) => {
        if (!isOpen()) return;
        if (e.key === 'Escape') {
            e.preventDefault();
            if (v.querySelector('.fol-pop.on')) pops();
            else if (all.classList.contains('on')) { grid(false); $('thumbs').focus(); }
            else if (z > 1) zset(1);
            else close();
        } else if (e.key === 'Tab') {
            const f = [...v.querySelectorAll('button,a[href],input')].filter((i) => !i.disabled && i.getClientRects().length && getComputedStyle(i).visibility !== 'hidden');
            const a = f[0], b = f.at(-1);
            if (e.shiftKey && document.activeElement === a) { e.preventDefault(); b.focus(); } else if (!e.shiftKey && document.activeElement === b) { e.preventDefault(); a.focus(); }
        } else if (!e.ctrlKey && !e.metaKey && !e.altKey && !e.target.matches?.('input') && !all.classList.contains('on') && total()) {
            const act = { ArrowRight: () => step(1), PageDown: () => step(1), ArrowLeft: () => step(-1), PageUp: () => step(-1), Home: () => go(1), End: () => go(total()), '+': () => zset(z + 0.5), '-': () => zset(z - 0.5) }[e.key];
            if (act) { e.preventDefault(); act(); }
        }
    });

    /* ----- arrastrar, deslizar, pellizcar y rueda ----- */
    const pt = new Map();
    let s0 = null, moved = 0, pinch = false;
    const dist = () => { const [a, b] = [...pt.values()]; return b ? Math.hypot(a[0] - b[0], a[1] - b[1]) : 0; };
    const grab = (e) => { s0 = { x: e.clientX, y: e.clientY, ox: x, oy: y, z, d: dist(), id: e.pointerId }; };
    zm.addEventListener('pointerdown', (e) => {
        if (e.button) return;
        if (!pt.size) { moved = 0; pinch = false; }
        pt.set(e.pointerId, [e.clientX, e.clientY]);
        grab(e);
    });
    zm.addEventListener('pointermove', (e) => {
        if (!pt.has(e.pointerId)) return;
        if (e.pointerType === 'mouse' && !e.buttons) { pt.delete(e.pointerId); return; }
        pt.set(e.pointerId, [e.clientX, e.clientY]);
        if (pt.size > 1 && s0.d) { moved = 99; pinch = true; zm.classList.add('dr'); zset((s0.z * dist()) / s0.d); return; }
        moved = Math.max(moved, Math.abs(e.clientX - s0.x), Math.abs(e.clientY - s0.y));
        if (moved < 6) return;
        // La captura empieza hasta que hay movimiento: un clic simple llega a los enlaces de la hoja.
        if (!zm.hasPointerCapture(e.pointerId)) zm.setPointerCapture(e.pointerId);
        if (z > 1) { zm.classList.add('dr'); zset(z, s0.ox + e.clientX - s0.x, s0.oy + e.clientY - s0.y); }
    });
    const drop = (e) => {
        if (!pt.has(e.pointerId)) return;
        const many = pt.size > 1;
        pt.delete(e.pointerId);
        zm.classList.remove('dr');
        if (many) {
            // Queda un dedo tras el pellizco: sigue moviendo desde donde está.
            const [id, q] = [...pt.entries()][0] || [];
            if (q) grab({ clientX: q[0], clientY: q[1], pointerId: id });
            return;
        }
        const dx = e.clientX - s0.x, dy = e.clientY - s0.y;
        if (e.type === 'pointerup' && z === 1 && !pinch && Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy)) step(dx < 0 ? 1 : -1);
    };
    addEventListener('pointerup', drop);
    addEventListener('pointercancel', drop);
    zm.addEventListener('click', (e) => {
        const a = e.composedPath().find((n) => n.tagName === 'A');
        if (!a) return;
        const m = (a.getAttribute('href') || '').match(/^#p(\d+)$/);
        if (moved >= 6 || m) e.preventDefault();
        if (moved < 6 && m) go(+m[1]);
    });
    zm.addEventListener('dblclick', (e) => {
        if (e.composedPath().some((n) => n.tagName === 'A')) return;
        const b = zm.parentNode.getBoundingClientRect(), dx = b.left + b.width / 2 - e.clientX, dy = b.top + zm.clientHeight / 2 - e.clientY;
        if (z > 1) zset(1); else zset(2.2, dx * 2.2, dy * 2.2);
    });
    let last = 0;
    sg.addEventListener('wheel', (e) => {
        if (all.classList.contains('on')) return;
        e.preventDefault();
        if (!total()) return;
        if (e.ctrlKey) return zset(z * (e.deltaY < 0 ? 1.15 : 0.87));
        if (z > 1) return zset(z, x - e.deltaX, y - e.deltaY);
        if (Date.now() - last > 420 && Math.abs(e.deltaY) + Math.abs(e.deltaX) > 12) { last = Date.now(); step(e.deltaY + e.deltaX > 0 ? 1 : -1); }
    }, { passive: false });
    new ResizeObserver(() => { if (isOpen() && total()) { turn++; busy = false; size(); zset(1); draw(); } }).observe(sg);

    document.body.append(v); // fuera de <main>, para poder dejar inerte todo lo demás
    if (D.abierto) open(D.abierto, D.pagina);
})();
