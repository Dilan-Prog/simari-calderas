<?php

namespace App\Services\Mail;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\LeadInboundEmail;
use App\Models\LeadOutboundEmail;
use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailThread;
use App\Models\User;
use App\Services\LeadService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * «Crear lead» desde Gestión de correos: crea (o reutiliza) el lead del contacto
 * externo de la conversación con origen «correo» —así aparece en Inbox de
 * correo— y copia los mensajes del hilo a su historial (recibidos y enviados),
 * sin duplicar los que N8N ya había registrado (mismo Message-ID).
 */
class ThreadToLeadService
{
    public function __construct(private LeadService $leads)
    {
    }

    /** @return array{0: Lead, 1: int} lead y cantidad de correos copiados */
    public function convert(EmailThread $thread, ?User $user = null, ?string $email = null, ?string $name = null): array
    {
        $thread->loadMissing('account', 'customer');
        $accountEmail = strtolower((string) $thread->account?->email);
        $messages = $thread->messages()->where('is_deleted', false)->where('is_draft', false)->get();

        // Contacto externo: el indicado, o el primer remitente externo, o el primer destinatario externo.
        $email = strtolower(trim((string) $email));
        if ($email === '') {
            foreach ($messages as $m) {
                $candidates = $m->direction === 'in' ? [['email' => $m->from_email, 'name' => $m->from_name]] : (array) $m->to;
                foreach ($candidates as $c) {
                    $e = strtolower(trim((string) ($c['email'] ?? '')));
                    if ($e !== '' && $e !== $accountEmail) {
                        $email = $e;
                        $name ??= $c['name'] ?? null;
                        break 2;
                    }
                }
            }
        }
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('No se encontró el correo del contacto en esta conversación.');
        }

        $customer = $thread->customer ?: Customer::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        $first = $messages->sortBy('sent_at')->first();
        $last = $messages->sortBy('sent_at')->last();

        return DB::transaction(function () use ($thread, $user, $email, $name, $customer, $messages, $first, $last) {
            $lead = $this->leads->capture([
                'name'        => $name && ! str_contains($name, '@') ? $name : null,
                'email'       => $email,
                'source'      => 'correo',
                'customer_id' => $customer?->id,
                'at'          => $first?->sent_at,
                'skip_arrival_task' => true,
                'notes'       => 'Creado desde Gestión de correos: «' . Str::limit((string) $thread->subject, 120) . '»',
            ]);

            $dirty = false;
            if (! $lead->contact_company && $customer?->company) {
                $lead->contact_company = $customer->company;
                $dirty = true;
            }
            if (! $lead->contact_phone && $customer?->phone) {
                $lead->contact_phone = $customer->phone;
                $dirty = true;
            }
            if (! $lead->assigned_to && ($thread->assigned_to || $user)) {
                $lead->assigned_to = $thread->assigned_to ?: $user?->id;
                $dirty = true;
            }
            if ($last?->sent_at && (! $lead->last_activity_at || $lead->last_activity_at->lt($last->sent_at))) {
                $lead->last_activity_at = $last->sent_at;
                $dirty = true;
            }
            if ($dirty) {
                $lead->save();
            }

            $copied = 0;
            foreach ($messages as $m) {
                $copied += $this->copyMessage($m, $lead) ? 1 : 0;
            }

            $thread->forceFill(['lead_id' => $lead->id, 'category' => $thread->category ?: 'lead'])->save();

            return [$lead->refresh(), $copied];
        });
    }

    /** Copia un mensaje al historial del lead; false si ya estaba (mismo Message-ID). */
    private function copyMessage(EmailMessage $m, Lead $lead): bool
    {
        $mid = $m->message_id ? '<' . $m->message_id . '>' : 'gestion-correos-' . $m->id;
        $variants = array_unique([$mid, trim($mid, '<>')]);
        $text = $this->plainText($m);

        if ($m->direction === 'in') {
            if ($existing = LeadInboundEmail::whereIn('message_id', $variants)->first()) {
                // Ya lo había registrado N8N: se liga al lead si no tenía y se completa
                // el texto (N8N solo guarda un extracto).
                $full = Str::limit($text, 5000, '');
                $existing->forceFill([
                    'lead_id' => $existing->lead_id ?: $lead->id,
                    'excerpt' => mb_strlen($full) > mb_strlen((string) $existing->excerpt) ? $full : $existing->excerpt,
                ])->save();

                return false;
            }
            LeadInboundEmail::create([
                'message_id'  => $mid,
                'lead_id'     => $lead->id,
                'from_email'  => $m->from_email,
                'from_name'   => $m->from_name,
                'subject'     => $m->subject,
                'excerpt'     => Str::limit($text, 5000, ''),
                'received_at' => $m->sent_at ?? $m->created_at,
                'is_new_lead' => false,
            ]);

            return true;
        }

        if (LeadOutboundEmail::whereIn('message_id', $variants)->exists()) {
            return false;
        }
        $to = collect((array) $m->to)->pluck('email')->filter()->values();
        LeadOutboundEmail::create([
            'message_id'  => $mid,
            'lead_id'     => $lead->id,
            'from_email'  => $m->from_email,
            'to_email'    => $to->first(),
            'recipients'  => $to->all(),
            'subject'     => $m->subject,
            'body'        => $text,
            'attachments' => $m->attachments()->where('is_inline', false)->pluck('filename')->all(),
            'sent_at'     => $m->sent_at ?? $m->created_at,
            'source'      => $m->sent_by_user_id ? LeadOutboundEmail::SOURCE_PLATFORM : LeadOutboundEmail::SOURCE_EXTERNAL,
            'sent_by_user_id' => $m->sent_by_user_id,
            'in_reply_to' => $m->in_reply_to,
        ]);

        return true;
    }

    private function plainText(EmailMessage $m): string
    {
        $text = trim((string) $m->text_body);
        if ($text === '' && $m->html_body) {
            $html = preg_replace(['#<(script|style)\b[^>]*>.*?</\1>#is', '#<br\s*/?>#i', '#</(p|div|tr|li|h\d)>#i'], ['', "\n", "\n"], (string) $m->html_body);
            $text = trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $text = preg_replace("/\n{3,}/", "\n\n", $text);
        }

        return $text;
    }
}
