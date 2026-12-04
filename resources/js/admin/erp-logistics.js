// ERP logistics: JS del módulo (entrada de Vite).
document.addEventListener('DOMContentLoaded', () => {
    // Envío B2B: al elegir el documento de origen se recarga el formulario con los datos precargados.
    const source = document.getElementById('lg-source');
    if (source) {
        source.addEventListener('change', () => {
            const [type, id] = source.value.split(':');
            const base = source.dataset.createUrl;
            window.location.href = id ? `${base}?${type}=${encodeURIComponent(id)}` : base;
        });
    }

    // Filas clicables de listados.
    document.querySelectorAll('tr[data-href]').forEach((tr) => {
        tr.addEventListener('click', (e) => {
            if (e.target.closest('a,button,form')) return;
            window.location.href = tr.dataset.href;
        });
    });

    // Partidas de recolección: agregar / quitar renglones.
    const body = document.getElementById('lg-items-body');
    const addBtn = document.getElementById('lg-add-item');
    if (body && addBtn) {
        const reindex = () => {
            body.querySelectorAll('tr').forEach((tr, i) => {
                tr.querySelectorAll('[data-field]').forEach((el) => {
                    el.name = `items[${i}][${el.dataset.field}]`;
                });
            });
        };
        addBtn.addEventListener('click', () => {
            const clone = body.querySelector('tr').cloneNode(true);
            clone.querySelectorAll('input').forEach((el) => {
                el.value = el.dataset.field === 'quantity' ? '1' : '';
            });
            body.appendChild(clone);
            reindex();
        });
        body.addEventListener('click', (e) => {
            if (!e.target.closest('.lg-remove-item')) return;
            if (body.querySelectorAll('tr').length > 1) {
                e.target.closest('tr').remove();
                reindex();
            }
        });

        // «Cargar partidas del pedido»: trae los productos con su cantidad pendiente de entregar,
        // reemplaza las partidas vacías y las que ya venían de ese mismo pedido.
        const orderSel = document.getElementById('lg-order');
        const loadBtn = document.getElementById('lg-load-order');
        const msg = document.getElementById('lg-load-order-msg');
        const fillIfEmpty = (id, value) => {
            const el = document.getElementById(id);
            if (el && !el.value.trim() && value) el.value = value;
        };
        if (orderSel && loadBtn) {
            loadBtn.addEventListener('click', async () => {
                if (!orderSel.value) {
                    msg.textContent = 'Elige un pedido primero.';
                    return;
                }
                loadBtn.disabled = true;
                msg.textContent = 'Cargando…';
                try {
                    const res = await fetch(orderSel.dataset.url.replace('__ID__', encodeURIComponent(orderSel.value)), {
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        credentials: 'same-origin',
                    });
                    if (!res.ok) throw new Error(String(res.status));
                    const { data } = await res.json();

                    if (!data.items.length) {
                        msg.textContent = `El pedido ${data.order_number} no tiene partidas pendientes de entregar.`;
                        return;
                    }

                    const template = body.querySelector('tr').cloneNode(true);
                    body.querySelectorAll('tr').forEach((tr) => {
                        const desc = tr.querySelector('[data-field="description"]').value.trim();
                        const so = tr.querySelector('[data-field="sales_order_id"]').value;
                        if (!desc || so === String(data.sales_order_id)) tr.remove();
                    });
                    data.items.forEach((item) => {
                        const row = template.cloneNode(true);
                        row.querySelectorAll('[data-field]').forEach((el) => {
                            el.value = item[el.dataset.field] ?? '';
                        });
                        body.appendChild(row);
                    });
                    reindex();

                    const customer = document.getElementById('lg-customer');
                    if (customer && !customer.value && data.customer_id) customer.value = String(data.customer_id);
                    fillIfEmpty('lg-contact-name', data.contact_name);
                    fillIfEmpty('lg-contact-phone', data.contact_phone);
                    fillIfEmpty('lg-address', data.address);

                    msg.textContent = `${data.items.length} partida(s) pendiente(s) cargada(s) de ${data.order_number}.`;
                } catch (err) {
                    msg.textContent = 'No se pudieron cargar las partidas del pedido.';
                } finally {
                    loadBtn.disabled = false;
                }
            });
        }
    }

    // Recolección: al elegir cliente, precarga contacto/teléfono/dirección si están vacíos.
    const customerSel = document.getElementById('lg-customer');
    if (customerSel) {
        customerSel.addEventListener('change', () => {
            const opt = customerSel.selectedOptions[0];
            if (!opt || !opt.value) return;
            ['lg-contact-name:contact', 'lg-contact-phone:phone', 'lg-address:address'].forEach((pair) => {
                const [id, key] = pair.split(':');
                const el = document.getElementById(id);
                if (el && !el.value.trim() && opt.dataset[key]) el.value = opt.dataset[key];
            });
        });
    }

    // Firma en canvas (mouse y táctil), se envía como PNG base64.
    const canvas = document.getElementById('lg-sign-canvas');
    if (canvas) {
        const ctx = canvas.getContext('2d');
        const ratio = window.devicePixelRatio || 1;
        const resize = () => {
            const rect = canvas.getBoundingClientRect();
            canvas.width = rect.width * ratio;
            canvas.height = rect.height * ratio;
            ctx.scale(ratio, ratio);
            ctx.lineWidth = 2.2;
            ctx.lineCap = 'round';
            ctx.strokeStyle = '#111827';
        };
        resize();
        let drawing = false;
        let dirty = false;
        const pos = (e) => {
            const r = canvas.getBoundingClientRect();
            return { x: e.clientX - r.left, y: e.clientY - r.top };
        };
        canvas.addEventListener('pointerdown', (e) => {
            drawing = true;
            const p = pos(e);
            ctx.beginPath();
            ctx.moveTo(p.x, p.y);
            canvas.setPointerCapture(e.pointerId);
        });
        canvas.addEventListener('pointermove', (e) => {
            if (!drawing) return;
            const p = pos(e);
            ctx.lineTo(p.x, p.y);
            ctx.stroke();
            dirty = true;
        });
        const stop = () => { drawing = false; };
        canvas.addEventListener('pointerup', stop);
        canvas.addEventListener('pointercancel', stop);

        document.getElementById('lg-sign-clear')?.addEventListener('click', () => {
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            dirty = false;
        });
        document.getElementById('lg-sign-form')?.addEventListener('submit', (e) => {
            if (!dirty) {
                e.preventDefault();
                alert('Dibuja la firma antes de guardar.');
                return;
            }
            document.getElementById('lg-sign-data').value = canvas.toDataURL('image/png');
        });
    }
});
