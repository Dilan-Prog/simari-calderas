<?php

namespace App\Services;

use App\Mail\StaffNewOrderMail;
use App\Mail\StoreOrderMail;
use App\Models\Delivery;
use App\Models\EmailTemplate;
use App\Models\PaymentMethod;
use App\Models\Setting;
use App\Models\Shipment;
use App\Models\StoreOrder;
use App\Models\StoreOrderEmail;
use App\Models\StoreOrderItem;
use App\Support\EmailTemplates\Blocks;
use App\Support\EmailTemplates\Renderer;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Correos automáticos de los pedidos de la tienda (Ecommerce > Correos de pedidos).
 *
 * Cuándo salen (los dispara StoreOrderEmailObserver, siempre después del commit):
 *  - created_offline: al crear el pedido con un método que no se cobra en línea (transferencia,
 *    referencia, crédito...). Los pedidos de Mercado Pago no mandan este: avisan al confirmarse el pago.
 *  - paid / shipped / delivered / cancelled: cuando el estatus del pedido cambia a ese valor.
 *
 * Los correos al cliente vienen ACTIVOS por defecto; se apagan con "Enviar correos de pedidos" en el panel.
 * Además sale un aviso interno de pedido nuevo al equipo (staff_new_order, por defecto a
 * administracion@equitermindustries.com.mx), con su propio interruptor y destino en el panel; para los
 * pedidos de Mercado Pago avisa al confirmarse el pago (no al crearlos, para no avisar de pagos abandonados).
 * Cada evento sale una sola vez por pedido (un registro `sent` en store_order_emails); reenviar es manual.
 * Un fallo de correo nunca debe romper el checkout ni el cambio de estatus: se registra y se sigue.
 *
 * Remitente: el mismo de la bandeja de leads (Integraciones > Buzón de la bandeja) si está
 * configurado, para que las respuestas del cliente lleguen ahí; si no, el remitente general.
 */
class StoreOrderMailService
{
    public const EVENTS = ['created_offline', 'paid', 'shipped', 'delivered', 'cancelled'];

    /** Aviso interno al equipo; no está en EVENTS porque no se redacta en el panel. */
    public const STAFF_EVENT = 'staff_new_order';

    private const STATUS_EVENTS = [
        'pagado'    => 'paid',
        'enviado'   => 'shipped',
        'entregado' => 'delivered',
        'cancelado' => 'cancelled',
    ];

    private const VIGENCIAS = ['24h' => '24 horas', '48h' => '48 horas', '72h' => '72 horas', '7dias' => '7 días'];

    public function __construct(private LeadMailService $mail)
    {
    }

    // ── Configuración ────────────────────────────────────────────────────

    public function enabled(): bool
    {
        return (bool) Setting::get('order_emails.enabled', true);
    }

    public function staffEnabled(): bool
    {
        return (bool) Setting::get('order_emails.staff_enabled', (bool) config('order_emails.staff.enabled', true));
    }

    /** Destinos del aviso interno tal como se capturaron (el panel los muestra así). */
    public function staffTo(): string
    {
        return trim((string) (Setting::get('order_emails.staff_to') ?: config('order_emails.staff.email', '')));
    }

    /** @return array<int,string> correos válidos y sin repetir; los inválidos se ignoran */
    public function staffRecipients(): array
    {
        $out = [];
        foreach (preg_split('/[,;\s]+/', $this->staffTo()) ?: [] as $item) {
            $item = strtolower(trim($item));
            if ($item !== '' && filter_var($item, FILTER_VALIDATE_EMAIL) && ! in_array($item, $out, true)) {
                $out[] = $item;
            }
        }

        return $out;
    }

    /** @return array<string,array<string,string>> catálogo de plantillas (config/order_emails.php) */
    public function templates(): array
    {
        return (array) config('order_emails.templates', []);
    }

    /** Plantilla con la que sale un correo: la que eligió el admin, o la clásica si no hay o ya no existe. */
    public function templateKey(string $event, ?string $override = null): string
    {
        $templates = $this->templates();
        $default = (string) config('order_emails.default_template', 'clasica');

        foreach ([$override, Setting::get("order_emails.$event.template")] as $candidate) {
            if (is_string($candidate) && $candidate !== '' && isset($templates[$candidate])) {
                return $candidate;
            }
        }

        return isset($templates[$default]) ? $default : (string) array_key_first($templates);
    }

