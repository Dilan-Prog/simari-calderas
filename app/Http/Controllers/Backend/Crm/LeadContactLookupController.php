<?php

namespace App\Http\Controllers\Backend\Crm;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Supplier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Ficha del lead: "¿de dónde viene este contacto?".
 *  - lookup(): sugerencias mientras se escribe la empresa, el teléfono o el correo en "Editar contacto"
 *    (clientes, otros leads y proveedores que ya existen).
 *  - matchesFor(): caja "Coincidencias" (misma empresa, mismo correo / dominio, mismo teléfono) que se
 *    arma al cargar la ficha.
 * Las comparaciones de texto usan la intercalación de la base (utf8mb4_unicode_ci: sin mayúsculas ni acentos).
 */
class LeadContactLookupController extends Controller
{
    /** Dominios de correo gratuitos: compartirlos no dice que sean de la misma empresa. */
    public const PUBLIC_DOMAINS = [
        'gmail.com', 'googlemail.com', 'hotmail.com', 'hotmail.es', 'outlook.com', 'outlook.es', 'live.com', 'live.com.mx',
        'yahoo.com', 'yahoo.com.mx', 'yahoo.es', 'icloud.com', 'me.com', 'msn.com', 'prodigy.net.mx', 'aol.com', 'protonmail.com', 'proton.me',
    ];

    private const PER_SOURCE = 6;
    private const MATCH_CAP = 5;

    public function lookup(Request $request): JsonResponse
    {
        $data = $request->validate([
            'field' => 'required|in:company,phone,email',
            'q'     => 'nullable|string|max:150',
            'lead'  => 'nullable|integer',
        ]);

        $q = trim((string) ($data['q'] ?? ''));
        $leadId = (int) ($data['lead'] ?? 0);
        $field = $data['field'];

        if ($field === 'phone') {
            $digits = substr(preg_replace('/\D+/', '', $q), -10);
            if (strlen($digits) < 4) {
                return response()->json(['suggestions' => []]);
            }
            $needle = '%' . $digits . '%';
            $customers = Customer::query()->whereRaw(self::digitsSql('phone') . ' LIKE ?', [$needle]);
            $leads = Lead::query()->where(fn (Builder $w) => $w->where('phone_normalized', 'like', $needle)->orWhere('whatsapp_normalized', 'like', $needle));
            $suppliers = Supplier::query()->whereRaw(self::digitsSql('phone') . ' LIKE ?', [$needle]);
        } else {
            if (mb_strlen($q) < 2) {
                return response()->json(['suggestions' => []]);
            }
            $like = '%' . self::escapeLike($q) . '%';
            if ($field === 'email') {
                $customers = Customer::query()->where('email', 'like', $like);
                $leads = Lead::query()->where('contact_email', 'like', $like);
                $suppliers = Supplier::query()->where('email', 'like', $like);
            } else {
                $customers = Customer::query()->where(fn (Builder $w) => $w->where('company', 'like', $like)
                    ->orWhereRaw("CONCAT_WS(' ', first_name, last_name) LIKE ?", [$like]));
                $leads = Lead::query()->where(fn (Builder $w) => $w->where('contact_company', 'like', $like)->orWhere('contact_name', 'like', $like));
                $suppliers = Supplier::query()->where(fn (Builder $w) => $w->where('company_name', 'like', $like)->orWhere('contact_name', 'like', $like));
            }
        }

        $leads->notMerged(); // los unificados en otro lead ya no son un contacto aparte
        if ($leadId) {
            $leads->where('id', '!=', $leadId);
        }

        // Clientes y proveedores solo para quien tiene acceso a esos módulos
        // (la bandeja de leads no debe exponer datos de proveedores, etc.).
        $user = $request->user();
        $canCustomers = $user?->hasPermission('clients') ?? false;
        $canSuppliers = $user?->hasPermission('suppliers') ?? false;

        $suggestions = collect()
            ->concat($canCustomers ? $customers->orderByDesc('id')->limit(self::PER_SOURCE)->get()->map(fn (Customer $c) => self::customerItem($c)) : [])
            ->concat($leads->orderByDesc('last_activity_at')->orderByDesc('id')->limit(self::PER_SOURCE)->get()->map(fn (Lead $l) => self::leadItem($l)))
            ->concat($canSuppliers ? $suppliers->orderByDesc('id')->limit(self::PER_SOURCE)->get()->map(fn (Supplier $s) => self::supplierItem($s)) : [])
            ->values();

        return response()->json(['suggestions' => $suggestions]);
    }

