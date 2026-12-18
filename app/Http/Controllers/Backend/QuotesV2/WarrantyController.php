<?php

namespace App\Http\Controllers\Backend\QuotesV2;

use App\Http\Controllers\Controller;
use App\Models\QuoteWarranty;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Garantía desde la ayuda F4 de Cotizaciones v2: Crear / Editar / Activar-Desactivar (mismo patrón que
 * ServiceTypeController). La cotización guarda el TEXTO de la garantía, por eso la fila de la ayuda usa el
 * nombre como id (es lo que el campo pone en quotes.warranty) y estas rutas reciben {warranty} = nombre
 * (o el id numérico). Renombrar o desactivar no reescribe las cotizaciones que ya la usan.
 * Lo administran quienes crean o editan cotizaciones (el administrador siempre).
 */
class WarrantyController extends Controller
{
    /** Igual que quotes.warranty (varchar 60) y la regla de guardado de la cotización (max:60). */
    public const MAX = 60;

    public static function canManage(?User $user): bool
    {
        return $user !== null && ($user->hasPermission('quotes', 'create') || $user->hasPermission('quotes', 'edit'));
    }

    public static function row(QuoteWarranty $w): array
    {
        $std = self::isStandard($w->name);

        return array_filter([
            'id' => $w->name, 'label' => $w->name, 'name' => $w->name, 'key' => $w->id,
            'status' => $w->is_active ? 'Activo' : 'Inactivo', 'inactive' => ! $w->is_active,
            'origin' => $std ? 'Estándar' : 'Creada',
            // La ayuda F4 no arma la eliminación de las estándar: explica que solo se desactivan.
            'inUse' => $std ? 'Garantía estándar: no se elimina; puedes desactivarla.' : null,
        ], fn ($v) => $v !== null);
    }

    /** Las garantías estándar (QuoteCatalogs::WARRANTIES) no se eliminan; las creadas por el usuario sí. */
    public static function isStandard(string $name): bool
    {
        return in_array(mb_strtolower($name), array_map('mb_strtolower', array_values(\App\Support\QuoteCatalogs::WARRANTIES)), true);
    }

    private function resolve(string $warranty): QuoteWarranty
    {
        abort_unless(QuoteWarranty::tableExists(), 404, 'Falta correr las migraciones (quote_warranties).');
        $w = QuoteWarranty::where('name', $warranty)->first();
        if (! $w && ctype_digit($warranty)) {
            $w = QuoteWarranty::find((int) $warranty);
        }
        abort_unless($w !== null, 404, 'No se encontró la garantía.');

        return $w;
    }

    private function validated(Request $request, ?QuoteWarranty $ignore = null): array
    {
        $request->merge(['name' => preg_replace('/\s+/u', ' ', trim((string) $request->input('name')))]);

        return $request->validate([
            'name' => [
                'required', 'string', 'max:' . self::MAX, 'not_regex:/[\/\\\\]/',
                function ($attr, $value, $fail) use ($ignore) {
                    $dupe = QuoteWarranty::whereRaw('LOWER(name) = ?', [mb_strtolower((string) $value)])
                        ->when($ignore, fn ($q) => $q->where('id', '<>', $ignore->id))->exists();
                    if ($dupe) {
                        $fail('Ya existe una garantía con ese nombre.');
                    }
                },
            ],
        ], [
            'name.required' => 'Escribe la garantía (p. ej. 36 meses).',
            'name.max' => 'La garantía admite hasta ' . self::MAX . ' caracteres.',
            'name.not_regex' => 'La garantía no puede llevar diagonales (/ o \\).',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(self::canManage($request->user()), 403);
        abort_unless(QuoteWarranty::tableExists(), 409, 'Falta correr las migraciones (quote_warranties).');
        $data = $this->validated($request);
        $w = QuoteWarranty::create([
            'name' => $data['name'], 'is_active' => true,
            'sort_order' => ((int) QuoteWarranty::max('sort_order')) + 10,
        ]);

        return response()->json(['row' => self::row($w), 'message' => "Garantía «{$w->name}» creada."], 201);
    }

    public function update(Request $request, string $warranty): JsonResponse
    {
        abort_unless(self::canManage($request->user()), 403);
        $w = $this->resolve($warranty);
        $data = $this->validated($request, $w);
        $w->update(['name' => $data['name']]);

        return response()->json(['row' => self::row($w->fresh()), 'message' => 'Garantía actualizada.']);
    }

    /**
     * Elimina una garantía creada por el usuario (las estándar solo se desactivan). Las cotizaciones guardan el
     * texto, así que las que ya la usan la conservan.
     */
    public function destroy(Request $request, string $warranty): JsonResponse
    {
        abort_unless(self::canManage($request->user()), 403);
        $w = $this->resolve($warranty);
        if (self::isStandard($w->name)) {
            return response()->json(['message' => "«{$w->name}» es una garantía estándar: no se elimina, puedes desactivarla."], 422);
        }
        $name = $w->name;
        $w->delete();

        return response()->json(['deleted' => true, 'message' => "Garantía «{$name}» eliminada. Las cotizaciones que ya la usan la conservan."]);
    }

    public function toggle(Request $request, string $warranty): JsonResponse
    {
        abort_unless(self::canManage($request->user()), 403);
        $w = $this->resolve($warranty);
        $w->update(['is_active' => ! $w->is_active]);

        return response()->json(['row' => self::row($w->fresh()), 'message' => $w->is_active ? 'Garantía activada.' : 'Garantía desactivada.']);
    }
}
