<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\EmailTemplate;
use App\Models\Quote;
use App\Support\EmailTemplates\Renderer;
use Illuminate\Support\Facades\View;

class EmailTemplateService
{
    /**
     * Reemplaza los tokens de subject/html_body de una plantilla usando los
     * datos del destinatario (y, opcionalmente, del deal/quote asociado).
     *
     * $recipient es nullable para soportar cotizaciones de invitado (sin
     * Customer registrado, solo guest_email/guest_name) -- en ese caso se
     * usan $guestName/$guestEmail como fallback para {{contact.name}} y
     * {{contact.email}}.
     *
     * IMPORTANTE: este método NO resuelve {{unsubscribe_url}} y lo deja tal
     * cual en el html retornado. Esa responsabilidad es de EmailCampaignService,
     * que crea el EmailSend correspondiente y solo entonces conoce su
     * tracking_token real; EmailCampaignService es también quien inyecta el
     * pixel de tracking en el html, después de crear el EmailSend. Este
     * render() no crea el EmailSend y no tiene forma de conocer ese token.
     */
    public function render(
        EmailTemplate $template,
        ?Customer $recipient,
        ?Deal $deal = null,
        ?Quote $quote = null,
        ?string $guestName = null,
        ?string $guestEmail = null,
        ?Cart $cart = null
    ): array {
        $vars = [];
        $data = [];

        // {{quote.*}} y los bloques de la cotización solo se resuelven si hay una quote.
        if ($quote !== null) {
            $vars = Renderer::quoteVars($quote);
        }
        $vars['contact.name'] = $recipient !== null ? trim("{$recipient->first_name} {$recipient->last_name}") : (string) $guestName;
        $vars['contact.email'] = $recipient?->email ?? (string) $guestEmail;
        $vars['contact.company'] = (string) ($recipient?->company ?? ($vars['contact.company'] ?? ''));
        if ($quote !== null && str_contains((string) $template->html_body, '{{block.')) {
            $data = Renderer::quoteData($quote, $vars);
        }

        // {{deal.amount}} y {{deal.name}} solo se resuelven si hay un deal; si no, se quedan tal cual.
        if ($deal !== null) {
            $vars['deal.amount'] = number_format((float) $deal->amount, 2);
            $vars['deal.name']   = (string) $deal->name;
        }

        // {{cart.*}} solo se resuelven si hay un carrito (recordatorio de carrito abandonado).
        // {{cart.items_table}} es HTML ya armado, no un texto.
        if ($cart !== null) {
            $vars['cart.total'] = '$' . number_format($cart->total(), 2);
            // Link real de recuperación (App\Services\CartRecoveryService): quien lo abra hereda estos productos en su
            // carrito actual, sin necesitar cuenta ni la sesión original en la que se abandonó.
            $vars['cart.recovery_url'] = route('cart.recover', $cart->recovery_token);
            $data['cart.items_table'] = $this->renderCartItemsTable($cart);
        }

        return [
            'subject' => Renderer::text((string) $template->subject, $vars),
            'html'    => Renderer::fill((string) $template->html_body, $vars, $data),
        ];
    }

    /**
     * Tabla HTML (con tablas anidadas, sin CSS externo) de las líneas de un
     * Cart: imagen, nombre, precio unitario, importe de línea, más una fila
     * de total final -- pensada para incrustarse dentro de un email ya
     * compatible con Outlook/Gmail (mismo criterio que las plantillas del
     * armador de bloques, que también usan tablas anidadas con estilos
     * inline en vez de CSS de clase).
     */
    private function renderCartItemsTable(Cart $cart): string
    {
        $cart->loadMissing('items.product');

        return View::make('emails.partials.cart-items-table', ['cart' => $cart])->render();
    }
}
