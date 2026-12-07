<?php

namespace App\Services\Mail;

use App\Models\Mail\EmailMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Relaciona direcciones de correo con clientes, proveedores, leads y usuarios
 * internos, y busca contactos para autocompletar destinatarios.
 *
 * match(): coincidencia exacta por correo (clientes, proveedores y sus contactos,
 * leads, usuarios). Si no hay exacta, por dominio para clientes/proveedores
 * (nunca con dominios públicos como gmail/hotmail/outlook).
 */
class ContactMatcher
{
    public const PUBLIC_DOMAINS = [
        'gmail.com', 'googlemail.com', 'hotmail.com', 'hotmail.es', 'hotmail.com.mx', 'outlook.com', 'outlook.es',
        'live.com', 'live.com.mx', 'msn.com', 'yahoo.com', 'yahoo.com.mx', 'yahoo.es', 'icloud.com', 'me.com', 'mac.com',
        'aol.com', 'protonmail.com', 'proton.me', 'gmx.com', 'mail.com', 'zoho.com', 'prodigy.net.mx', 'yandex.com',
    ];

    /** @var array<string, array> caché por proceso */
    private array $cache = [];

    /** @var array<string, bool> */
    private array $columns = [];

    /**
     * @return array{customer_id:?int, supplier_id:?int, lead_id:?int, category:?string}
     */
    public function match(string $email): array
    {
        $email = mb_strtolower(trim($email));
        if (isset($this->cache[$email])) {
            return $this->cache[$email];
        }

        $res = ['customer_id' => null, 'supplier_id' => null, 'lead_id' => null, 'category' => null];
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $res;
        }

        // Usuario interno: no se liga a cliente/proveedor.
        if (DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $res['category'] = 'interno';

            return $this->cache[$email] = $res;
        }

        $res['customer_id'] = $this->customerByEmail($email);
        $res['supplier_id'] = $this->supplierByEmail($email);

        if ($this->hasColumn('leads', 'contact_email')) {
            $lead = DB::table('leads')->whereRaw('LOWER(contact_email) = ?', [$email])->orderByDesc('id')->first(['id', 'customer_id']);
            if ($lead) {
                $res['lead_id'] = (int) $lead->id;
                $res['customer_id'] ??= $lead->customer_id ? (int) $lead->customer_id : null;
            }
        }

        // Por dominio (empresa) si no hubo coincidencia exacta.
        $domain = Str::after($email, '@');
        if (! $res['customer_id'] && ! $res['supplier_id'] && ! $this->isPublicDomain($domain)) {
            $res['customer_id'] = $this->customerByDomain($domain);
            if (! $res['customer_id']) {
                $res['supplier_id'] = $this->supplierByDomain($domain);
            }
        }

        $res['category'] = match (true) {
            (bool) $res['customer_id'] => 'cliente',
            (bool) $res['supplier_id'] => 'proveedor',
            (bool) $res['lead_id']     => 'lead',
            default                    => null,
        };

