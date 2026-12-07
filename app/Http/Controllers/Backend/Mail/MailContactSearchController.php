<?php

namespace App\Http\Controllers\Backend\Mail;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Autocompletado de destinatarios (Para / CC / CCO) y del selector «Ligar a cliente/proveedor/lead».
 * Usa App\Services\Mail\ContactMatcher::search (módulo CORE) y agrupa por tipo:
 * Clientes, Proveedores, Prospectos y Contactos (direcciones que ya escribieron al buzón).
 *
 * GET admin.emails.contacts?q=texto[&types=cliente,proveedor,lead]
 */
class MailContactSearchController extends Controller
{
    public const MATCHER = 'App\\Services\\Mail\\ContactMatcher';

    public const GROUPS = [
        'cliente'   => 'Clientes',
        'proveedor' => 'Proveedores',
        'lead'      => 'Prospectos',
        'contacto'  => 'Contactos',
    ];

    public function __invoke(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['q' => $q, 'groups' => [], 'items' => []]);
        }
        $q = mb_substr($q, 0, 100);
        $limit = max(1, min(25, (int) $request->query('limit', 12)));

        $items = (class_exists(self::MATCHER) || app()->bound(self::MATCHER))
            ? (array) app(self::MATCHER)->search($q, $limit)
            : $this->fallback($q, $limit);

        $types = array_filter(explode(',', (string) $request->query('types', '')));
        $clean = [];
        foreach ($items as $it) {
            $it = (array) $it;
            $type = (string) ($it['type'] ?? 'contacto');
            $type = isset(self::GROUPS[$type]) ? $type : 'contacto';
            if ($types && ! in_array($type, $types, true)) {
                continue;
            }
            $clean[] = [
                'email'   => (string) ($it['email'] ?? ''),
                'name'    => (string) ($it['name'] ?? ''),
                'type'    => $type,
                'id'      => isset($it['id']) ? (int) $it['id'] : null,
                'company' => (string) ($it['company'] ?? ''),
            ];
        }

        $groups = [];
        foreach (self::GROUPS as $type => $label) {
            $rows = array_values(array_filter($clean, fn ($r) => $r['type'] === $type));
            if ($rows) {
                $groups[] = ['type' => $type, 'label' => $label, 'items' => $rows];
            }
        }

        return response()->json(['q' => $q, 'groups' => $groups, 'items' => $clean]);
    }

    /** Respaldo mientras no exista ContactMatcher: búsqueda simple en clientes, proveedores y leads. */
    private function fallback(string $q, int $limit): array
    {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $out = [];
        foreach (Customer::query()->whereNotNull('email')->where(fn ($w) => $w->where('email', 'like', $like)->orWhere('first_name', 'like', $like)
            ->orWhere('last_name', 'like', $like)->orWhere('company', 'like', $like))->limit($limit)->get(['id', 'first_name', 'last_name', 'email', 'company']) as $c) {
            $out[] = ['email' => $c->email, 'name' => trim($c->first_name . ' ' . $c->last_name), 'type' => 'cliente', 'id' => $c->id, 'company' => $c->company];
        }
        foreach (Supplier::query()->whereNotNull('email')->where(fn ($w) => $w->where('email', 'like', $like)->orWhere('company_name', 'like', $like)
            ->orWhere('contact_name', 'like', $like))->limit($limit)->get(['id', 'company_name', 'contact_name', 'email']) as $s) {
            $out[] = ['email' => $s->email, 'name' => $s->contact_name ?: $s->company_name, 'type' => 'proveedor', 'id' => $s->id, 'company' => $s->company_name];
        }
        foreach (Lead::query()->whereNotNull('contact_email')->where(fn ($w) => $w->where('contact_email', 'like', $like)->orWhere('contact_name', 'like', $like)
            ->orWhere('contact_company', 'like', $like))->limit($limit)->get(['id', 'contact_name', 'contact_email', 'contact_company']) as $l) {
            $out[] = ['email' => $l->contact_email, 'name' => (string) $l->contact_name, 'type' => 'lead', 'id' => $l->id, 'company' => $l->contact_company];
        }

        return array_slice($out, 0, $limit * 2);
    }
}
