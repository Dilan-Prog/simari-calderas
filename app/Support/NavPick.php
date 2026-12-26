<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;

/**
 * Directorios › Editar / Eliminar: «elige el registro» (aprobado en el Artifacts, 18 dic 2026).
 *
 * Por módulo aprobado: de dónde salen las filas de la lupa (F4), qué columnas lleva y a dónde
 * lleva el registro elegido. Editar abre la ficha en modo edición; Eliminar abre la ficha con
 * ?accion=eliminar y sap-shell.js dispara su propio «Eliminar» (con sus revisiones de dependencias).
 *
 * Claves = 'key' del módulo en config/admin_nav.php.
 */
class NavPick
{
    private const LIMIT = 500;

    /** @return array<string, array> */
    public static function defs(): array
    {
        $money = fn ($v, $cur = 'MXN') => '$' . number_format((float) $v, 2) . ($cur && $cur !== 'MXN' ? ' ' . $cur : '');
        $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d/m/Y') : '—';
        $yes = fn ($b, $on = 'Activo', $off = 'Inactivo') => $b ? $on : $off;
        $ucf = fn ($s) => $s ? mb_convert_case(str_replace('_', ' ', (string) $s), MB_CASE_TITLE) : '—';
        $who = fn ($c) => $c ? (trim((string) ($c->company ?? '')) ?: trim(($c->first_name ?? '') . ' ' . ($c->last_name ?? ''))) : null;

        $leads = [
            'model' => \App\Models\Lead::class, 'perm' => 'leads-inbox', 'noun' => ['lead', 'leads'], 'delPerm' => 'edit',
            'search' => ['contact_name', 'contact_company', 'contact_email', 'contact_phone'], 'order' => ['id', 'desc'],
            'cols' => [['id', 'Folio', '90px', 'mono'], ['name', 'Contacto'], ['company', 'Empresa'], ['status', 'Estatus', '120px']],
            'row' => fn ($m) => ['id' => $m->id, 'label' => $m->contact_name ?: 'Lead ' . $m->id, 'name' => $m->contact_name ?: '—', 'company' => $m->contact_company ?: '—', 'status' => $ucf($m->status)],
            'edit' => ['admin.leads-v2.edit', 'lead'], 'show' => ['admin.leads-v2.show', 'lead'],
        ];

        return [
            'products' => [
                'model' => \App\Models\Products::class, 'perm' => 'products', 'noun' => ['producto', 'productos'],
                'with' => ['brand:id,name'], 'search' => ['sku', 'name'], 'order' => ['sku', 'asc'],
                'cols' => [['sku', 'SKU', '120px', 'mono'], ['name', 'Nombre'], ['brand', 'Marca', '150px'], ['status', 'Estatus', '100px']],
                'row' => fn ($m) => ['id' => $m->id, 'label' => $m->name . ' (' . $m->sku . ')', 'sku' => $m->sku, 'name' => $m->name, 'brand' => optional($m->brand)->name ?: '—', 'status' => $yes($m->is_active), 'inactive' => ! $m->is_active],
                'edit' => ['admin.products-v2.show', 'id', ['modo' => 'editar']], 'show' => ['admin.products-v2.show', 'id'],
            ],
            'tasks' => [
                'model' => \App\Models\Task::class, 'perm' => null, 'noun' => ['tarea', 'tareas'],
                'search' => ['title', 'description'], 'order' => ['id', 'desc'],
                'cols' => [['id', 'Folio', '90px', 'mono'], ['title', 'Tarea'], ['due', 'Vence', '110px'], ['status', 'Estatus', '120px']],
                'row' => fn ($m) => ['id' => $m->id, 'label' => $m->title, 'title' => $m->title, 'due' => $date($m->due_at), 'status' => $ucf($m->status)],
                'edit' => ['admin.tasks-v2.edit', 'task'], 'show' => ['admin.tasks-v2.show', 'task'],
            ],
            'quotes' => [
                'model' => \App\Models\Quote::class, 'perm' => 'quotes', 'noun' => ['cotización', 'cotizaciones'],
                'with' => ['customer:id,company,first_name,last_name'], 'search' => ['quote_number', 'guest_company', 'guest_name'], 'order' => ['id', 'desc'],
                'cols' => [['number', 'Folio', '130px', 'mono'], ['client', 'Cliente'], ['total', 'Total', '130px', 'num'], ['status', 'Estatus', '110px']],
                'row' => fn ($m) => ['id' => $m->id, 'label' => $m->quote_number, 'number' => $m->quote_number, 'client' => $who($m->customer) ?: ($m->guest_company ?: ($m->guest_name ?: '—')), 'total' => $money($m->total, $m->currency), 'status' => $ucf($m->status)],
                'edit' => ['admin.quotes-v2.edit', 'quote'], 'show' => ['admin.quotes-v2.show', 'quote'],
            ],
            // Requisiciones: no se eliminan, se cancelan desde su lista (por eso solo Editar).
            'sales-orders' => [
                'model' => \App\Models\SalesOrder::class, 'perm' => 'sales-orders', 'noun' => ['requisición', 'requisiciones'], 'noDelete' => true,
                'with' => ['customer:id,company,first_name,last_name'], 'search' => ['order_number'], 'order' => ['id', 'desc'],
                'cols' => [['number', 'Folio', '130px', 'mono'], ['client', 'Cliente'], ['date', 'Fecha', '110px'], ['status', 'Estatus', '120px']],
                'row' => fn ($m) => ['id' => $m->id, 'label' => $m->order_number, 'number' => $m->order_number, 'client' => $who($m->customer) ?: '—', 'date' => $date($m->created_at), 'status' => $ucf($m->status)],
                'edit' => ['admin.orders-v2.edit', 'order'], 'show' => ['admin.orders-v2.show', 'order'],
            ],
            'payment-methods' => [
                'model' => \App\Models\PaymentMethod::class, 'perm' => 'payment-methods', 'noun' => ['método de pago', 'métodos de pago'],
                'search' => ['name', 'bank_name'], 'order' => ['sort_order', 'asc'],
                'cols' => [['name', 'Método'], ['type', 'Tipo', '190px'], ['status', 'Estatus', '100px']],
                'row' => fn ($m) => ['id' => $m->id, 'label' => $m->name, 'name' => $m->name, 'type' => \App\Http\Controllers\Backend\PaymentMethodsV2\PaymentMethodsData::TYPES[$m->type] ?? $ucf($m->type), 'status' => $yes($m->is_active), 'inactive' => ! $m->is_active],
                'edit' => ['admin.payment-methods-v2.edit', 'method'], 'show' => ['admin.payment-methods-v2.show', 'method'],
            ],
            'pipelines' => [
                'model' => \App\Models\Pipeline::class, 'perm' => 'pipeline', 'noun' => ['pipeline', 'pipelines'],
                'search' => ['name', 'channel'], 'order' => ['name', 'asc'],
                'cols' => [['name', 'Pipeline'], ['channel', 'Canal', '140px'], ['status', 'Estatus', '100px']],
                'row' => fn ($m) => ['id' => $m->id, 'label' => $m->name, 'name' => $m->name, 'channel' => $ucf($m->channel), 'status' => $yes($m->is_active), 'inactive' => ! $m->is_active],
                'edit' => ['admin.pipelines-v2.edit', 'pipeline'], 'show' => ['admin.pipelines-v2.show', 'pipeline'],
            ],
            'deals' => [
                'model' => \App\Models\Deal::class, 'perm' => 'deals', 'noun' => ['negocio', 'negocios'],
                'search' => ['folio', 'name', 'company_snapshot'], 'order' => ['id', 'desc'],
                'cols' => [['folio', 'Folio', '120px', 'mono'], ['name', 'Negocio'], ['amount', 'Monto', '130px', 'num'], ['status', 'Estatus', '110px']],
                'row' => fn ($m) => ['id' => $m->id, 'label' => $m->name, 'folio' => $m->folio ?: (string) $m->id, 'name' => $m->name, 'amount' => $money($m->amount, $m->currency), 'status' => $ucf($m->status)],
                'edit' => ['admin.deals-v2.edit', 'deal'], 'show' => ['admin.deals-v2.show', 'deal'],
            ],
            'leads-inbox' => $leads,
            'entrada' => $leads,
            'correo' => $leads,
            'quick-replies' => [
                'model' => \App\Models\LeadQuickReply::class, 'perm' => 'leads-inbox', 'noun' => ['respuesta', 'respuestas'], 'delPerm' => 'edit',
                'search' => ['name', 'body'], 'order' => ['sort_order', 'asc'],
                'cols' => [['name', 'Respuesta'], ['body', 'Texto'], ['status', 'Estatus', '100px']],
                'row' => fn ($m) => ['id' => $m->id, 'label' => $m->name, 'name' => $m->name, 'body' => \Illuminate\Support\Str::limit((string) $m->body, 80), 'status' => $yes($m->is_active, 'Activa', 'Inactiva'), 'inactive' => ! $m->is_active],
                'edit' => ['admin.leads-v2.quick-replies.edit', 'reply'], 'show' => ['admin.leads-v2.quick-replies.show', 'reply'],
            ],
            'clients' => [
                'model' => \App\Models\Customer::class, 'perm' => 'clients', 'noun' => ['cliente', 'clientes'],
                'search' => ['company', 'first_name', 'last_name', 'email', 'rfc'], 'order' => ['id', 'desc'],
                'cols' => [['id', 'Núm.', '80px', 'mono'], ['name', 'Cliente'], ['email', 'Correo', '220px'], ['status', 'Estatus', '100px']],
                'row' => fn ($m) => ['id' => $m->id, 'label' => $who($m) ?: 'Cliente ' . $m->id, 'name' => $who($m) ?: '—', 'email' => $m->email ?: '—', 'status' => $ucf($m->status)],
                'edit' => ['admin.clients-v2.show', 'customer', ['modo' => 'editar']], 'show' => ['admin.clients-v2.show', 'customer'],
            ],
            'audiences' => [
                'model' => \App\Models\Audience::class, 'perm' => 'audiences', 'noun' => ['audiencia', 'audiencias'],
                'search' => ['name', 'description'], 'order' => ['name', 'asc'],
                'cols' => [['name', 'Audiencia'], ['type', 'Tipo', '130px'], ['count', 'Registros', '100px', 'num']],
                'row' => fn ($m) => ['id' => $m->id, 'label' => $m->name, 'name' => $m->name, 'type' => $ucf($m->type), 'count' => number_format((int) $m->last_count)],
                'edit' => ['admin.audiences-v2.edit', 'audience'], 'show' => ['admin.audiences-v2.show', 'audience'],
            ],
            // Documentos de inventario: la misma pantalla edita y trae «Eliminar» (solo sin contabilizar).
            'inventory-docs' => [
                'model' => \App\Models\InventoryDocument::class, 'perm' => 'inventory', 'noun' => ['documento', 'documentos'],
                'search' => ['number', 'inv_reference', 'notes'], 'order' => ['id', 'desc'],
                'cols' => [['number', 'Documento', '140px', 'mono'], ['date', 'Fecha', '110px'], ['ref', 'Referencia'], ['status', 'Estatus', '120px']],
                'row' => fn ($m) => ['id' => $m->id, 'label' => $m->number, 'number' => $m->number, 'date' => $date($m->doc_date), 'ref' => $m->inv_reference ?: '—', 'status' => $ucf($m->status)],
                'edit' => ['admin.inventory.docs.edit', 'document'], 'show' => ['admin.inventory.docs.edit', 'document'],
            ],
            'receivables' => [
                'model' => \App\Models\Receivable::class, 'perm' => 'receivables', 'noun' => ['cuenta por cobrar', 'cuentas por cobrar'],
                'with' => ['customer:id,company,first_name,last_name'], 'search' => ['number'], 'order' => ['id', 'desc'],
                'cols' => [['number', 'Folio', '130px', 'mono'], ['client', 'Cliente'], ['balance', 'Saldo', '130px', 'num'], ['status', 'Estatus', '110px']],
                'row' => fn ($m) => ['id' => $m->id, 'label' => $m->number, 'number' => $m->number, 'client' => $who($m->customer) ?: '—', 'balance' => $money($m->balance, $m->currency), 'status' => $ucf($m->status)],
                'edit' => ['admin.receivables-v2.show', 'receivable', ['modo' => 'editar']], 'show' => ['admin.receivables-v2.show', 'receivable'],
            ],
            'payables' => [
                'model' => \App\Models\Payable::class, 'perm' => 'payables', 'noun' => ['cuenta por pagar', 'cuentas por pagar'],
                'with' => ['supplier:id,company_name'], 'search' => ['number', 'supplier_invoice'], 'order' => ['id', 'desc'],
                'cols' => [['number', 'Folio', '130px', 'mono'], ['supplier', 'Proveedor'], ['balance', 'Saldo', '130px', 'num'], ['status', 'Estatus', '110px']],
                'row' => fn ($m) => ['id' => $m->id, 'label' => $m->number, 'number' => $m->number, 'supplier' => optional($m->supplier)->company_name ?: '—', 'balance' => $money($m->balance, $m->currency), 'status' => $ucf($m->status)],
                'edit' => ['admin.payables-v2.edit', 'payable'], 'show' => ['admin.payables-v2.show', 'payable'],
            ],
            // Pagos: no se editan (se aplican, concilian o cancelan): solo Eliminar.
            'payments' => [
                'model' => \App\Models\Payment::class, 'perm' => 'payments', 'noun' => ['pago', 'pagos'], 'noEdit' => true,
                'search' => ['number', 'reference'], 'order' => ['id', 'desc'],
                'cols' => [['number', 'Folio', '130px', 'mono'], ['date', 'Fecha', '110px'], ['amount', 'Monto', '130px', 'num'], ['status', 'Estatus', '110px']],
                'row' => fn ($m) => ['id' => $m->id, 'label' => $m->number, 'number' => $m->number, 'date' => $date($m->payment_date), 'amount' => $money($m->amount, $m->currency), 'status' => $ucf($m->status)],
                'edit' => null, 'show' => ['admin.payments-v2.show', 'payment'],
            ],
        ];
    }