    /**
     * Coincidencias de la ficha: grupos [label => items] con a lo más 5 por grupo; solo los que tienen algo.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    /** $withLinked: también el cliente ya ligado al lead, primero y marcado linked (Ficha del lead v2: «Ligado»). */
    public static function matchesFor(Lead $lead, bool $withLinked = false): array
    {
        $groups = [];
        if ($withLinked && $lead->customer_id && $lead->customer) {
            $groups['Cliente ligado'] = [self::customerItem($lead->customer) + ['linked' => true]];
        }
        $customerId = $lead->customer_id;
        // Sin los leads unificados en otro: están archivados y su enlace abre el que se conservó.
        $otherLeads = fn () => Lead::query()->notMerged()->where('id', '!=', $lead->id);
        $otherCustomers = fn () => Customer::query()->when($customerId, fn (Builder $w) => $w->where('id', '!=', $customerId));

        // Misma empresa (comparación sin mayúsculas, acentos ni espacios sobrantes).
        $company = trim(preg_replace('/\s+/u', ' ', (string) ($lead->contact_company ?: optional($lead->customer)->company)));
        if (mb_strlen($company) >= 2) {
            $items = $otherCustomers()->whereRaw('TRIM(company) = ?', [$company])->orderByDesc('id')->limit(self::MATCH_CAP)->get()
                ->map(fn (Customer $c) => self::customerItem($c))
                ->concat($otherLeads()->whereRaw('TRIM(contact_company) = ?', [$company])->orderByDesc('last_activity_at')->limit(self::MATCH_CAP)->get()
                    ->map(fn (Lead $l) => self::leadItem($l)));
            self::put($groups, 'Misma empresa', $items);
        }

        // Mismo correo y, si no es un correo gratuito, mismo dominio.
        $email = mb_strtolower(trim((string) $lead->contact_email));
        if ($email !== '' && str_contains($email, '@')) {
            $domain = substr($email, strrpos($email, '@') + 1);
            $isPublic = in_array($domain, self::PUBLIC_DOMAINS, true);
            $match = function (Builder $w, string $column) use ($email, $domain, $isPublic) {
                $w->where($column, $email);
                if (! $isPublic && $domain !== '') {
                    $w->orWhere($column, 'like', '%@' . self::escapeLike($domain));
                }
            };
            $items = $otherCustomers()->where(fn (Builder $w) => $match($w, 'email'))->orderByDesc('id')->limit(self::MATCH_CAP)->get()
                ->map(fn (Customer $c) => self::customerItem($c) + ['exact' => mb_strtolower((string) $c->email) === $email])
                ->concat($otherLeads()->where(fn (Builder $w) => $match($w, 'contact_email'))->orderByDesc('last_activity_at')->limit(self::MATCH_CAP)->get()
                    ->map(fn (Lead $l) => self::leadItem($l) + ['exact' => mb_strtolower((string) $l->contact_email) === $email]))
                ->sortByDesc('exact');
            self::put($groups, $isPublic ? 'Mismo correo' : 'Mismo correo / dominio', $items);
        }

        // Mismo teléfono (últimos 10 dígitos).
        $phones = collect([$lead->phone_normalized, $lead->whatsapp_normalized])
            ->map(fn ($p) => substr(preg_replace('/\D+/', '', (string) $p), -10))
            ->filter(fn ($d) => strlen($d) === 10)->unique()->values();
        if ($phones->isNotEmpty()) {
            $items = $otherCustomers()->where(function (Builder $w) use ($phones) {
                foreach ($phones as $d) {
                    $w->orWhereRaw(self::digitsSql('phone') . ' LIKE ?', ['%' . $d]);
                }
            })->orderByDesc('id')->limit(self::MATCH_CAP)->get()->map(fn (Customer $c) => self::customerItem($c))
                ->concat($otherLeads()->where(function (Builder $w) use ($phones) {
                    foreach ($phones as $d) {
                        $w->orWhere('phone_normalized', 'like', '%' . $d)->orWhere('whatsapp_normalized', 'like', '%' . $d);
                    }
                })->orderByDesc('last_activity_at')->limit(self::MATCH_CAP)->get()->map(fn (Lead $l) => self::leadItem($l)));
            self::put($groups, 'Mismo teléfono', $items);
        }

        // Clientes: cuántos contactos (leads) tiene cada uno, para "Cliente: X · 3 contactos".
        $ids = collect($groups)->flatten(1)->where('type', 'cliente')->pluck('id')->unique()->all();
        if ($ids) {
            $counts = Lead::query()->notMerged()->whereIn('customer_id', $ids)->selectRaw('customer_id, COUNT(*) n')->groupBy('customer_id')->pluck('n', 'customer_id');
            foreach ($groups as &$items) {
                foreach ($items as &$it) {
                    if ($it['type'] === 'cliente' && ($n = (int) ($counts[$it['id']] ?? 0)) > 0) {
                        $it['extra'] = $n . ($n === 1 ? ' contacto' : ' contactos');
                    }
                }
            }
            unset($items, $it);
        }

        return $groups;
    }

