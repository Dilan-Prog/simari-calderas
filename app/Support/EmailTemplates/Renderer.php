<?php

namespace App\Support\EmailTemplates;

use App\Models\Customer;
use App\Models\EmailTemplate;
use App\Models\Quote;

/** Plantillas de correo — llena las variables {{…}} y quita los bloques o botones cuyo dato viene vacío. */
class Renderer
{
    /**
     * @param  array<string,string>  $vars  clave sin llaves => valor (se escapa en el HTML)
     * @param  array<string,string>  $data  clave => HTML ya armado (bloques del sistema)
     */
    public static function fill(string $html, array $vars, array $data = []): string
    {
        $all = $data + $vars;
        $html = preg_replace_callback('/<!--if:([\w.]+)-->(.*?)<!--\/if-->/s', function ($m) use ($all) {
            return array_key_exists($m[1], $all) && trim((string) $all[$m[1]]) === '' ? '' : $m[2];
        }, $html) ?? $html;

        $map = [];
        foreach (self::withFallback($vars) as $k => $v) {
            $map['{{' . $k . '}}'] = nl2br(e($v), false);
        }
        foreach ($data as $k => $v) {
            $map['{{' . $k . '}}'] = $v;
        }

        return strtr($html, $map);
    }

    /** Asunto u otro texto sin HTML. */
    public static function text(string $text, array $vars): string
    {
        $map = [];
        foreach (self::withFallback($vars) as $k => $v) {
            $map['{{' . $k . '}}'] = trim(preg_replace('/\s+/u', ' ', $v));
        }

        return strtr($text, $map);
    }

    /** Correo con datos de ejemplo; en el editor ($raw) se quedan a la vista las variables del texto. */
    public static function sample(EmailTemplate $t): array
    {
        $use = Catalog::use($t->purpose);
        $vars = Catalog::sample($use);

        return ['subject' => self::text((string) $t->subject, $vars), 'html' => self::fill((string) $t->html_body, $vars, Catalog::sampleData($use))];
    }

    // ── Cotización ────────────────────────────────────────────────────────

    /** @return array<string,string> */
    public static function quoteVars(Quote $quote): array
    {
        $c = $quote->customer;

        return [
            'contact.name' => $c ? trim("{$c->first_name} {$c->last_name}") : (string) $quote->guest_name,
            'contact.email' => (string) ($c?->email ?: $quote->guest_email),
            'contact.company' => (string) ($c ? $c->company : $quote->guest_company),
            'quote.quote_number' => (string) $quote->quote_number,
            'quote.total' => number_format((float) $quote->total, 2),
            'quote.currency' => (string) $quote->currency,
            'quote.valid_until' => $quote->valid_until ? $quote->valid_until->format('d/m/Y') : '',
            'quote.notes' => (string) $quote->notes,
            'quote.seller' => $quote->createdBy ? trim($quote->createdBy->first_name . ' ' . $quote->createdBy->last_name) : '',
            'quote.url' => self::quoteUrl($quote, $c),
        ];
    }

    /** Bloques «Resumen» y «Productos»; el resumen usa $vars para respetar lo que se cambió en ese envío. */
    public static function quoteData(Quote $quote, array $vars): array
    {
        $total = '$' . $vars['quote.total'] . ' ' . $vars['quote.currency'];
        $items = $quote->items->map(fn ($i) => [self::qty($i->quantity) . ' × ' . $i->product_name, '$' . number_format((float) $i->line_total, 2)])->values()->all();

        return [
            'block.quote_summary' => Blocks::rows(array_values(array_filter([
                ['Folio', $vars['quote.quote_number']],
                $vars['contact.company'] !== '' ? ['Empresa', $vars['contact.company']] : null,
                $vars['quote.valid_until'] !== '' ? ['Válida hasta', $vars['quote.valid_until']] : null,
                ['Total', $total, true],
            ]))),
            'block.quote_items' => $items ? Blocks::rows([...$items, ['Total', $total, true]]) : '',
        ];
    }

    /**
     * Correo de una cotización. $changes = lo que se cambió solo para ese envío: variables por su clave y «message», que
     * reemplaza el primer bloque de texto.
     *
     * @return array{subject:string,html:string,message:?string}
     */
    public static function quote(EmailTemplate $t, Quote $quote, array $changes = []): array
    {
        $quote->loadMissing('items', 'createdBy', 'customer');
        $vars = array_merge(self::quoteVars($quote), array_intersect_key($changes, array_flip(['contact.name', 'contact.company', 'quote.valid_until', 'quote.seller'])));
        $blocks = (array) $t->blocks_json;
        $own = Blocks::firstText($blocks, 'texto');
        $html = (string) $t->html_body;
        if ($own !== null && isset($changes['message'])) {
            $html = Blocks::html(Blocks::withText($blocks, 'texto', $changes['message']), 'cotizacion');
        }

        return [
            'subject' => self::text((string) $t->subject, $vars),
            'html' => self::fill($html, $vars, self::quoteData($quote, $vars)),
            'message' => $own === null ? null : ($changes['message'] ?? self::text($own, $vars)),
        ];
    }

    /** Solo sirve a quien puede entrar al portal; si no, el botón no sale. */
    private static function quoteUrl(Quote $quote, ?Customer $c): string
    {
        return $c && $c->portal_access && $quote->exists ? route('customer.quotes.show', $quote) : '';
    }

    private static function withFallback(array $vars): array
    {
        foreach (Catalog::EMPTY as $k => $txt) {
            if (array_key_exists($k, $vars) && trim((string) $vars[$k]) === '') {
                $vars[$k] = $txt;
            }
        }

        return array_map('strval', $vars);
    }

    private static function qty(mixed $n): string
    {
        return rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
    }
}
