<?php

namespace App\Services\Mail;

use App\Models\Mail\EmailLabel;
use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailRule;
use App\Models\Mail\EmailThread;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Aplica las reglas (email_rules) a un correo recién importado.
 *
 * Reglas activas por prioridad (menor primero, luego id). Una regla aplica si
 * se cumplen TODAS sus condiciones (comparación sin mayúsculas ni acentos).
 * Si la regla tiene stop_processing, no se evalúan las siguientes.
 *
 * Devuelve:
 *   ['rules' => int[] ids aplicados,
 *    'applied' => [{rule_id, type, value}],
 *    'ignore_intake' => bool,   // alguna regla pidió no crear lead/tarea
 *    'mark_read' => bool, 'star' => bool]  // para reflejarlo en IMAP
 */
class MailRuleEngine
{
    private ?Collection $rules = null;

    public function apply(EmailMessage $message, EmailThread $thread): array
    {
        $out = ['rules' => [], 'applied' => [], 'ignore_intake' => false, 'mark_read' => false, 'star' => false];
        $msgDirty = false;
        $threadDirty = false;

        foreach ($this->rules() as $rule) {
            if (! $this->matches($rule, $message)) {
                continue;
            }
            $out['rules'][] = $rule->id;

            foreach ((array) $rule->actions as $action) {
                $type = (string) ($action['type'] ?? '');
                $value = $action['value'] ?? null;
                $done = true;

                switch ($type) {
                    case 'label':
                        $label = $this->label($value);
                        if ($label) {
                            $thread->labels()->syncWithoutDetaching([$label->id]);
                            $value = $label->id;
                        } else {
                            $done = false;
                        }
                        break;
                    case 'category':
                        if (trim((string) $value) === '') {
                            $done = false;
                            break;
                        }
                        $thread->category = mb_substr(trim((string) $value), 0, 30);
                        $threadDirty = true;
                        break;
                    case 'assign':
                        if ($value && User::whereKey((int) $value)->exists()) {
                            $thread->assigned_to = (int) $value;
                            $threadDirty = true;
                        } else {
                            $done = false;
                        }
                        break;
                    case 'mark_read':
                        $message->is_read = true;
                        $msgDirty = true;
                        $out['mark_read'] = true;
                        break;
                    case 'star':
                        $message->is_starred = true;
                        $thread->is_starred = true;
                        $msgDirty = $threadDirty = true;
                        $out['star'] = true;
                        break;
                    case 'ignore_intake':
                        $out['ignore_intake'] = true;
                        break;
                    case 'link_customer':
                        if ((int) $value > 0) {
                            $thread->customer_id = (int) $value;
                            $thread->category ??= 'cliente';
                            $threadDirty = true;
                        }
                        break;
                    case 'link_supplier':
                        if ((int) $value > 0) {
                            $thread->supplier_id = (int) $value;
                            $thread->category ??= 'proveedor';
                            $threadDirty = true;
                        }
                        break;
                    default:
                        $done = false;
                }

                if ($done) {
                    $out['applied'][] = ['rule_id' => $rule->id, 'type' => $type, 'value' => $value];
                }
            }

            if ($rule->stop_processing) {
                break;
            }
        }

        if ($msgDirty && $message->exists) {
            $message->save();
        }
        if ($threadDirty && $thread->exists) {
            $thread->save();
        }

        return $out;
    }

    /** ¿Se cumplen todas las condiciones? Una regla sin condiciones no aplica (evita accidentes). */
    public function matches(EmailRule $rule, EmailMessage $m): bool
    {
        $conditions = array_filter((array) $rule->conditions, fn ($c) => is_array($c) && ! empty($c['field']));
        if (! $conditions) {
            return false;
        }

        foreach ($conditions as $c) {
            $needle = $this->fold((string) ($c['value'] ?? ''));
            if ($needle === '') {
                return false;
            }
            $op = (string) ($c['op'] ?? 'contains');
            $ok = false;
            foreach ($this->fieldValues($m, (string) $c['field']) as $hay) {
                if ($this->compare($this->fold($hay), $op, $needle)) {
                    $ok = true;
                    break;
                }
            }
            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /** Olvida las reglas en caché (p. ej. tras editarlas en el mismo proceso). */
    public function flush(): void
    {
        $this->rules = null;
    }

    private function rules(): Collection
    {
        return $this->rules ??= EmailRule::where('is_active', true)->orderBy('priority')->orderBy('id')->get();
    }

    /** Valores del correo para un campo (varios para "to": cada destinatario). */
    private function fieldValues(EmailMessage $m, string $field): array
    {
        return match ($field) {
            'from'        => [trim(($m->from_name ?? '') . ' <' . ($m->from_email ?? '') . '>'), (string) $m->from_email],
            'from_domain' => [Str::after((string) $m->from_email, '@')],
            'to'          => array_merge(...array_map(
                fn ($r) => [(string) ($r['email'] ?? ''), trim(($r['name'] ?? '') . ' <' . ($r['email'] ?? '') . '>')],
                array_merge((array) $m->to, (array) $m->cc) ?: [[]]
            )),
            'subject'     => [(string) $m->subject],
            'body'        => [(string) ($m->text_body ?: MessageImporter::htmlToText((string) $m->html_body))],
            default       => [],
        };
    }

    private function compare(string $hay, string $op, string $needle): bool
    {
        return match ($op) {
            'equals'      => $hay === $needle,
            'starts_with' => str_starts_with($hay, $needle),
            'ends_with'   => str_ends_with($hay, $needle),
            default       => str_contains($hay, $needle),
        };
    }

    private function label(mixed $value): ?EmailLabel
    {
        if (is_numeric($value)) {
            return EmailLabel::find((int) $value);
        }
        $name = trim((string) $value);
        if ($name === '') {
            return null;
        }
        $name = mb_substr($name, 0, 60);

        return EmailLabel::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first()
            ?? EmailLabel::create(['name' => $name]);
    }

    private function fold(string $s): string
    {
        return trim(mb_strtolower(Str::ascii($s)));
    }
}