    /**
     * Plantilla de «Plantillas de correo» elegida para este correo («tpl:ID»), o null si sale con uno de los diseños de
     * siempre. Si la borraron o la desactivaron, el correo vuelve solo a su diseño: ninguno deja de enviarse.
     */
    public function customTemplate(string $event, ?string $override = null): ?EmailTemplate
    {
        $key = $override ?? (string) Setting::get("order_emails.$event.template");

        return preg_match('/^tpl:(\d+)$/', $key, $m) ? EmailTemplate::available('pedido')->find((int) $m[1]) : null;
    }

    /** Diseños de siempre más las plantillas activas para pedidos: clave => nombre. */
    public function templateOptions(): array
    {
        return array_map(fn ($t) => $t['name'], $this->templates())
            + EmailTemplate::available('pedido')->get(['id', 'name'])->mapWithKeys(fn ($t) => ['tpl:' . $t->id => $t->name])->all();
    }

    /** Asunto, título y mensaje tal como vienen en la plantilla; null = la plantilla no tiene ese bloque. */
    public function templateTexts(EmailTemplate $t): array
    {
        $blocks = (array) $t->blocks_json;

        return ['subject' => (string) $t->subject, 'heading' => Blocks::firstText($blocks, 'titulo'), 'intro' => Blocks::firstText($blocks, 'texto')];
    }

    /** Textos con los que sale un correo que usa plantilla: los de la plantilla y, encima, lo que se cambió solo aquí. */
    public function customTexts(string $event, EmailTemplate $t): array
    {
        $out = $this->templateTexts($t);
        foreach ($out as $k => $v) {
            $own = (string) Setting::get("order_emails.$event.tpl_$k");
            $out[$k] = $v !== null && $own !== '' ? $own : $v;
        }

        return $out;
    }

    /** @return array{enabled:bool,template:string,subject:string,heading:string,intro:string} */
    public function eventSettings(string $event): array
    {
        $defaults = (array) config("order_emails.events.$event", []);

        if ($custom = $this->customTemplate($event)) {
            return ['enabled' => (bool) Setting::get("order_emails.$event.enabled", true), 'template' => 'tpl:' . $custom->id]
                + array_map('strval', $this->customTexts($event, $custom));
        }

        return [
            'enabled' => (bool) Setting::get("order_emails.$event.enabled", true),
            'template' => $this->templateKey($event),
            'subject' => (string) (Setting::get("order_emails.$event.subject") ?: ($defaults['subject'] ?? '')),
            'heading' => (string) (Setting::get("order_emails.$event.heading") ?: ($defaults['heading'] ?? '')),
            'intro'   => (string) (Setting::get("order_emails.$event.intro") ?: ($defaults['intro'] ?? '')),
        ];
    }

    /** Guarda un ajuste order_emails.* (grupo «integraciones»: no se lista en Configuración del Sitio). */
    public function saveSetting(string $key, mixed $value, string $type = 'string', ?int $userId = null): void
    {
        Setting::updateOrCreate(['key' => 'order_emails.' . $key], [
            'value'              => is_bool($value) ? ($value ? '1' : '0') : $value,
            'type'               => $type,
            'group_name'         => 'integraciones',
            'updated_by_user_id' => $userId,
        ]);
    }

    public function footer(): string
    {
        return trim((string) Setting::get('order_emails.footer', ''));
    }

    public function copyTo(): string
    {
        return trim((string) Setting::get('order_emails.copy_to', ''));
    }

    // ── Disparadores ─────────────────────────────────────────────────────

    public function handleCreated(StoreOrder $order): void
    {
        // El aviso al equipo no depende del interruptor de los correos al cliente.
        if (! $this->paidOnline($order)) {
            $this->dispatchStaff($order);
        }

        if (! $this->enabled() || $this->paidOnline($order)) {
            return;
        }

        $this->dispatch($order, 'created_offline');
    }

    public function handleStatusChanged(StoreOrder $order): void
    {
        if ($order->status === 'pagado' && $this->paidOnline($order)) {
            $this->dispatchStaff($order);
        }

        $event = self::STATUS_EVENTS[$order->status] ?? null;
        if ($event === null || ! $this->enabled()) {
            return;
        }

        $this->dispatch($order, $event);
    }