    public static function get(string $key): ?array
    {
        $d = self::defs()[$key] ?? null;
        if (! $d || ! class_exists($d['model'])) {
            return null;
        }

        return $d;
    }

    /** 'editar' | 'eliminar' disponibles para el módulo (rutas existentes y permiso). */
    public static function allows(string $key, string $accion, $user): bool
    {
        $d = self::get($key);
        if (! $d || ! $user) {
            return false;
        }
        $isEdit = $accion === 'editar';
        if ($isEdit ? ! empty($d['noEdit']) : ! empty($d['noDelete'])) {
            return false;
        }
        $target = $isEdit ? $d['edit'] : $d['show'];
        if (! $target || ! Route::has($target[0])) {
            return false;
        }
        if ($d['perm'] === null) {
            return true;
        }

        return $user->hasPermission($d['perm'], $isEdit ? 'edit' : ($d['delPerm'] ?? 'delete'));
    }

    /** Filas para la lupa (F4) más la URL a la que lleva cada una. */
    /** URL a la que lleva el registro elegido, con __ID__ en lugar del id (la pantalla la completa). */
    public static function goTemplate(string $key, string $accion): string
    {
        $d = self::get($key);
        $isEdit = $accion === 'editar';
        $target = $isEdit ? $d['edit'] : $d['show'];
        $extra = $isEdit ? ($target[2] ?? []) : ['accion' => 'eliminar'];

        return route($target[0], array_merge([$target[1] => '__ID__'], $extra));
    }

