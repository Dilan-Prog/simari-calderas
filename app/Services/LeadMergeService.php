<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\LeadNote;
use App\Models\Quote;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * «Unificar» dos leads duplicados de la misma bandeja: todo lo del lead que se va (notas, llamadas,
 * correos, tareas, negocios, cotizaciones, etiquetas, conversiones de Google, avisos) pasa al lead que
 * se conserva, se completan sus datos vacíos y el lead que se va queda archivado (merged_into_id), no se borra.
 */
class LeadMergeService
{
    /**
     * Datos del lead que se completan con los del otro solo si están vacíos. Cada grupo va junto: se copia
     * solo si el conservado no tiene NADA del grupo y el otro sí (p. ej. teléfono + su normalizado).
     */
    private const FILL_GROUPS = [
        ['contact_name'],
        ['contact_company'],
        ['contact_position'],
        ['contact_phone', 'phone_normalized'],
        ['contact_whatsapp', 'whatsapp_normalized'],
        ['contact_email'],
        ['contact_website'],
        ['customer_id'],
        ['assigned_to'],
        ['deal_id'],
        ['pipeline_stage_id'],
        ['pool_calculator_lead_id'],
        ['visitor_uuid'],
        ['first_click'],
        // «Llegó por»: canal con su sitio y página; si estaba corregido a mano se conserva esa marca (ver merge()).
        ['channel', 'channel_referrer', 'channel_page'],
        ['first_channel'],
        ['click_ids'],
        // Atribución del último clic: va completa (identificador + UTM + fecha) para no mezclar dos clics.
        ['last_click', 'gclid', 'gbraid', 'wbraid', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'click_at'],
    ];

    /** Mensaje de por qué no se pueden unificar, o null si se puede. */
    public function cannotMerge(Lead $keep, Lead $drop): ?string
    {
        if (! Lead::supportsMerge()) {
            return 'Falta aplicar la migración de «Unificar leads» (php artisan migrate).';
        }
        if ((int) $keep->id === (int) $drop->id) {
            return 'No se puede unificar un lead consigo mismo.';
        }
        if ($keep->isMerged() || $drop->isMerged()) {
            return 'Uno de los dos leads ya se unificó en otro lead.';
        }
        if (Lead::inboxOf($keep->source) !== Lead::inboxOf($drop->source)) {
            return 'Solo se pueden unificar leads de la misma bandeja (entrada o correo).';
        }

        return null;
    }

    /**
     * Lead que se conserva por omisión: el que ya tiene cliente o negocio; si ambos o ninguno, el más antiguo.
     */
    public function defaultKeep(Lead $a, Lead $b): Lead
    {
        $linked = fn (Lead $l) => $l->customer_id || $l->deal_id || DB::table('deals')->where('lead_id', $l->id)->exists();
        $la = $linked($a);
        $lb = $linked($b);
        if ($la !== $lb) {
            return $la ? $a : $b;
        }

        $ta = $a->created_at?->timestamp ?? PHP_INT_MAX;
        $tb = $b->created_at?->timestamp ?? PHP_INT_MAX;
        if ($ta !== $tb) {
            return $ta < $tb ? $a : $b;
        }

        return $a->id <= $b->id ? $a : $b;
    }

    /**
     * Lo que tiene un lead y se movería al unificarlo en otro.
     *
     * @return array{notas:int,tareas:int,llamadas:int,correos:int,whatsapp:bool,negocios:int,cotizaciones:int,etiquetas:int}
     */
    public function summary(Lead $lead): array
    {
        return [
            'notas'        => DB::table('lead_notes')->where('lead_id', $lead->id)->count(),
            'tareas'       => Task::where('taskable_type', Lead::class)->where('taskable_id', $lead->id)->count(),
            'llamadas'     => DB::table('lead_calls')->where('lead_id', $lead->id)->count(),
            'correos'      => DB::table('lead_inbound_emails')->where('lead_id', $lead->id)->count()
                + DB::table('lead_outbound_emails')->where('lead_id', $lead->id)->count(),
            'whatsapp'     => (bool) $lead->whatsapp_conversation_id,
            'negocios'     => DB::table('deals')->where('lead_id', $lead->id)->whereNull('deleted_at')->count(),
            'cotizaciones' => $this->quotesHaveLead() ? Quote::where('lead_id', $lead->id)->count() : 0,
            'etiquetas'    => Schema::hasTable('lead_tag') ? DB::table('lead_tag')->where('lead_id', $lead->id)->count() : 0,
        ];
    }