    /** Pedido que se cobra en línea con Mercado Pago: se avisa cuando el pago se aprueba, no al crearlo. */
    private function paidOnline(StoreOrder $order): bool
    {
        $method = $order->paymentMethod;

        return $method !== null
            && in_array($method->type, ['pasarela', 'digital'], true)
            && ($method->details['processor'] ?? null) === 'mercadopago';
    }

    private function dispatch(StoreOrder $order, string $event): ?StoreOrderEmail
    {
        if (! $this->eventSettings($event)['enabled']) {
            return null;
        }

        $already = StoreOrderEmail::where('store_order_id', $order->id)
            ->where('event', $event)
            ->where('status', StoreOrderEmail::STATUS_SENT)
            ->exists();
        if ($already) {
            return null;
        }

        return $this->send($order, $event);
    }

    private function dispatchStaff(StoreOrder $order): void
    {
        if (! $this->staffEnabled()) {
            return;
        }

        $already = StoreOrderEmail::where('store_order_id', $order->id)
            ->where('event', self::STAFF_EVENT)
            ->where('status', StoreOrderEmail::STATUS_SENT)
            ->exists();
        if (! $already) {
            $this->sendStaff($order);
        }
    }

    // ── Envío ────────────────────────────────────────────────────────────

    /** Aviso interno de pedido nuevo al equipo. Registra el resultado y nunca lanza. */
    public function sendStaff(StoreOrder $order, ?int $userId = null): StoreOrderEmail
    {
        $recipients = $this->staffRecipients();

        $log = new StoreOrderEmail([
            'store_order_id'  => $order->id,
            'event'           => self::STAFF_EVENT,
            'to_email'        => $recipients ? Str::limit(implode(', ', $recipients), 185, '') : null,
            'sent_by_user_id' => $userId,
        ]);

        try {
            if ($recipients === []) {
                $log->status = StoreOrderEmail::STATUS_SKIPPED;
                $log->error = 'No hay un correo válido de destino para el aviso interno.';
            } else {
                $log->subject = $this->deliverStaff($order, $recipients);
                $log->status = StoreOrderEmail::STATUS_SENT;
                $log->sent_at = now();
            }
        } catch (\Throwable $e) {
            report($e);
            $log->status = StoreOrderEmail::STATUS_FAILED;
            $log->error = Str::limit(trim((string) $e->getMessage()), 300);
        }

        $log->save();

        return $log;
    }

    /**
     * @param  array<int,string>  $recipients
     * @return string asunto con el que salió
     */
    private function deliverStaff(StoreOrder $order, array $recipients, string $subjectPrefix = ''): string
    {
        if ($problem = $this->mail->smtpProblem()) {
            throw new RuntimeException($problem);
        }

        $sender = $this->mail->sender();
        $data = $this->staffViewData($order);
        $data['subject'] = $subjectPrefix . $data['subject'];

        $replyTo = strtolower(trim((string) $order->contact_email));
        $mailable = new StaffNewOrderMail(
            $sender['address'],
            $sender['name'],
            $data['subject'],
            $data,
            filter_var($replyTo, FILTER_VALIDATE_EMAIL) ? $replyTo : null, // el equipo responde directo al cliente
            (string) $order->contact_name,
        );

        $pending = $sender['mailbox'] ? $this->mail->inboxMailer($sender['mailbox'])->to($recipients) : Mail::to($recipients);
        $pending->send($mailable);

        return $data['subject'];
    }

