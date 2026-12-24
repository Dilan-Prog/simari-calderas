<?php

namespace App\Http\Controllers\Backend;

use App\Http\Controllers\Controller;
use App\Models\SapCatalogOption;
use App\Support\SapCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Catálogos editables de las lupas F4 (19 dic 2026, ver App\Support\SapCatalog): la ayuda F4 de Cotizaciones y
 * Finanzas los lee (GET) y desde su barra se crean, editan, activan/desactivan y eliminan.
 * {option} es el CÓDIGO de la opción (lo que guardan los documentos).
 */
class SapCatalogController extends Controller
{
    public function index(Request $request, string $catalog): JsonResponse
    {
        abort_unless(SapCatalog::exists($catalog), 404);

        return response()->json(SapCatalog::f4($catalog, $request));
    }

    public function store(Request $request, string $catalog): JsonResponse
    {
        $this->guard($request, $catalog);
        $data = $this->validated($request, $catalog);
        $max = (int) SapCatalogOption::of($catalog)->max('sort_order');
        $o = SapCatalogOption::create($data + ['catalog' => $catalog, 'is_standard' => false, 'is_active' => true, 'sort_order' => $max + 10]);

        return response()->json(['ok' => true, 'row' => SapCatalog::row($catalog, $o), 'message' => 'Se creó «' . $o->name . '».']);
    }

    public function update(Request $request, string $catalog, string $option): JsonResponse
    {
        $this->guard($request, $catalog);
        $o = $this->resolve($catalog, $option);
        $data = $this->validated($request, $catalog, $o);
        if ($o->is_standard) {
            unset($data['code']);   // la clave estándar no cambia: los documentos la guardan
        } elseif ($data['code'] !== $o->code) {
            $this->assertUnitFree($catalog, $o, 'code');
        }
        $o->update($data);

        return response()->json(['ok' => true, 'row' => SapCatalog::row($catalog, $o->fresh()), 'message' => 'Se guardó «' . $o->name . '».']);
    }

    public function toggle(Request $request, string $catalog, string $option): JsonResponse
    {
        $this->guard($request, $catalog);
        $o = $this->resolve($catalog, $option);
        abort_if($o->is_active && $this->isDefaultUnit($catalog, $o), 422, self::DEFAULT_UNIT_MSG);
        $o->update(['is_active' => ! $o->is_active]);

        return response()->json(['ok' => true, 'row' => SapCatalog::row($catalog, $o), 'message' => '«' . $o->name . '» ' . ($o->is_active ? 'activado.' : 'desactivado.')]);
    }

    public function destroy(Request $request, string $catalog, string $option): JsonResponse
    {
        $this->guard($request, $catalog);
        $o = $this->resolve($catalog, $option);
        abort_if($this->isDefaultUnit($catalog, $o), 422, self::DEFAULT_UNIT_MSG);
        if ($o->is_standard) {
            $o->update(['is_active' => false]);

            return response()->json(['ok' => true, 'deleted' => false, 'message' => '«' . $o->name . '» es estándar del sistema: no se elimina, quedó desactivado.']);
        }
        $this->assertUnitFree($catalog, $o, 'option');
        $name = $o->name;
        $o->delete();

        return response()->json(['ok' => true, 'deleted' => true, 'message' => 'Se eliminó «' . $name . '». Los documentos que ya la usaban conservan su clave.']);
    }

    public static function canEditRate(?\App\Models\User $u): bool
    {
        return $u !== null && ((method_exists($u, 'isAdmin') && $u->isAdmin()) || $u->hasPermission('settings', 'edit'));
    }

    /** ✎ de la lupa Moneda: cambia el tipo de cambio USD → MXN predeterminado. MXN es la base y no se edita. */
    public function currencyRate(Request $request, string $currency): JsonResponse
    {
        abort_unless(self::canEditRate($request->user()), 403, 'Cambiar el tipo de cambio pide permiso de editar en Configuración.');
        if (strtoupper($currency) !== 'USD') {
            throw ValidationException::withMessages(['fx' => 'MXN es la moneda base (1.00): no tiene tipo de cambio que editar.']);
        }
        $request->merge(['fx' => str_replace([',', ' ', '$'], '', (string) $request->input('fx'))]);
        $data = $request->validate(['fx' => ['required', 'numeric', 'gt:0', 'max:9999']], [
            'fx.required' => 'Escribe el tipo de cambio.', 'fx.numeric' => 'El tipo de cambio es un número (p. ej. 17.50).',
            'fx.gt' => 'El tipo de cambio debe ser mayor a 0.', 'fx.max' => 'El tipo de cambio es demasiado alto.',
        ]);
        \App\Models\Setting::set('ecommerce.usd_to_mxn_rate', (string) round((float) $data['fx'], 4), $request->user()?->id);

        return response()->json(['ok' => true, 'message' => 'Tipo de cambio USD actualizado a ' . number_format((float) $data['fx'], 2) . ' MXN.']);
    }

