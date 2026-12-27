<?php

namespace App\Http\Controllers\Backend\OrderEmailsV2;

use App\Models\StoreOrderEmail;
use App\Services\StoreOrderMailService;
use App\Support\SapDate;

/**
 * Correos de pedidos v2 — los seis correos automáticos de la tienda (Ecommerce-orders--order-emails.dc.html): cinco al
 * cliente (StoreOrderMailService::EVENTS) y el aviso interno. Son fijos: no se crean ni se eliminan. El id de cada uno
 * es su posición en IDS (para URL y hoja); la clave real es el evento.
 */
class EventCatalog
{
    public const IDS = [1 => 'created_offline', 2 => 'paid', 3 => 'shipped', 4 => 'delivered', 5 => 'cancelled', 6 => StoreOrderMailService::STAFF_EVENT];

    public function __construct(private StoreOrderMailService $mail)
    {
    }

    public static function key(int $id): string
    {
        abort_unless(isset(self::IDS[$id]), 404);

        return self::IDS[$id];
    }

    public static function isStaff(string $event): bool
    {
        return $event === StoreOrderMailService::STAFF_EVENT;
    }

    /** @return array{id:int,key:string,staff:bool,label:string,when:string,enabled:bool,subject:string,heading:string,intro:string,template:?string,template_name:string} */
    public function find(string $event): array
    {
        $id = (int) array_search($event, self::IDS, true);
        if (self::isStaff($event)) {
            return ['id' => $id, 'key' => $event, 'staff' => true, 'label' => 'Aviso interno de pedido nuevo',
                'when' => 'Al entrar un pedido nuevo. Si se paga en línea con Mercado Pago, sale cuando el pago se aprueba.',
                'enabled' => $this->mail->staffEnabled(), 'subject' => 'Nuevo pedido {{order_number}} · {{customer_name}} · {{total}}',
                'heading' => '', 'intro' => '', 'template' => null, 'template_name' => 'Interna (fija)'];
        }
        $s = $this->mail->eventSettings($event);

        return ['id' => $id, 'key' => $event, 'staff' => false, 'label' => (string) config("order_emails.events.$event.label"),
            'when' => (string) config("order_emails.events.$event.when"), 'template_name' => $this->mail->templates()[$s['template']]['name'] ?? $s['template']] + $s;
    }

    /** Sale de verdad: el evento encendido y, para los del cliente, también el interruptor general. */
    public function live(array $e): bool
    {
        return $e['enabled'] && ($e['staff'] || $this->mail->enabled());
    }

    /** [texto, tono] del estado. */
    public function state(array $e): array
    {
        return $this->live($e) ? ['Encendido', 'ok'] : ($e['enabled'] ? ['Pausado', 'warn'] : ['Apagado', 'neu']);
    }

    /** evento => [enviados, fallidos, último envío]. */
    public static function counts(): array
    {
        return StoreOrderEmail::selectRaw("event, sum(status = 'sent') as ok, sum(status = 'failed') as bad, max(sent_at) as last")
            ->groupBy('event')->get()->mapWithKeys(fn ($r) => [$r->event => [(int) $r->ok, (int) $r->bad, $r->last]])->all();
    }

    public function rows(bool $canEdit): array
    {
        $counts = self::counts();

        return array_map(function ($event) use ($counts, $canEdit) {
            $e = $this->find($event);
            [$ok, $bad, $last] = $counts[$event] ?? [0, 0, null];
            [$label, $tone] = $this->state($e);
            $show = route('admin.order-emails-v2.show', $e['id']);
            $menu = [['id' => 'view', 'label' => 'Ver', 'url' => $show]];
            if ($canEdit) {
                $menu[] = ['id' => 'edit', 'label' => 'Editar', 'url' => $show . '/editar'];
                $menu[] = ['id' => 'toggle', 'label' => $e['enabled'] ? 'Apagar' : 'Encender', 'action' => 'post',
                    'post' => route('admin.order-emails-v2.bulk'), 'body' => ['action' => $e['enabled'] ? 'disable' : 'enable', 'ids' => [$e['id']]]];
            }
            $menu[] = ['id' => '-'];
            $menu[] = ['id' => 'preview', 'label' => 'Vista previa', 'url' => route('admin.order-emails-v2.preview', $e['id']), 'blank' => true];
            if ($canEdit) {
                $menu[] = ['id' => 'test', 'label' => 'Enviar prueba', 'url' => $show . '?tab=prueba'];
            }
            $menu[] = ['id' => 'log', 'label' => 'Ver registro de envíos', 'url' => $show . '?tab=registro'];

            return [
                'id' => $e['id'], 'name' => $e['label'], 'event' => $e['label'], 'key' => $event,
                'to' => $e['staff'] ? 'equipo' : 'cliente', 'to_label' => $e['staff'] ? 'Equipo' : 'Cliente', 'to_tone' => $e['staff'] ? 'warn' : 'info',
                'subject' => $e['subject'], 'template' => $e['template_name'], 'sent' => $ok, 'failed' => $bad, 'last' => SapDate::dt($last, '—'),
                'state' => $tone === 'ok' ? 'on' : ($tone === 'warn' ? 'paused' : 'off'), 'state_label' => $label, 'state_tone' => $tone,
                'url' => $show, 'menu' => $menu, '_last' => (string) $last, '_search' => implode(' ', [$e['label'], $e['subject'], $event]),
            ];
        }, array_values(self::IDS));
    }
}
