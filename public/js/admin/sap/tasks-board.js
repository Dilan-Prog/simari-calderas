/*
 * Tareas v2 — Tablero por estado (VentasCRM-tasks.dc.html, M.boardCols / M.card): columnas Abierto,
 * Pendiente, En Proceso, En Revisión y Cerrada; tarjeta con folio, título, relacionado, tipo, prioridad,
 * vencimiento en color, iniciales del responsable, distintivo de automatización y cerradas atenuadas.
 * Arrastrar una tarjeta a otra columna llama a opts.onMove(id, status).
 *
 *   var b = new TasksBoard(el, {columns:[{value,label,tone}], isSelected(id), onToggle(id), onOpen(row),
 *                               onMove(id, status), onMenu(row, x, y)});
 *   b.render(rows);
 */
(function () {
    'use strict';

    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    var TONES = { ok: '#16a34a', bad: '#dc2626', warn: '#f59e0b', info: '#2563eb', neu: '#9ca3af', brand: '#f97316' };
    var PRIO = { alta: ['#b91c1c', '#fde8e8'], media: ['#a16207', '#fef3c7'], baja: ['#4b5563', '#f0f1f3'] };

    function Board(el, opts) {
        this.el = el;
        this.o = opts || {};
        this.rows = [];
        this.drag = null;
        this.hot = null;
        this.bind();
    }

    Board.prototype.card = function (r) {
        var closed = r.status === 'closed';
        var late = r.due_state === 'overdue';
        var today = r.due_state === 'today';
        var p = PRIO[r.priority] || null;
        var due = r.due_short
            ? (closed ? 'Cerrada · ' : (late ? 'Vencida · ' : (today ? 'Hoy · ' : 'Vence '))) + r.due_short
            : (closed ? 'Cerrada' : 'Sin fecha límite');
        var dFg = closed ? '#15803d' : (late ? '#b91c1c' : (today ? '#a16207' : '#4b5563'));
        var none = !r.owner;
        var auto = r.origin_key !== 'manual';
        var sel = this.o.isSelected && this.o.isSelected(r.id);
        var rel = r.related_text
            ? (r.related && r.related.url
                ? '<a class="tl-card__rel" href="' + esc(r.related.url) + '" data-rel="' + r.id + '" title="' + esc(r.related_text) + '">' + esc(r.related_text) + '</a>'
                : '<span class="tl-card__rel is-text" title="' + esc(r.related_text) + '">' + esc(r.related_text) + '</span>')
            : '';
        return '<article class="tl-card' + (sel ? ' is-sel' : '') + '" draggable="true" data-card="' + r.id + '" style="opacity:' + (closed ? '0.72' : '1') + ';border-color:' + (late ? '#fca5a5' : '') + '"' +
            ' aria-label="' + esc(r.folio + ': ' + r.title + ', ' + r.status_label) + '">' +
            '<div class="tl-card__top"><input type="checkbox" class="tl-card__cb" data-csel="' + r.id + '"' + (sel ? ' checked' : '') + ' aria-label="Seleccionar ' + esc(r.folio) + '">' +
            '<span class="tl-card__f">' + esc(r.folio) + '</span>' +
            (auto ? '<span class="tl-card__auto" title="' + esc(r.origin_label) + '">' + (r.origin_key === 'correo' ? 'Correo' : 'Auto') + '</span>' : '') +
            (p ? '<span class="tl-card__prio" style="color:' + p[0] + ';background:' + p[1] + '">' + esc(r.priority_label) + '</span>' : '') + '</div>' +
            '<button type="button" class="tl-card__open" data-copen="' + r.id + '" aria-label="' + esc('Abrir ' + r.folio + ': ' + r.title) + '">' + esc(r.title) + '</button>' +
            rel +
            (r.type_label ? '<span class="tl-card__tipo">' + esc(r.type_label) + '</span>' : '') +
            '<div class="tl-card__foot"><span class="tl-card__due" style="color:' + dFg + ';font-weight:' + (late ? '700' : '600') + '">' + esc(due) + '</span>' +
            '<span class="tl-card__av" style="background:' + (none ? '#f0f1f3' : '#ffedd5') + ';color:' + (none ? '#6b7280' : '#9a3412') + '" title="Responsable: ' + esc(r.owner || 'Sin asignar') + '">' + esc(none ? '?' : r.owner_initials) + '</span></div>' +
            '</article>';
    };

    Board.prototype.render = function (rows) {
        var self = this;
        if (rows) this.rows = rows;
        var html = (this.o.columns || []).map(function (c) {
            var L = self.rows.filter(function (r) { return r.status === c.value; });
            var hot = self.hot === c.value;
            return '<section class="tl-col' + (hot ? ' is-hot' : '') + '" data-drop="' + esc(c.value) + '" aria-label="' + esc(c.label + ', ' + L.length + (L.length === 1 ? ' tarea' : ' tareas')) + '">' +
                '<div class="tl-col__head"><span class="tl-col__dot" style="background:' + (TONES[c.tone] || TONES.neu) + '"></span><h2 class="tl-col__n">' + esc(c.label) + '</h2><span class="tl-col__cnt">' + L.length + '</span></div>' +
                '<div class="tl-col__body">' + L.map(function (r) { return self.card(r); }).join('') +
                (!L.length ? '<div class="tl-col__empty">' + (hot ? 'Suelta aquí' : 'Sin tareas en este estado') + '</div>' : '') + '</div></section>';
        }).join('');
        this.el.innerHTML = html;
    };

    Board.prototype.row = function (id) {
        for (var i = 0; i < this.rows.length; i++) if (this.rows[i].id === id) return this.rows[i];
        return null;
    };

    Board.prototype.setHot = function (v) {
        if (this.hot === v) return;
        this.hot = v;
        Array.prototype.forEach.call(this.el.querySelectorAll('[data-drop]'), function (z) {
            var on = z.getAttribute('data-drop') === v;
            z.classList.toggle('is-hot', on);
            var em = z.querySelector('.tl-col__empty');
            if (em) em.textContent = on ? 'Suelta aquí' : 'Sin tareas en este estado';
        });
    };

    Board.prototype.bind = function () {
        var self = this, el = this.el;
        el.addEventListener('dragstart', function (e) {
            var c = e.target.closest('[data-card]');
            if (!c) return;
            self.drag = +c.getAttribute('data-card');
            try { e.dataTransfer.setData('text/plain', String(self.drag)); e.dataTransfer.effectAllowed = 'move'; } catch (x) { /* nada */ }
            setTimeout(function () { c.classList.add('is-drag'); }, 0);
        });
        el.addEventListener('dragend', function () {
            self.drag = null; self.setHot(null);
            Array.prototype.forEach.call(el.querySelectorAll('.is-drag'), function (x) { x.classList.remove('is-drag'); });
        });
        el.addEventListener('dragover', function (e) {
            var z = e.target.closest('[data-drop]');
            if (!z || !self.drag) return;
            e.preventDefault();
            try { e.dataTransfer.dropEffect = 'move'; } catch (x) { /* nada */ }
            self.setHot(z.getAttribute('data-drop'));
        });
        el.addEventListener('dragleave', function (e) { if (!el.contains(e.relatedTarget)) self.setHot(null); });
        el.addEventListener('drop', function (e) {
            var z = e.target.closest('[data-drop]');
            if (!z) return;
            e.preventDefault();
            var id = self.drag;
            if (!id) { try { id = +e.dataTransfer.getData('text/plain'); } catch (x) { id = null; } }
            self.drag = null; self.setHot(null);
            var r = id && self.row(id);
            var to = z.getAttribute('data-drop');
            if (r && r.status !== to && self.o.onMove) self.o.onMove(id, to);
        });
        el.addEventListener('click', function (e) {
            var t;
            if ((t = e.target.closest('[data-csel]'))) { if (self.o.onToggle) self.o.onToggle(+t.getAttribute('data-csel')); return; }
            if ((t = e.target.closest('[data-rel]'))) {
                if (e.ctrlKey || e.metaKey || e.button !== 0) return;
                e.preventDefault();
                if (self.o.onOpenRel) self.o.onOpenRel(self.row(+t.getAttribute('data-rel')));
                return;
            }
            if ((t = e.target.closest('[data-copen]'))) { if (self.o.onOpen) self.o.onOpen(self.row(+t.getAttribute('data-copen'))); return; }
            if ((t = e.target.closest('[data-card]')) && (e.ctrlKey || e.metaKey) && self.o.onToggle) self.o.onToggle(+t.getAttribute('data-card'));
        });
        el.addEventListener('dblclick', function (e) {
            var c = e.target.closest('[data-card]');
            if (c && !e.target.closest('input,a') && self.o.onOpen) self.o.onOpen(self.row(+c.getAttribute('data-card')));
        });
        el.addEventListener('contextmenu', function (e) {
            var c = e.target.closest('[data-card]');
            if (!c || !self.o.onMenu) return;
            e.preventDefault();
            self.o.onMenu(self.row(+c.getAttribute('data-card')), e.clientX, e.clientY);
        });
    };

    window.TasksBoard = Board;
})();