    /** Resumen en texto: "3 notas, 1 tarea, chat de WhatsApp". Vacío si no hay nada. */
    public static function describe(array $summary): string
    {
        $labels = [
            'notas' => ['nota', 'notas'], 'tareas' => ['tarea', 'tareas'], 'llamadas' => ['llamada', 'llamadas'],
            'correos' => ['correo', 'correos'], 'negocios' => ['negocio', 'negocios'],
            'cotizaciones' => ['cotización', 'cotizaciones'], 'etiquetas' => ['etiqueta', 'etiquetas'],
        ];
        $parts = [];
        foreach ($labels as $key => [$one, $many]) {
            $n = (int) ($summary[$key] ?? 0);
            if ($n > 0) {
                $parts[] = $n . ' ' . ($n === 1 ? $one : $many);
            }
        }
        if (! empty($summary['whatsapp'])) {
            $parts[] = 'chat de WhatsApp';
        }

        return implode(', ', $parts);
    }

    /**
     * Unifica $drop en $keep. Todo en una transacción: si algo falla no se mueve nada.
     *
     * @throws RuntimeException si no se pueden unificar (mismo lead, otra bandeja, ya unificado)
     */
    public function merge(Lead $keep, Lead $drop, ?User $by = null): Lead
    {
        if ($error = $this->cannotMerge($keep, $drop)) {
            throw new RuntimeException($error);
        }

        return DB::transaction(function () use ($keep, $drop, $by) {
            // Releer con bloqueo: otro usuario pudo unificar alguno de los dos mientras tanto.
            $keep = Lead::whereKey($keep->id)->lockForUpdate()->firstOrFail();
            $drop = Lead::whereKey($drop->id)->lockForUpdate()->firstOrFail();
            if ($error = $this->cannotMerge($keep, $drop)) {
                throw new RuntimeException($error);
            }

            $summary = $this->summary($drop);
            $keepId = $keep->id;
            $dropId = $drop->id;
            $move = fn (string $table, string $column = 'lead_id') => DB::table($table)->where($column, $dropId)->update([$column => $keepId]);

            // Historial del lead.
            $move('lead_notes');
            $move('lead_calls');
            $move('lead_inbound_emails');
            $move('lead_outbound_emails');
            $move('google_conversion_uploads');
            DB::table('tasks')->where('taskable_type', Lead::class)->where('taskable_id', $dropId)->update(['taskable_id' => $keepId]);

            // Negocios y cotizaciones. El negocio principal heredado (leads.deal_id sin deals.lead_id) también se liga.
            $move('deals');
            if ($drop->deal_id) {
                DB::table('deals')->where('id', $drop->deal_id)->whereNull('lead_id')->update(['lead_id' => $keepId]);
            }
            if ($this->quotesHaveLead()) {
                $move('quotes');
            }

            // Hilos de la Gestión de correos y avisos (campana) del lead.
            if (Schema::hasTable('email_threads') && Schema::hasColumn('email_threads', 'lead_id')) {
                $move('email_threads');
            }
            if (Schema::hasTable('admin_notifications')) {
                DB::table('admin_notifications')->where('subject_type', 'lead')->where('subject_id', $dropId)->update(['subject_id' => $keepId]);
            }

            // Etiquetas: las que el conservado ya tiene no se duplican (llave primaria lead_id + tag_id).
            if (Schema::hasTable('lead_tag')) {
                $keepTags = DB::table('lead_tag')->where('lead_id', $keepId)->pluck('tag_id')->all();
                if ($keepTags) {
                    DB::table('lead_tag')->where('lead_id', $dropId)->whereIn('tag_id', $keepTags)->delete();
                }
                $move('lead_tag');
            }

            // WhatsApp: si el conservado no tiene chat se queda con el del otro; si ambos tienen chats
            // distintos se conserva el suyo y queda una nota (los chats no se mezclan).
            $waNote = null;
            if ($drop->whatsapp_conversation_id) {
                if (! $keep->whatsapp_conversation_id) {
                    $keep->whatsapp_conversation_id = $drop->whatsapp_conversation_id;
                    $drop->whatsapp_conversation_id = null;
                } elseif ((int) $keep->whatsapp_conversation_id !== (int) $drop->whatsapp_conversation_id) {
                    $waNote = 'El lead #' . $dropId . ' tenía otro chat de WhatsApp (conversación #' . $drop->whatsapp_conversation_id
                        . ($drop->whatsapp_display ? ', ' . $drop->whatsapp_display : '') . '). No se mezcló con el de este lead; sigue en el Embudo de Venta.';
                } else {
                    $drop->whatsapp_conversation_id = null;
                }
            }

            // Datos vacíos del conservado, desde el otro (nunca se sobreescribe lo que ya tiene).
            $filled = [];
            // Solo columnas que existen (en producción alguna migración puede faltar todavía).
            $has = fn (string $col) => array_key_exists($col, $keep->getAttributes());
            foreach (self::FILL_GROUPS as $group) {
                $cols = array_values(array_filter($group, $has));
                $keepHas = collect($cols)->contains(fn ($col) => filled($keep->getAttribute($col)));
                $dropHas = collect($cols)->contains(fn ($col) => filled($drop->getAttribute($col)));
                if (! $cols || $keepHas || ! $dropHas) {
                    continue;
                }
                foreach ($cols as $col) {
                    $keep->setAttribute($col, $drop->getAttribute($col));
                }
                $filled[] = $group[0];
                if ($group[0] === 'channel' && $has('channel_manual')) {
                    $keep->channel_manual = $drop->channel_manual;
                }
            }
            if (filled($drop->getAttribute('notes'))) {
                $dropNotes = trim((string) $drop->getAttribute('notes'));
                $keepNotes = trim((string) $keep->getAttribute('notes'));
                if ($keepNotes === '') {
                    $keep->setAttribute('notes', $dropNotes);
                } elseif (! str_contains($keepNotes, $dropNotes)) {
                    $keep->setAttribute('notes', $keepNotes . "\n\n[Lead #" . $dropId . "]\n" . $dropNotes);
                }
            }
            if ($drop->first_contact_at && (! $keep->first_contact_at || $drop->first_contact_at->lt($keep->first_contact_at))) {
                $keep->first_contact_at = $drop->first_contact_at;
            }
            if ($drop->last_activity_at && (! $keep->last_activity_at || $drop->last_activity_at->gt($keep->last_activity_at))) {
                $keep->last_activity_at = $drop->last_activity_at;
            }
            if ($drop->reply_pending_at && ! $keep->reply_pending_at) {
                $keep->reply_pending_at = $drop->reply_pending_at;
            }
            $keep->save();

            // El lead que se va queda archivado: fuera de la bandeja, conteos, Embudo y duplicados.
            $drop->forceFill(['merged_into_id' => $keepId, 'merged_at' => now()])->save();

            $moved = self::describe($summary);
            LeadNote::create([
                'lead_id' => $keepId,
                'user_id' => $by?->id,
                'body'    => 'Se unificó el lead #' . $dropId . ' (' . $drop->display_name . ' · ' . $drop->source_label
                    . ($drop->created_at ? ' · creado ' . $drop->created_at->format('d/m/Y') : '') . ') en este lead.'
                    . ($moved !== '' ? ' Se movió: ' . $moved . '.' : '')
                    . ($filled ? ' Se completaron datos vacíos con los del otro lead.' : '')
                    . ($by ? ' Unificó: ' . trim($by->first_name . ' ' . $by->last_name) . '.' : ''),
            ]);
            if ($waNote) {
                LeadNote::create(['lead_id' => $keepId, 'user_id' => $by?->id, 'body' => $waNote]);
            }

            return $keep->fresh();
        });
    }

    private function quotesHaveLead(): bool
    {
        return Schema::hasColumn('quotes', 'lead_id');
    }
}