    /** @return array<string,mixed> lo que consume la vista emails.store-order-staff */
    public function staffViewData(StoreOrder $order): array
    {
        $order->loadMissing(['items', 'paymentMethod']);
        $currency = $order->currency ?: 'MXN';
        $paid = $order->status === 'pagado';

        return [
            'subject'        => 'Nuevo pedido ' . $order->order_number . ' · ' . $order->contact_name . ' · ' . $this->money($order->total) . ' ' . $currency,
            'heading'        => 'Entró un pedido nuevo en la tienda',
            'order_number'   => (string) $order->order_number,
            'order_date'     => $order->created_at?->locale('es')->isoFormat('D MMM YYYY, HH:mm'),
            'status_label'   => $paid ? 'Pagado en línea' : 'Pago pendiente',
            'payment_method' => (string) ($order->paymentMethod?->name ?? 'No especificado'),
            'customer'       => [
                'name'  => (string) $order->contact_name,
                'email' => (string) $order->contact_email,
                'phone' => (string) $order->contact_phone,
            ],
            'items'          => $order->items->map(fn (StoreOrderItem $i) => [
                'name'     => (string) $i->product_name,
                'sku'      => (string) $i->product_sku,
                'quantity' => (int) $i->quantity,
                'total'    => $this->money($i->line_total),
            ])->values()->all(),
            'subtotal'       => $this->money($order->subtotal),
            'tax'            => $this->money($order->tax_total),
            'shipping'       => (float) $order->shipping_total > 0
                ? $this->money($order->shipping_total) . ($order->shipping_pending_quote ? ' + por cotizar' : '')
                : ($order->shipping_pending_quote ? 'Por cotizar' : 'Gratis'),
            'total'          => $this->money($order->total) . ' ' . $currency,
            'ship_to_lines'  => array_values(array_filter([
                trim($order->shipping_address_line1 . ($order->shipping_address_line2 ? ', ' . $order->shipping_address_line2 : '')),
                trim($order->shipping_city . ', ' . $order->shipping_state . ($order->shipping_postal_code ? ', C.P. ' . $order->shipping_postal_code : ''), ', '),
                $order->shipping_reference ? 'Referencias: ' . $order->shipping_reference : null,
            ])),
            'admin_url'      => $order->exists ? route('admin.orders.show', $order) : null,
        ];
    }

    /** Envía y registra el resultado (enviado, fallido u omitido). Nunca lanza. */
    public function send(StoreOrder $order, string $event, ?int $userId = null): StoreOrderEmail
    {
        if ($event === self::STAFF_EVENT) {
            return $this->sendStaff($order, $userId);
        }

        $to = strtolower(trim((string) $order->contact_email));

        $log = new StoreOrderEmail([
            'store_order_id'  => $order->id,
            'event'           => $event,
            'to_email'        => $to !== '' ? $to : null,
            'sent_by_user_id' => $userId,
        ]);

        try {
            if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
                $log->status = StoreOrderEmail::STATUS_SKIPPED;
                $log->error = 'El pedido no tiene un correo válido.';
            } else {
                $log->subject = $this->deliver($order, $event, $to);
                $log->status = StoreOrderEmail::STATUS_SENT;
                $log->sent_at = now();
            }
        } catch (\Throwable $e) {
            report($e);
            $log->status = StoreOrderEmail::STATUS_FAILED;
            $log->error = Str::limit(trim((string) $e->getMessage()), 300);
        }

        $log->save();