    // ── Helpers ─────────────────────────────────────────────────────────

    private static function put(array &$groups, string $label, Collection $items): void
    {
        $items = $items->unique(fn ($i) => $i['type'] . $i['id'])->take(self::MATCH_CAP)->values()->all();
        if ($items) {
            $groups[$label] = $items;
        }
    }

    /** Columna de teléfono sin espacios, guiones, paréntesis, puntos ni "+". */
    private static function digitsSql(string $column): string
    {
        return "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE({$column},''),' ',''),'-',''),'(',''),')',''),'+',''),'.','')";
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    private static function subtitle(array $parts): string
    {
        return implode(' · ', array_values(array_filter(array_map(fn ($p) => trim((string) $p), $parts), fn ($p) => $p !== '')));
    }

    private static function emailDomain(?string $email): ?string
    {
        $email = (string) $email;

        return str_contains($email, '@') ? mb_strtolower(substr($email, strrpos($email, '@') + 1)) : null;
    }

    public static function customerItem(Customer $c): array
    {
        $name = trim($c->first_name . ' ' . $c->last_name);

        return [
            'type'     => 'cliente',
            'id'       => $c->id,
            'title'    => $c->company ?: ($name ?: 'Cliente #' . $c->id),
            'subtitle' => self::subtitle([$c->company ? $name : null, $c->phone, $c->email]),
            'company'  => $c->company ?: null,
            'name'     => $name ?: null,
            'phone'    => $c->phone ?: null,
            'email'    => $c->email ?: null,
            'url'      => route('admin.clients.information', $c->id),
        ];
    }

    public static function leadItem(Lead $l): array
    {
        $title = $l->contact_name ?: ($l->contact_company ?: $l->display_name);
        $domain = self::emailDomain($l->contact_email);
        $domain = $domain && ! in_array($domain, self::PUBLIC_DOMAINS, true) ? $domain : null;
        $hint = $l->contact_name ? ($domain ?: $l->contact_company) : null;

        return [
            'type'     => 'lead',
            'id'       => $l->id,
            'title'    => $title . ($hint ? ' (' . $hint . ')' : ''),
            'subtitle' => self::subtitle([$l->contact_company !== $hint && $l->contact_company !== $title ? $l->contact_company : null, $l->contact_phone, $l->contact_email]),
            'company'  => $l->contact_company ?: null,
            'name'     => $l->contact_name ?: null,
            'phone'    => $l->contact_phone ?: null,
            'email'    => $l->contact_email ?: null,
            'url'      => route('admin.leads-inbox.index', ['lead' => $l->id]),
        ];
    }

    public static function supplierItem(Supplier $s): array
    {
        return [
            'type'     => 'proveedor',
            'id'       => $s->id,
            'title'    => $s->company_name ?: ($s->contact_name ?: 'Proveedor #' . $s->id),
            'subtitle' => self::subtitle([$s->contact_name, $s->phone, $s->email]),
            'company'  => $s->company_name ?: null,
            'name'     => $s->contact_name ?: null,
            'phone'    => $s->phone ?: null,
            'email'    => $s->email ?: null,
            'url'      => route('admin.suppliers.information', $s->id),
        ];
    }
}
