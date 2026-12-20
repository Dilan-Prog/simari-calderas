<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Métodos de pago desde la lupa F4 de Finanzas (Pagos, CxC, CxP) — 19 dic 2026. Alta rápida (nombre, tipo y
 * descripción), editar, activar/desactivar y eliminar. Los datos bancarios y canales siguen en el módulo completo
 * (Configuración › Métodos de pago). Eliminar uno que ya usan pagos, pedidos o cobranza lo desactiva: borrarlo
 * dejaría esos registros sin método (la llave foránea pone null).
 * Respeta los permisos del módulo payment-methods (crear / editar / eliminar).
 */
class PaymentMethodCatalogController extends Controller
{
    public const TYPES = [
        'transferencia' => 'Transferencia', 'pasarela' => 'Pasarela de pago', 'referencia' => 'Referencia / depósito',
        'credito' => 'Crédito', 'digital' => 'Pago digital', 'otro' => 'Otro',
    ];

    /** Tablas que guardan payment_method_id (se revisan antes de eliminar). */
    private const USED_IN = ['payments', 'orders', 'store_orders', 'receivables', 'collection_activities', 'payables'];

    private static function can(?User $u, string $action): bool
    {
        return $u !== null && ((method_exists($u, 'isAdmin') && $u->isAdmin()) || $u->hasPermission('payment-methods', $action));
    }

    public static function row(PaymentMethod $m): array
    {
        return [
            'id' => (string) $m->id, 'label' => $m->name, 'name' => $m->name,
            'type' => $m->type, 'type_label' => self::TYPES[$m->type] ?? ucfirst((string) $m->type),
            'description' => $m->description,
            'status' => $m->is_active ? 'Activo' : 'Inactivo', 'inactive' => ! $m->is_active,
        ];
    }

    private static function fields(): array
    {
        $opts = [];
        foreach (self::TYPES as $v => $t) {
            $opts[] = ['v' => $v, 't' => $t];
        }

        return [
            ['key' => 'name', 'label' => 'Método de pago', 'required' => true, 'maxlength' => 100],
            ['key' => 'type', 'label' => 'Tipo', 'required' => true, 'options' => $opts],
            ['key' => 'description', 'label' => 'Descripción', 'maxlength' => 140],
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $u = $request->user();
        $create = self::can($u, 'create');
        $edit = self::can($u, 'edit');
        $delete = self::can($u, 'delete');
        $noPerm = 'No tienes permiso para esto en Métodos de pago.';
        $args = ['method' => 0];

        return response()->json(array_filter([
            'columns' => [
                ['key' => 'name', 'label' => 'Método de pago'],
                ['key' => 'type_label', 'label' => 'Tipo', 'width' => '170px'],
                ['key' => 'description', 'label' => 'Descripción'],
                ['key' => 'status', 'label' => 'Estatus', 'status' => true, 'width' => '92px'],
            ],
            'rows' => PaymentMethod::orderByDesc('is_active')->orderBy('sort_order')->orderBy('name')->get()->map(fn ($m) => self::row($m))->values(),
            'createUrl' => $create ? route('admin.sap-catalogs.payment-methods.store') : null,
            'allowCreate' => $create ?: null,
            'createFields' => $create ? self::fields() : null,
            'editUrl' => $edit ? route('admin.sap-catalogs.payment-methods.update', $args) : null,
            'editFields' => $edit ? self::fields() : null,
            'toggleUrl' => $edit ? route('admin.sap-catalogs.payment-methods.toggle', $args) : null,
            'deleteUrl' => $delete ? route('admin.sap-catalogs.payment-methods.destroy', $args) : null,
            'meta' => array_filter([
                'title' => 'Seleccionar método de pago', 'noun' => ['método de pago', 'métodos de pago'], 'width' => '820px',
                'placeholder' => 'Buscar por método, tipo o descripción…',
                'locked' => ($create && $edit) ? null : array_filter(['new' => $create ? null : $noPerm, 'edit' => $edit ? null : $noPerm, 'toggle' => $edit ? null : $noPerm]),
            ]),
        ], fn ($v) => $v !== null));
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(self::can($request->user(), 'create'), 403, 'No tienes permiso para crear métodos de pago.');
        $data = $this->validated($request);
        $m = PaymentMethod::create($data + ['is_active' => true, 'sort_order' => (int) PaymentMethod::max('sort_order') + 1]);

        return response()->json(['ok' => true, 'row' => self::row($m), 'message' => 'Se creó «' . $m->name . '».']);
    }

    public function update(Request $request, int $method): JsonResponse
    {
        abort_unless(self::can($request->user(), 'edit'), 403, 'No tienes permiso para editar métodos de pago.');
        $m = PaymentMethod::findOrFail($method);
        $data = $this->validated($request, $m->id);
        if (($data['type'] ?? $m->type) !== $m->type) {
            $data['details'] = null;   // como el módulo completo: los datos del tipo anterior ya no aplican
        }
        $m->update($data);

        return response()->json(['ok' => true, 'row' => self::row($m), 'message' => 'Se guardó «' . $m->name . '».']);
    }

    public function toggle(Request $request, int $method): JsonResponse
    {
        abort_unless(self::can($request->user(), 'edit'), 403, 'No tienes permiso para editar métodos de pago.');
        $m = PaymentMethod::findOrFail($method);
        $m->update(['is_active' => ! $m->is_active]);

        return response()->json(['ok' => true, 'row' => self::row($m)]);
    }

    public function destroy(Request $request, int $method): JsonResponse
    {
        abort_unless(self::can($request->user(), 'delete'), 403, 'No tienes permiso para eliminar métodos de pago.');
        $m = PaymentMethod::findOrFail($method);
        $uses = 0;
        foreach (self::USED_IN as $t) {
            if (Schema::hasTable($t) && Schema::hasColumn($t, 'payment_method_id')) {
                $uses += DB::table($t)->where('payment_method_id', $m->id)->count();
            }
        }
        if ($uses > 0) {
            $m->update(['is_active' => false]);

            return response()->json(['ok' => true, 'deleted' => false, 'message' => '«' . $m->name . '» se usa en ' . $uses . ' registro(s): no se elimina, quedó desactivado.']);
        }
        $name = $m->name;
        $m->delete();

        return response()->json(['ok' => true, 'deleted' => true, 'message' => 'Se eliminó «' . $name . '».']);
    }

    private function validated(Request $request, ?int $ignore = null): array
    {
        $request->merge(['name' => preg_replace('/\s+/u', ' ', trim((string) $request->input('name')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', function ($a, $v, $fail) use ($ignore) {
                if (PaymentMethod::whereRaw('LOWER(name) = ?', [mb_strtolower($v)])->when($ignore, fn ($q) => $q->where('id', '<>', $ignore))->exists()) {
                    $fail('Ya existe un método de pago con ese nombre.');
                }
            }],
            'type' => ['required', 'in:' . implode(',', array_keys(self::TYPES))],
            'description' => ['nullable', 'string', 'max:140'],
        ], ['name.required' => 'Escribe el nombre del método de pago.', 'type.required' => 'Elige el tipo.']);
        $data['description'] = ($data['description'] ?? '') !== '' ? $data['description'] : null;

        return $data;
    }
}
