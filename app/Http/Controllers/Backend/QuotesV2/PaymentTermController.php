<?php

namespace App\Http\Controllers\Backend\QuotesV2;

use App\Http\Controllers\Controller;
use App\Models\QuotePaymentTerm;
use App\Models\User;
use App\Support\QuoteCatalogs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Forma de pago desde la ayuda F4 de Cotizaciones v2: Crear / Editar / Eliminar / Activar-Desactivar (mismo
 * patrón que WarrantyController). La cotización guarda el TEXTO de la forma de pago, por eso la fila de la ayuda
 * usa el nombre como id (es lo que el campo pone en quotes.payment_terms) y estas rutas reciben {term} = nombre
 * (o el id numérico). Renombrar, desactivar o eliminar no reescribe las cotizaciones que ya la usan.
 * advance_percent (0-100, opcional): anticipo que implica; al elegirla, la cotización llena «Anticipo».
 * Lo administran quienes crean o editan cotizaciones (el administrador siempre).
 */
class PaymentTermController extends Controller
{
    /** min(quotes.payment_terms varchar 500 / regla max:500, 191 del índice único). */
    public const MAX = 191;

    public static function canManage(?User $user): bool
    {
        return $user !== null && ($user->hasPermission('quotes', 'create') || $user->hasPermission('quotes', 'edit'));
    }

    public static function row(QuotePaymentTerm $t): array
    {
        $std = self::isStandard($t->name);

        return array_filter([
            'id' => $t->name, 'label' => $t->name, 'name' => $t->name, 'key' => $t->id,
            'advance_percent' => $t->advance_percent,
            'advance' => $t->advance_percent !== null ? $t->advance_percent . ' %' : '—',
            'status' => $t->is_active ? 'Activo' : 'Inactivo', 'inactive' => ! $t->is_active,
            'origin' => $std ? 'Estándar' : 'Creada',
            // La ayuda F4 no arma la eliminación de las estándar: explica que solo se desactivan.
            'inUse' => $std ? 'Forma de pago estándar: no se elimina; puedes desactivarla.' : null,
        ], fn ($v) => $v !== null);
    }

    /** Las formas de pago estándar (QuoteCatalogs::PAYMENT_TERMS) no se eliminan; las creadas por el usuario sí. */
    public static function isStandard(string $name): bool
    {
        return in_array(mb_strtolower($name), array_map('mb_strtolower', array_keys(QuoteCatalogs::PAYMENT_TERMS)), true);
    }

    private function resolve(string $term): QuotePaymentTerm
    {
        abort_unless(QuotePaymentTerm::tableExists(), 404, 'Falta correr las migraciones (quote_payment_terms).');
        $t = QuotePaymentTerm::where('name', $term)->first();
        if (! $t && ctype_digit($term)) {
            $t = QuotePaymentTerm::find((int) $term);
        }
        abort_unless($t !== null, 404, 'No se encontró la forma de pago.');

        return $t;
    }

    private function validated(Request $request, ?QuotePaymentTerm $ignore = null): array
    {
        $adv = trim((string) $request->input('advance_percent'));
        $request->merge([
            'name' => preg_replace('/\s+/u', ' ', trim((string) $request->input('name'))),
            'advance_percent' => $adv === '' ? null : $adv,
        ]);

        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:' . self::MAX, 'not_regex:/[\/\\\\]/',
                function ($attr, $value, $fail) use ($ignore) {
                    $dupe = QuotePaymentTerm::whereRaw('LOWER(name) = ?', [mb_strtolower((string) $value)])
                        ->when($ignore, fn ($q) => $q->where('id', '<>', $ignore->id))->exists();
                    if ($dupe) {
                        $fail('Ya existe una forma de pago con ese nombre.');
                    }
                },
            ],
            'advance_percent' => ['nullable', 'regex:/^\d{1,3}$/', 'integer', 'between:0,100'],
        ], [
            'name.required' => 'Escribe la forma de pago (p. ej. Crédito a 60 días).',
            'name.max' => 'La forma de pago admite hasta ' . self::MAX . ' caracteres.',
            'name.not_regex' => 'La forma de pago no puede llevar diagonales (/ o \\).',
            'advance_percent.regex' => 'El anticipo es un número entero de 0 a 100 (sin %).',
            'advance_percent.integer' => 'El anticipo es un número entero de 0 a 100 (sin %).',
            'advance_percent.between' => 'El anticipo va de 0 a 100 %.',
        ]);
        $data['advance_percent'] = $data['advance_percent'] === null ? null : (int) $data['advance_percent'];

        return $data;
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(self::canManage($request->user()), 403);
        abort_unless(QuotePaymentTerm::tableExists(), 409, 'Falta correr las migraciones (quote_payment_terms).');
        $data = $this->validated($request);
        $t = QuotePaymentTerm::create([
            'name' => $data['name'], 'advance_percent' => $data['advance_percent'], 'is_active' => true,
            'sort_order' => ((int) QuotePaymentTerm::max('sort_order')) + 10,
        ]);

        return response()->json(['row' => self::row($t), 'message' => "Forma de pago «{$t->name}» creada."], 201);
    }

    public function update(Request $request, string $term): JsonResponse
    {
        abort_unless(self::canManage($request->user()), 403);
        $t = $this->resolve($term);
        $data = $this->validated($request, $t);
        $t->update(['name' => $data['name'], 'advance_percent' => $data['advance_percent']]);

        return response()->json(['row' => self::row($t->fresh()), 'message' => 'Forma de pago actualizada.']);
    }

    /**
     * Elimina una forma de pago creada por el usuario (las estándar solo se desactivan). Las cotizaciones guardan
     * el texto, así que las que ya la usan la conservan.
     */
    public function destroy(Request $request, string $term): JsonResponse
    {
        abort_unless(self::canManage($request->user()), 403);
        $t = $this->resolve($term);
        if (self::isStandard($t->name)) {
            return response()->json(['message' => "«{$t->name}» es una forma de pago estándar: no se elimina, puedes desactivarla."], 422);
        }
        $name = $t->name;
        $t->delete();

        return response()->json(['deleted' => true, 'message' => "Forma de pago «{$name}» eliminada. Las cotizaciones que ya la usan la conservan."]);
    }

    public function toggle(Request $request, string $term): JsonResponse
    {
        abort_unless(self::canManage($request->user()), 403);
        $t = $this->resolve($term);
        $t->update(['is_active' => ! $t->is_active]);

        return response()->json(['row' => self::row($t->fresh()), 'message' => $t->is_active ? 'Forma de pago activada.' : 'Forma de pago desactivada.']);
    }
}
