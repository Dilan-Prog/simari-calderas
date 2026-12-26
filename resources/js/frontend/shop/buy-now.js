// Medición de "Comprar ahora" y "Agregar al carrito", y envío de "Comprar ahora"
// (ficha y tarjetas: cualquier form[data-buy-now]).

/** @param {DOMStringMap} data data-product-id, data-sku, data-name y data-price del botón */
export function trackAddToCart(data, quantity) {
    window.AdTracking?.track('add_to_cart', { productId: data.productId });

    // GA4 e-commerce (vía GTM) -- independiente de AdTracking de arriba,
    // que es nuestro propio sistema de atribución y no se toca.
    const price = parseFloat(data.price);
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({ ecommerce: null }); // limpia el ecommerce previo antes de cada push (recomendación de Google)
    window.dataLayer.push({
        event: 'add_to_cart',
        ecommerce: {
            currency: 'MXN',
            value: price * quantity,
            items: [{ item_id: data.sku, item_name: data.name, price, quantity }],
        },
    });
}

// Formulario normal que lleva al checkout: aquí solo se mide y se evita el doble
// clic. Delegado: también sirve para tarjetas cargadas después (búsqueda en vivo).
document.addEventListener('submit', (e) => {
    const form = e.target.closest('form[data-buy-now]');
    if (!form) return;

    const button = form.querySelector('button');
    form.elements.visitor_uuid.value = window.__adVisitorUuid || '';
    button.disabled = true;
    trackAddToCart(button.dataset, Number(form.elements.quantity.value));
});

// «Atrás» puede mostrar la copia guardada de la página, con el botón bloqueado.
window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-buy-now] button').forEach((button) => { button.disabled = false; });
});