        return $this->cache[$email] = $res;
    }

    /**
     * Contactos para autocompletar destinatarios.
     *
     * @return array<int, array{email:string, name:?string, type:string, id:?int, company:?string}>
     */
    public function search(string $q, int $limit = 10): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $per = max($limit * 3, 20);
        $rows = [];

        $custCols = ['id', 'first_name', 'last_name', 'email', 'company'];
        $customers = DB::table('customers')->whereNotNull('email')->where('email', '!=', '')
            ->where(fn ($w) => $w->where('email', 'like', $like)->orWhere('first_name', 'like', $like)
                ->orWhere('last_name', 'like', $like)->orWhere('company', 'like', $like)
                ->orWhereRaw("CONCAT(first_name, ' ', last_name) LIKE ?", [$like]))
            ->limit($per)->get($custCols);
        foreach ($customers as $c) {
            $rows[] = ['email' => $c->email, 'name' => trim($c->first_name . ' ' . $c->last_name) ?: null, 'type' => 'cliente', 'id' => (int) $c->id, 'company' => $c->company ?: null];
        }

        $suppliers = DB::table('suppliers')->whereNotNull('email')->where('email', '!=', '')
            ->where(fn ($w) => $w->where('email', 'like', $like)->orWhere('company_name', 'like', $like)->orWhere('contact_name', 'like', $like))
            ->limit($per)->get(['id', 'contact_name', 'company_name', 'email']);
        foreach ($suppliers as $s) {
            foreach (preg_split('/[;,\s]+/', (string) $s->email) as $e) {
                if (filter_var($e, FILTER_VALIDATE_EMAIL)) {
                    $rows[] = ['email' => $e, 'name' => $s->contact_name ?: $s->company_name, 'type' => 'proveedor', 'id' => (int) $s->id, 'company' => $s->company_name];
                }
            }
        }
        foreach ($this->supplierContacts($like, $per) as $sc) {
            $rows[] = $sc;
        }

        if ($this->hasColumn('leads', 'contact_email')) {
            $leads = DB::table('leads')->whereNotNull('contact_email')->where('contact_email', '!=', '')
                ->where(fn ($w) => $w->where('contact_email', 'like', $like)->orWhere('contact_name', 'like', $like)->orWhere('contact_company', 'like', $like))
                ->orderByDesc('id')->limit($per)->get(['id', 'contact_name', 'contact_company', 'contact_email']);
            foreach ($leads as $l) {
                $rows[] = ['email' => $l->contact_email, 'name' => $l->contact_name, 'type' => 'lead', 'id' => (int) $l->id, 'company' => $l->contact_company];
            }
        }

        // Direcciones ya usadas en el buzón (remitentes y destinatarios de enviados).
        $msgs = EmailMessage::query()->where(fn ($w) => $w->where('from_email', 'like', $like)->orWhere('from_name', 'like', $like))
            ->where('direction', 'in')->where('is_bounce', false)
            ->orderByDesc('id')->limit($per)->get(['from_email', 'from_name']);
        foreach ($msgs as $m) {
            $rows[] = ['email' => $m->from_email, 'name' => $m->from_name, 'type' => 'contacto', 'id' => null, 'company' => null];
        }
        $outs = EmailMessage::query()->where('direction', 'out')->where(fn ($w) => $w->where('to', 'like', $like)->orWhere('cc', 'like', $like))
            ->orderByDesc('id')->limit($per)->get(['to', 'cc']);
        foreach ($outs as $m) {
            foreach (array_merge((array) $m->to, (array) $m->cc) as $r) {
                if (! empty($r['email'])) {
                    $rows[] = ['email' => $r['email'], 'name' => $r['name'] ?? null, 'type' => 'contacto', 'id' => null, 'company' => null];
                }
            }
        }

        // Direcciones que ya rebotaron (buzón inexistente, p. ej. "facturacio@" mal
        // escrita): no se vuelven a sugerir como "contacto" usado antes.
        $bounced = $this->bouncedAddresses();

        // Deduplicar por correo (prioridad cliente > proveedor > lead > contacto) y ordenar por relevancia.
        $prio = ['cliente' => 0, 'proveedor' => 1, 'lead' => 2, 'contacto' => 3];
        $needle = $this->fold($q);
        $best = [];
        foreach ($rows as $r) {
            $email = mb_strtolower(trim((string) $r['email']));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $hay = $this->fold($email . ' ' . ($r['name'] ?? '') . ' ' . ($r['company'] ?? ''));
            if (! str_contains($hay, $needle)) {
                continue; // p. ej. correos de un JSON que coincidió por otra dirección
            }
            if (isset($bounced[$email])) {
                if ($r['type'] === 'contacto') {
                    continue;
                }
                $r['bounced'] = true; // cliente/proveedor/lead con correo que rebotó: se avisa en la sugerencia
            }
            $r['email'] = $email;
            $rank = $this->rank($needle, $email, (string) ($r['name'] ?? ''), (string) ($r['company'] ?? ''));
            $r['_k'] = [$rank, $prio[$r['type']] ?? 9];
            if (! isset($best[$email]) || $r['_k'] < $best[$email]['_k']) {
                // Conservar el nombre si la versión preferida no trae uno.
                $r['name'] = $r['name'] ?: ($best[$email]['name'] ?? null);
                $best[$email] = $r;
            }
        }

        usort($best, fn ($a, $b) => $a['_k'] <=> $b['_k'] ?: strcmp((string) $a['name'], (string) $b['name']));

        return array_map(function ($r) {
            unset($r['_k']);

            return $r;
        }, array_slice(array_values($best), 0, $limit));
    }

    public function isPublicDomain(string $domain): bool
    {
        return in_array(mb_strtolower($domain), self::PUBLIC_DOMAINS, true);
    }

    private function rank(string $needle, string $email, string $name, string $company): int
    {
        $n = $this->fold($name);
        $c = $this->fold($company);
        if ($email === $needle) {
            return 0;
        }
        if (str_starts_with($email, $needle) || str_starts_with($n, $needle)) {
            return 1;
        }
        if (preg_match('/\b' . preg_quote($needle, '/') . '/u', $n . ' ' . $c . ' ' . str_replace(['.', '_', '-'], ' ', $email))) {
            return 2;
        }

        return 3;
    }

    private function customerByEmail(string $email): ?int
    {
        $q = DB::table('customers')->where(function ($w) use ($email) {
            $w->whereRaw('LOWER(email) = ?', [$email]);
            if ($this->hasColumn('customers', 'contact_email')) {
                $w->orWhereRaw('LOWER(contact_email) = ?', [$email]);
            }
        });
        $id = $q->orderByDesc('id')->value('id');

        return $id ? (int) $id : null;
    }

    private function supplierByEmail(string $email): ?int
    {
        // El campo email del proveedor puede traer varios separados por coma.
        $candidates = DB::table('suppliers')->whereRaw('LOWER(email) LIKE ?', ['%' . addcslashes($email, '%_\\') . '%'])
            ->orderByDesc('id')->limit(20)->get(['id', 'email']);
        foreach ($candidates as $s) {
            $list = array_map(fn ($e) => mb_strtolower(trim($e)), preg_split('/[;,\s]+/', (string) $s->email));
            if (in_array($email, $list, true)) {
                return (int) $s->id;
            }
        }
        foreach (['supplier_contacts', 'suppliers_contacts'] as $t) {
            if ($this->hasColumn($t, 'email') && $this->hasColumn($t, 'supplier_id')) {
                $sid = DB::table($t)->whereRaw('LOWER(email) = ?', [$email])->value('supplier_id');
                if ($sid) {
                    return (int) $sid;
                }
            }
        }

        return null;
    }

    private function customerByDomain(string $domain): ?int
    {
        $id = DB::table('customers')->whereRaw('LOWER(email) LIKE ?', ['%@' . $domain])->orderByDesc('updated_at')->orderByDesc('id')->value('id');
        if (! $id && $this->hasColumn('customers', 'website')) {
            $id = DB::table('customers')->whereRaw('LOWER(website) LIKE ?', ['%' . $domain . '%'])->orderByDesc('id')->value('id');
        }

        return $id ? (int) $id : null;
    }

    private function supplierByDomain(string $domain): ?int
    {
        $id = DB::table('suppliers')->where(fn ($w) => $w->whereRaw('LOWER(email) LIKE ?', ['%@' . $domain . '%'])
            ->orWhereRaw('LOWER(website) LIKE ?', ['%' . $domain . '%']))->orderByDesc('id')->value('id');

        return $id ? (int) $id : null;
    }

    /** Contactos de proveedor si existe una tabla para ellos. */
    private function supplierContacts(string $like, int $limit): array
    {
        foreach (['supplier_contacts', 'suppliers_contacts'] as $t) {
            if (! $this->hasColumn($t, 'email') || ! $this->hasColumn($t, 'supplier_id')) {
                continue;
            }
            $nameCol = $this->hasColumn($t, 'name') ? 'name' : null;
            $rows = DB::table($t . ' as sc')->join('suppliers as s', 's.id', '=', 'sc.supplier_id')
                ->where(fn ($w) => $w->where('sc.email', 'like', $like)->when($nameCol, fn ($w) => $w->orWhere('sc.' . $nameCol, 'like', $like))->orWhere('s.company_name', 'like', $like))
                ->limit($limit)->get(array_filter(['sc.email', $nameCol ? 'sc.' . $nameCol . ' as cname' : null, 's.id', 's.company_name']));

            return $rows->map(fn ($r) => ['email' => $r->email, 'name' => $r->cname ?? $r->company_name, 'type' => 'proveedor', 'id' => (int) $r->id, 'company' => $r->company_name])->all();
        }

        return [];
    }

    private function hasColumn(string $table, string $column): bool
    {
        $k = $table . '.' . $column;

        return $this->columns[$k] ??= Schema::hasTable($table) && Schema::hasColumn($table, $column);
    }

    private function fold(string $s): string
    {
        return mb_strtolower(Str::ascii($s));
    }

    /**
     * Correos a los que un envío ya rebotó: destinatarios reportados en los avisos
     * de "no entregado" y envíos del sistema que fallaron. [correo => true]
     */
    public function bouncedAddresses(): array
    {
        $out = [];
        foreach (EmailMessage::query()->where('is_bounce', true)->whereNotNull('bounce_recipient')->pluck('bounce_recipient') as $e) {
            $out[mb_strtolower(trim((string) $e))] = true;
        }
        // Envíos del sistema con error 550 / buzón inexistente.
        EmailMessage::query()->where('direction', 'out')->where('send_status', 'failed')
            ->where(fn ($w) => $w->where('send_error', 'like', '%550%')->orWhere('send_error', 'like', '%undeliverable%')->orWhere('send_error', 'like', '%does not exist%'))
            ->get(['to', 'send_error'])
            ->each(function ($m) use (&$out) {
                foreach ((array) $m->to as $r) {
                    $e = mb_strtolower(trim((string) ($r['email'] ?? '')));
                    if ($e !== '' && str_contains(mb_strtolower((string) $m->send_error), $e)) {
                        $out[$e] = true;
                    }
                }
            });

        return $out;
    }
}
