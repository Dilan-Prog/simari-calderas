<?php

namespace App\Http\Controllers\Backend\QuotesV2;

use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Models\QuoteOrigin;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Origen de la cotización desde la ayuda F4 de Cotizaciones v2 (pestaña Seguimiento):
 * Crear / Editar / Activar-Desactivar / Eliminar, mismo patrón que WarrantyController.
 * La cotización guarda el id (quotes.quote_origin_id). Un origen con cotizaciones no se elimina: se desactiva.
 * Lo administran quienes crean o editan cotizaciones (el administrador siempre).
 */
class QuoteOriginController extends Controller
{
    public static function canManage(?User $user): bool
    {
        return $user !== null && ($user->hasPermission('quotes', 'create') || $user->hasPermission('quotes', 'edit'));
    }

    /** Cotizaciones por origen (para la columna y para bloquear la baja). */
    public static function counts(): array
    {
        return Quote::query()->whereNotNull('quote_origin_id')->selectRaw('quote_origin_id, COUNT(*) c')
            ->groupBy('quote_origin_id')->pluck('c', 'quote_origin_id')->map(fn ($c) => (int) $c)->all();
    }

    public static function row(QuoteOrigin $o, ?int $quotes = null): array
    {
        $quotes ??= Quote::where('quote_origin_id', $o->id)->count();

        return array_filter([
            'id' => $o->id, 'label' => $o->label(), 'code' => $o->code, 'name' => $o->name,
            'group' => $o->group, 'description' => $o->description, 'quotes' => $quotes,
            'status' => $o->is_active ? 'Activo' : 'Inactivo', 'inactive' => ! $o->is_active,
            'inUse' => $quotes > 0 ? "«{$o->name}» tiene {$quotes} " . ($quotes === 1 ? 'cotización' : 'cotizaciones') . ': no se puede eliminar, solo desactivar.' : null,
        ], fn ($v) => $v !== null);
    }

    /** Campos del formulario de la lupa (ID solo lectura: se asigna solo). */
    public static function fields(): array
    {
        return [
            ['key' => 'code', 'label' => 'ID', 'readonly' => true],
            ['key' => 'name', 'label' => 'Origen', 'required' => true, 'maxlength' => 60],
            ['key' => 'group', 'label' => 'Grupo', 'required' => true, 'options' => array_map(fn ($g) => ['v' => $g, 't' => $g], QuoteOrigin::GROUPS)],
            ['key' => 'description', 'label' => 'Descripción', 'maxlength' => 160],
        ];
    }

    private function resolve(string $origin): QuoteOrigin
    {
        abort_unless(QuoteOrigin::tableExists(), 404, 'Falta correr las migraciones (quote_origins).');

        return QuoteOrigin::findOrFail((int) $origin);
    }

    private function validated(Request $request, ?QuoteOrigin $ignore = null): array
    {
        $request->merge([
            'name' => preg_replace('/\s+/u', ' ', trim((string) $request->input('name'))),
            'description' => trim((string) $request->input('description')) ?: null,
        ]);

        return $request->validate([
            'name' => [
                'required', 'string', 'max:60',
                function ($attr, $value, $fail) use ($ignore) {
                    $dupe = QuoteOrigin::whereRaw('LOWER(name) = ?', [mb_strtolower((string) $value)])
                        ->when($ignore, fn ($q) => $q->where('id', '<>', $ignore->id))->exists();
                    if ($dupe) {
                        $fail('Ya existe un origen con ese nombre.');
                    }
                },
            ],
            'group' => ['required', Rule::in(QuoteOrigin::GROUPS)],
            'description' => ['nullable', 'string', 'max:160'],
        ], [
            'name.required' => 'Escribe el origen (p. ej. Tienda en línea).',
            'name.max' => 'El origen admite hasta 60 caracteres.',
            'group.required' => 'Elige el grupo del origen.',
            'group.in' => 'Elige un grupo de la lista.',
            'description.max' => 'La descripción admite hasta 160 caracteres.',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(self::canManage($request->user()), 403);
        abort_unless(QuoteOrigin::tableExists(), 409, 'Falta correr las migraciones (quote_origins).');
        $data = $this->validated($request);
        $o = QuoteOrigin::create($data + [
            'code' => 'ORG-TMP', 'is_active' => true,
            'sort_order' => ((int) QuoteOrigin::max('sort_order')) + 10,
        ]);

        return response()->json(['row' => self::row($o->fresh(), 0), 'message' => "Origen «{$o->name}» creado ({$o->fresh()->code})."], 201);
    }

    public function update(Request $request, string $origin): JsonResponse
    {
        abort_unless(self::canManage($request->user()), 403);
        $o = $this->resolve($origin);
        $o->update($this->validated($request, $o));

        return response()->json(['row' => self::row($o->fresh()), 'message' => 'Origen actualizado.']);
    }

    public function toggle(Request $request, string $origin): JsonResponse
    {
        abort_unless(self::canManage($request->user()), 403);
        $o = $this->resolve($origin);
        $o->update(['is_active' => ! $o->is_active]);

        return response()->json(['row' => self::row($o->fresh()), 'message' => $o->is_active ? 'Origen activado.' : 'Origen desactivado.']);
    }

    /** Solo si ninguna cotización lo usa; si no, se desactiva. */
    public function destroy(Request $request, string $origin): JsonResponse
    {
        abort_unless(self::canManage($request->user()), 403);
        $o = $this->resolve($origin);
        $n = Quote::where('quote_origin_id', $o->id)->count();
        if ($n > 0) {
            return response()->json(['deleted' => false, 'message' => "«{$o->name}» tiene {$n} " . ($n === 1 ? 'cotización' : 'cotizaciones') . ': no se puede eliminar, solo desactivar.'], 422);
        }
        $name = $o->name;
        $o->delete();

        return response()->json(['deleted' => true, 'message' => "Origen «{$name}» eliminado."]);
    }
}