        return $log;
    }

    /**
     * Correo de prueba con un pedido de ejemplo (nunca datos de un cliente real). No se registra.
     *
     * @throws RuntimeException con mensaje en español si no se puede enviar
     */
    public function sendSample(string $event, string $to): void
    {
        if ($event === self::STAFF_EVENT) {
            $this->deliverStaff($this->sampleOrder(), [$to], '[PRUEBA] ');

            return;
        }

        $this->deliver($this->sampleOrder($event), $event, $to, '[PRUEBA] ');
    }

    /**
     * @throws RuntimeException
     * @return string asunto con el que salió
     */
    private function deliver(StoreOrder $order, string $event, string $to, string $subjectPrefix = ''): string
    {
        if ($problem = $this->mail->smtpProblem()) {
            throw new RuntimeException($problem);
        }

        $sender = $this->mail->sender();
        $data = $this->viewData($order, $event);
        $subject = $subjectPrefix . $data['subject'];

        $mailable = new StoreOrderMail($sender['address'], $sender['name'], $subject, $data);

        $pending = $sender['mailbox'] ? $this->mail->inboxMailer($sender['mailbox'])->to($to) : Mail::to($to);
        if ($bcc = $this->copyRecipients($to)) {
            $pending->bcc($bcc);
        }
        $pending->send($mailable);

        return $subject;
    }

    /** @return array<int,string> */
    private function copyRecipients(string $to): array
    {
        try {
            return $this->mail->parseCc($this->copyTo(), $to);
        } catch (RuntimeException) {
            return []; // un correo de copia mal capturado no debe impedir el aviso al cliente
        }
    }

    // ── Contenido ────────────────────────────────────────────────────────

    /** @return array<string,mixed> lo que consumen la vista emails.store-order y StoreOrderMail */
    public function viewData(StoreOrder $order, string $event, ?string $template = null, array $draft = []): array
    {
        if ($order->exists) {
            $order->loadMissing(['items', 'paymentMethod', 'shipment.carrier']);
        }

        $custom = $this->customTemplate($event, $template);
        if ($template !== null && ! $custom) {
            $settings = $draft + $this->designTexts($event);
        } elseif ($template !== null) {
            $settings = $draft + array_map('strval', $this->templateTexts($custom));
        } else {
            $settings = $draft + $this->eventSettings($event); // $draft = textos sin guardar (vista previa)
        }
        $shipment = $order->shipment;
        $tracking = $event === 'shipped' ? $this->tracking($shipment) : null;

        $tokens = [
            '{{order_number}}'    => (string) $order->order_number,
            '{{customer_name}}'   => (string) $order->contact_name,
            '{{total}}'           => $this->money($order->total) . ' ' . ($order->currency ?: 'MXN'),
            '{{payment_method}}'  => (string) ($order->paymentMethod?->name ?? ''),
            '{{carrier}}'         => (string) ($shipment?->carrier?->name ?? ''),
            '{{tracking_number}}' => (string) ($shipment?->guia ?? ''),
        ];

        $raw = $settings;

        // Los mismos datos con los códigos de «Plantillas de correo»: sirven en cualquier texto.
        $url = $this->tracking($shipment)['url'] ?? '';
        $vars = [
            'contact.name' => $tokens['{{customer_name}}'], 'contact.email' => (string) $order->contact_email,
            'contact.company' => (string) ($order->exists ? $order->customer?->company : ''),
            'order.number' => $tokens['{{order_number}}'], 'order.total' => $tokens['{{total}}'], 'order.payment_method' => $tokens['{{payment_method}}'],
            'order.carrier' => $tokens['{{carrier}}'], 'order.tracking' => $tokens['{{tracking_number}}'], 'order.url' => $url,
        ];
        $settings = array_map(fn ($t) => is_string($t) ? strtr($t, $tokens) : $t, array_intersect_key($settings, ['subject' => 1, 'heading' => 1, 'intro' => 1]));
        $settings = array_map(fn ($t) => Renderer::text($t, $vars), $settings) + ['intro' => ''];

        $introText = $settings['intro'];
        [$paymentTitle, $paymentRows, $paymentNote] = $event === 'created_offline'
            ? $this->paymentInstructions($order)
            : [null, [], null];

        $currency = $order->currency ?: 'MXN';
        $templateKey = $this->templateKey($event, $template);

        $data = [
            'template'       => $templateKey,
            'theme'          => $this->templates()[$templateKey] ?? [],
            'subject'        => $settings['subject'],
            'heading'        => $settings['heading'],
            'intro_text'     => $introText,
            'intro_html'     => nl2br(e($introText), false),
            'company'        => 'Equiterm Industries',
            'order_number'   => (string) $order->order_number,
            'order_date'     => $order->created_at?->locale('es')->isoFormat('D MMM YYYY'),
            'items'          => $order->items->map(fn (StoreOrderItem $i) => [
                'name'     => (string) $i->product_name,
                'quantity' => (int) $i->quantity,
                'total'    => $this->money($i->line_total),
            ])->values()->all(),
            'subtotal'       => $this->money($order->subtotal),
            'tax'            => $this->money($order->tax_total),
            'shipping'       => (float) $order->shipping_total > 0
                ? $this->money($order->shipping_total) . ($order->shipping_pending_quote ? ' + por cotizar' : '')
                : ($order->shipping_pending_quote ? 'Por cotizar (te contactaremos con el costo)' : 'Gratis'),
            'total'          => $this->money($order->total) . ' ' . $currency,
            'payment_method' => (string) ($order->paymentMethod?->name ?? 'No especificado'),
            'payment_title'  => $paymentTitle,
            'payment_rows'   => $paymentRows,
            'payment_note'   => $paymentNote,
            'tracking'       => $tracking,
            'ship_to_name'   => (string) $order->contact_name,
            'ship_to_lines'  => [
                trim($order->shipping_address_line1 . ($order->shipping_address_line2 ? ', ' . $order->shipping_address_line2 : '')),
                trim($order->shipping_city . ', ' . $order->shipping_state . ($order->shipping_postal_code ? ', C.P. ' . $order->shipping_postal_code : ''), ', '),
                $order->shipping_reference ? 'Referencias: ' . $order->shipping_reference : null,
            ],
            'footer'         => $this->footer(),
        ];

        if ($custom) {
            $data['custom_html'] = $this->customHtml($custom, $data, $vars, $order, $raw);
        }

        return $data;
    }

    /** HTML del correo a partir de viewData(): el de la plantilla elegida o el del diseño de siempre. */
    public function html(array $data): string
    {
        return $data['custom_html'] ?? view('emails.store-order', $data)->render();
    }

    /** Textos guardados para los diseños de siempre, aunque hoy el correo salga con una plantilla. */
    public function designTexts(string $event): array
    {
        $out = [];
        foreach (['subject', 'heading', 'intro'] as $k) {
            $out[$k] = (string) (Setting::get("order_emails.$event.$k") ?: config("order_emails.events.$event.$k", ''));
        }

        return $out;
    }

    /** HTML de una plantilla con los datos del pedido; $raw = textos antes de llenarlos, para saber cuáles se cambiaron aquí. */
    private function customHtml(EmailTemplate $t, array $data, array $vars, StoreOrder $order, array $raw): string
    {
        $html = (string) $t->html_body;
        if ($blocks = (array) $t->blocks_json) {
            foreach (['heading' => 'titulo', 'intro' => 'texto'] as $k => $tipo) {
                if ((string) ($raw[$k] ?? '') !== (string) Blocks::firstText($blocks, $tipo)) {
                    $blocks = Blocks::withText($blocks, $tipo, '{{own.' . $k . '}}');
                }
            }
            $html = Blocks::html($blocks, 'pedido');
        }
        $pay = [];
        foreach ($data['payment_rows'] as $l => $v) {
            $pay[] = [$l, (string) $v];
        }
        if ($data['payment_note']) {
            $pay[] = ['Nota', (string) $data['payment_note']];
        }
        $track = $this->tracking($order->shipment) ?? [];
        $lines = array_values(array_filter($data['ship_to_lines']));
        $items = array_map(fn ($i) => [$i['quantity'] . ' × ' . $i['name'], $i['total']], $data['items']);

        return Renderer::fill($html, $vars, [
            'own.heading' => nl2br(e($data['heading']), false),
            'own.intro' => $data['intro_html'],
            'block.order_payment' => Blocks::rows($pay),
            'block.order_items' => Blocks::rows([...$items, ['Subtotal', $data['subtotal']], ['IVA', $data['tax']], ['Envío', $data['shipping']], ['Total', $data['total'], true]]),
            'block.order_tracking' => Blocks::rows(array_values(array_filter([
                empty($track['carrier']) ? null : ['Paquetería', $track['carrier']],
                empty($track['guia']) ? null : ['Guía', $track['guia'], true],
                empty($track['eta']) ? null : ['Entrega estimada', $track['eta']],
            ]))),
            'block.order_address' => $lines ? Blocks::rows([[$data['ship_to_name'], implode("\n", $lines)]]) : '',
        ]);
    }

    /** @return array{0:?string,1:array<string,string>,2:?string} título, filas y nota del bloque de pago */
    private function paymentInstructions(StoreOrder $order): array
    {
        $method = $order->paymentMethod;
        if ($method === null) {
            return [null, [], null];
        }

        $details = (array) ($method->details ?? []);
        $amount = $this->money($order->total) . ' ' . ($order->currency ?: 'MXN');
        $rows = [];
        $note = $method->description ?: null;

        switch ($method->type) {
            case 'transferencia':
                $rows = array_filter([
                    'Banco'        => $method->bank_name,
                    'Beneficiario' => $method->beneficiary_name,
                    'CLABE'        => $method->clabe,
                    'Cuenta'       => $method->account_number,
                    'Moneda'       => $details['moneda'] ?? null,
                    'SWIFT/ABA'    => $details['swift_aba'] ?? null,
                ], fn ($v) => filled($v));
                $rows['Referencia'] = (string) $order->order_number;
                $rows['Importe'] = $amount;
                $note = trim(($note ? $note . "\n" : '') . 'Cuando pagues, responde a este correo con tu comprobante para confirmar tu pedido.');

                return ['Datos para tu transferencia', $rows, $note];

            case 'referencia':
                $rows = array_filter([
                    'Convenio' => $details['convenio'] ?? null,
                    'Vigencia' => self::VIGENCIAS[$details['vigencia'] ?? ''] ?? null,
                ], fn ($v) => filled($v));
                $rows['Referencia'] = (string) $order->order_number;
                $rows['Importe'] = $amount;
                $note = trim(($details['instrucciones'] ?? '') . ($note ? "\n" . $note : '')) ?: null;

                return ['Datos para tu pago', $rows, $note];

            case 'credito':
                if (! empty($details['plazo_credito'])) {
                    $rows['Plazo de crédito'] = $details['plazo_credito'] . ' días';
                }
                if (! empty($details['requiere_aprobacion'])) {
                    $note = trim(($note ? $note . "\n" : '') . 'Tu pedido está sujeto a la aprobación de tu línea de crédito; te confirmaremos a la brevedad.');
                }

                return $rows || $note ? ['Pago a crédito', $rows, $note] : [null, [], null];

            default:
                return $note ? ['Forma de pago: ' . $method->name, [], $note] : [null, [], null];
        }
    }

    /** @return array{carrier:?string,guia:?string,eta:?string,url:?string}|null */
    private function tracking(?Shipment $shipment): ?array
    {
        if ($shipment === null) {
            return null;
        }

        $guia = trim((string) $shipment->guia);
        $template = (string) $shipment->carrier?->tracking_url_template;

        $url = null;
        if ($guia !== '' && preg_match('#^https?://#i', $template)) {
            $clean = rawurlencode(str_replace(' ', '', $guia));
            $url = str_contains($template, '{guia}') ? str_replace('{guia}', $clean, $template) : $template . $clean;
        }

        $data = [
            'carrier' => $shipment->carrier?->name,
            'guia'    => $guia !== '' ? $guia : null,
            'eta'     => $shipment->eta?->locale('es')->isoFormat('D MMM YYYY'),
            'url'     => $url,
        ];

        return array_filter($data) ? $data : null;
    }

    private function money(mixed $amount): string
    {
        return '$' . number_format((float) $amount, 2);
    }

    // ── Pedido de ejemplo (vista previa y correo de prueba) ──────────────

    public function sampleOrder(string $event = 'created_offline'): StoreOrder
    {
        $method = PaymentMethod::where('is_active', true)->orderBy('sort_order')->first()
            ?? new PaymentMethod([
                'type' => 'transferencia', 'name' => 'Transferencia bancaria', 'bank_name' => 'Banco de ejemplo',
                'beneficiary_name' => 'Equiterm Industries', 'clabe' => '000000000000000000',
            ]);

        $order = new StoreOrder();
        $order->forceFill([
            'order_number'           => 'PW-EJEMPLO-0001',
            'contact_name'           => 'Cliente de ejemplo',
            'contact_email'          => 'cliente@ejemplo.com',
            'shipping_address_line1' => 'Calle Ejemplo 123',
            'shipping_address_line2' => 'Col. Centro',
            'shipping_city'          => 'Aguascalientes',
            'shipping_state'         => 'Aguascalientes',
            'shipping_postal_code'   => '20000',
            'subtotal'               => 1000,
            'shipping_total'         => 0,
            'tax_total'              => 160,
            'total'                  => 1160,
            'currency'               => 'MXN',
            'status'                 => 'pendiente_pago',
        ]);
        $order->created_at = now();

        $item = new StoreOrderItem();
        $item->forceFill(['product_name' => 'Producto de ejemplo', 'product_sku' => 'EJ-001', 'quantity' => 1, 'unit_price' => 1000, 'line_total' => 1000]);

        $order->setRelation('items', collect([$item]));
        $order->setRelation('paymentMethod', $method);

        $shipment = null;
        if ($event === 'shipped') {
            $shipment = new Shipment();
            $shipment->forceFill(['guia' => '1234567890', 'eta' => now()->addDays(3)]);
            $carrier = new Delivery();
            $carrier->forceFill(['name' => 'Paquetería de ejemplo', 'tracking_url_template' => 'https://rastreo.ejemplo.com/?guia=']);
            $shipment->setRelation('carrier', $carrier);
        }
        $order->setRelation('shipment', $shipment);

        return $order;
    }
}