    public static function rows(string $key, string $accion, string $q = ''): array
    {
        $d = self::get($key);
        $isEdit = $accion === 'editar';
        $target = $isEdit ? $d['edit'] : $d['show'];
        $extra = $isEdit ? ($target[2] ?? []) : ['accion' => 'eliminar'];

        /** @var Builder $query */
        $query = $d['model']::query()->with($d['with'] ?? []);
        $q = trim($q);
        if ($q !== '') {
            $query->where(function (Builder $w) use ($d, $q) {
                foreach ($d['search'] as $col) {
                    $w->orWhere($col, 'like', '%' . $q . '%');
                }
                if (ctype_digit($q)) {
                    $w->orWhere($w->getModel()->getKeyName(), (int) $q);
                }
            });
        }
        [$col, $dir] = $d['order'];
        $total = (clone $query)->count();
        $rows = $query->orderBy($col, $dir)->limit(self::LIMIT)->get()->map(function (Model $m) use ($d, $target, $extra) {
            $r = ($d['row'])($m);
            $r['id'] = (string) $r['id'];
            $r['go'] = route($target[0], array_merge([$target[1] => $m->getKey()], $extra));
            // Fechas de solo lectura que la pantalla muestra arriba del campo (DD/MM/AAAA HH:mm).
            $r['created'] = $m->created_at ? $m->created_at->format('d/m/Y H:i') : null;
            $r['updated'] = $m->updated_at ? $m->updated_at->format('d/m/Y H:i') : null;

            return $r;
        })->values()->all();

        return [
            'columns' => array_map(fn ($c) => array_filter([
                'key' => $c[0], 'label' => $c[1], 'width' => $c[2] ?? null,
                'mono' => ($c[3] ?? null) === 'mono' ?: null, 'type' => ($c[3] ?? null) === 'num' ? 'number' : null,
                'status' => $c[0] === 'status' ?: null,
            ]), $d['cols']),
            'rows' => $rows,
            'serverSearch' => true,
            'meta' => [
                'title' => ($isEdit ? 'Editar ' : 'Eliminar ') . $d['noun'][0] . ' · Elige el registro',
                'noun' => $d['noun'],
                'placeholder' => 'Buscar ' . $d['noun'][1] . '…',
                'width' => '860px',
                'locked' => ['new' => 'Aquí solo se elige el registro.', 'edit' => 'Aquí solo se elige el registro.', 'toggle' => 'Aquí solo se elige el registro.'],
                'total' => $total,
            ],
        ];
    }
}
