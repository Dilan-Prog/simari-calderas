<?php

namespace App\Services;

use App\Models\Lead;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Posibles leads duplicados DENTRO DE LA MISMA BANDEJA (entrada o correo): mismo teléfono o WhatsApp
 * (últimos 10 dígitos), mismo correo (sin distinguir mayúsculas) o mismo cliente. Los leads ya unificados
 * en otro no cuentan. Las coincidencias entre bandejas distintas no se tratan aquí.
 */
class LeadDuplicateService
{
    public const REASON_PHONE = 'mismo teléfono';
    public const REASON_EMAIL = 'mismo correo';
    public const REASON_CUSTOMER = 'mismo cliente';

    /** Últimos 10 dígitos de un teléfono normalizado (E.164), o null si tiene menos. */
    public static function last10(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return strlen($digits) >= 10 ? substr($digits, -10) : null;
    }

    /** @return string[] últimos 10 dígitos del teléfono y del WhatsApp del lead (sin repetir) */
    public static function phoneKeys(Lead $lead): array
    {
        return array_values(array_unique(array_filter([self::last10($lead->phone_normalized), self::last10($lead->whatsapp_normalized)])));
    }

    public static function emailKey(Lead $lead): ?string
    {
        $email = mb_strtolower(trim((string) $lead->contact_email));

        return $email !== '' ? $email : null;
    }

    /** Expresión SQL con los últimos 10 dígitos de una columna de teléfono normalizado (+521234567890). */
    private static function last10Sql(string $column): string
    {
        return "SUBSTR(REPLACE({$column}, '+', ''), -10)";
    }

    /** Motivos por los que $other parece el mismo contacto que $lead ("mismo teléfono", ...). */
    public static function reasons(Lead $lead, Lead $other): array
    {
        $reasons = [];
        if (array_intersect(self::phoneKeys($lead), self::phoneKeys($other))) {
            $reasons[] = self::REASON_PHONE;
        }
        if (($email = self::emailKey($lead)) !== null && $email === self::emailKey($other)) {
            $reasons[] = self::REASON_EMAIL;
        }
        if ($lead->customer_id && (int) $lead->customer_id === (int) $other->customer_id) {
            $reasons[] = self::REASON_CUSTOMER;
        }

        return $reasons;
    }

    /**
     * Posibles duplicados de un lead en su misma bandeja, el más antiguo primero.
     *
     * @return Collection<int, array{lead: Lead, reasons: string[]}>
     */
    public function duplicatesOf(Lead $lead, int $limit = 10): Collection
    {
        if (! Lead::supportsMerge() || $lead->isMerged()) {
            return collect();
        }

        $phones = self::phoneKeys($lead);
        $email = self::emailKey($lead);
        $customerId = $lead->customer_id;
        if (! $phones && $email === null && ! $customerId) {
            return collect();
        }

        $candidates = Lead::query()
            ->inbox(Lead::inboxOf($lead->source))
            ->whereKeyNot($lead->id)
            ->where(function (Builder $w) use ($phones, $email, $customerId) {
                foreach ($phones as $d) {
                    $w->orWhere('phone_normalized', 'like', '%' . $d)->orWhere('whatsapp_normalized', 'like', '%' . $d);
                }
                if ($email !== null) {
                    $w->orWhereRaw('LOWER(TRIM(contact_email)) = ?', [$email]);
                }
                if ($customerId) {
                    $w->orWhere('customer_id', $customerId);
                }
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        // El LIKE es solo el filtro grueso: el motivo se confirma aquí (últimos 10 dígitos exactos).
        return $candidates
            ->map(fn (Lead $other) => ['lead' => $other, 'reasons' => self::reasons($lead, $other)])
            ->filter(fn ($row) => $row['reasons'])
            ->values();
    }

    /**
     * Claves (teléfono, correo, cliente) que comparten dos o más leads de la bandeja. Tres consultas
     * agrupadas, sin cruzar la tabla consigo misma.
     *
     * @return array{phones: string[], emails: string[], customers: int[]}
     */
    public function duplicateKeys(string $inbox): array
    {
        if (! Lead::supportsMerge()) {
            return ['phones' => [], 'emails' => [], 'customers' => []];
        }

        $phoneRows = function (string $column) use ($inbox) {
            return Lead::query()->inbox($inbox)
                ->whereNotNull($column)
                ->whereRaw("LENGTH(REPLACE({$column}, '+', '')) >= 10")
                ->selectRaw('id, ' . self::last10Sql($column) . ' AS k');
        };

        $phones = DB::query()
            ->fromSub($phoneRows('phone_normalized')->unionAll($phoneRows('whatsapp_normalized')), 'dup_phones')
            ->groupBy('k')
            ->havingRaw('COUNT(DISTINCT id) > 1')
            ->pluck('k');

        $emails = Lead::query()->inbox($inbox)
            ->whereNotNull('contact_email')
            ->whereRaw("TRIM(contact_email) <> ''")
            ->selectRaw('LOWER(TRIM(contact_email)) AS k')
            ->groupByRaw('LOWER(TRIM(contact_email))')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('k');

        $customers = Lead::query()->inbox($inbox)
            ->whereNotNull('customer_id')
            ->groupBy('customer_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('customer_id');

        return [
            'phones'    => $phones->map(fn ($k) => (string) $k)->all(),
            'emails'    => $emails->map(fn ($k) => (string) $k)->all(),
            'customers' => $customers->map(fn ($k) => (int) $k)->all(),
        ];
    }

    /** Limita una consulta de leads de la bandeja a los que tienen algún posible duplicado en ella. */
    public function applyFilter(Builder $query, string $inbox): Builder
    {
        $keys = $this->duplicateKeys($inbox);

        return $query->where(function (Builder $w) use ($keys) {
            $w->whereRaw('1 = 0');
            if ($keys['phones']) {
                $w->orWhereIn(DB::raw(self::last10Sql('leads.phone_normalized')), $keys['phones'])
                    ->orWhereIn(DB::raw(self::last10Sql('leads.whatsapp_normalized')), $keys['phones']);
            }
            if ($keys['emails']) {
                $w->orWhereIn(DB::raw('LOWER(TRIM(leads.contact_email))'), $keys['emails']);
            }
            if ($keys['customers']) {
                $w->orWhereIn('leads.customer_id', $keys['customers']);
            }
        });
    }
}