    private function guard(Request $request, string $catalog): void
    {
        abort_unless(SapCatalog::exists($catalog), 404);
        abort_unless(SapCatalogOption::tableExists(), 409, 'Falta correr la migración del catálogo (sap_catalog_options).');
        abort_if(! empty(SapCatalog::defs()[$catalog]['base']) && ! SapCatalog::hasBase(), 409, 'Falta correr la migración de tipos de pago.');
        abort_unless(SapCatalog::canManage($request->user(), $catalog), 403, 'No tienes permiso para cambiar este catálogo.');
        SapCatalog::ensureSeeded($catalog);
    }

    private const DEFAULT_UNIT_MSG = '«Pieza» es la unidad predeterminada de los productos: no se desactiva ni se elimina.';

    private function isDefaultUnit(string $catalog, SapCatalogOption $o): bool
    {
        return $catalog === 'stock-units' && $o->code === SapCatalog::DEFAULT_STOCK_UNIT;
    }

    /** Una unidad que ya usa algún producto no se elimina ni cambia de clave (el producto guarda la clave). */
    private function assertUnitFree(string $catalog, SapCatalogOption $o, string $field): void
    {
        if ($catalog !== 'stock-units') {
            return;
        }
        $used = array_sum(SapCatalog::stockUnitUsage($o->code));
        if ($used) {
            throw ValidationException::withMessages([$field => SapCatalog::unitInUse($o->name, $used)]);
        }
    }

    private function resolve(string $catalog, string $option): SapCatalogOption
    {
        $o = SapCatalogOption::of($catalog)->where('code', $option)->first();
        abort_unless($o !== null, 404, 'No se encontró la opción.');

        return $o;
    }

    private function validated(Request $request, string $catalog, ?SapCatalogOption $ignore = null): array
    {
        $def = SapCatalog::defs()[$catalog];
        [, $cMax, $cPattern, , $cMsg] = $def['code'];
        $clean = fn ($v) => preg_replace('/\s+/u', ' ', trim((string) $v));
        $code = $clean($request->input('code'));
        if (in_array($catalog, ['cfdi-uses', 'sat-payment-methods'], true)) {
            $code = mb_strtoupper($code);
        }
        if (in_array($catalog, ['shipping-methods', 'collection-methods', 'payment-types', 'stock-units'], true)) {
            $code = mb_strtolower($code);
        }
        $request->merge(['code' => $code, 'name' => $clean($request->input('name')), 'description' => $clean($request->input('description')) ?: null]);

        $standardEdit = $ignore && $ignore->is_standard;
        $rules = [
            'name' => ['required', 'string', 'max:191'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
        if (! $standardEdit) {
            $rules['code'] = ['required', 'string', 'max:' . $cMax, 'regex:' . $cPattern];
        }
        $data = $request->validate($rules, [
            'code.required' => 'Escribe la ' . mb_strtolower($def['code'][0]) . '.',
            'code.max' => $cMsg,
            'code.regex' => $cMsg,
            'name.required' => 'Escribe el nombre.',
        ]);
        if ($catalog === 'isr-rates' && ! $standardEdit && (float) $data['code'] >= 100) {
            throw ValidationException::withMessages(['code' => $cMsg]);
        }
        if (! $standardEdit) {
            $dupe = SapCatalogOption::of($catalog)->whereRaw('LOWER(code) = ?', [mb_strtolower($data['code'])])
                ->when($ignore, fn ($q) => $q->where('id', '<>', $ignore->id))->exists();
            if ($dupe) {
                throw ValidationException::withMessages(['code' => 'Ya existe una opción con esa ' . mb_strtolower($def['code'][0]) . '.']);
            }
        }
        if (! $def['description']) {
            unset($data['description']);
        }
        // Tipos de pago: la base (cobro → in, pago → out) es obligatoria al crear y en los creados; la de los dos
        // tipos del sistema no cambia.
        if (! empty($def['base']) && ! $standardEdit) {
            $b = (string) $request->input('base');
            if (! isset(SapCatalog::PAYMENT_BASES[$b])) {
                throw ValidationException::withMessages(['base' => 'Elige si se registra como cobro de cliente o como pago a proveedor.']);
            }
            $data['base'] = SapCatalog::PAYMENT_BASES[$b][0];
        }

        return $data;
    }
}
