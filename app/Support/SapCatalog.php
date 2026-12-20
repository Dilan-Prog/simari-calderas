<?php

namespace App\Support;

use App\Http\Controllers\Frontend\Shop\CheckoutController;
use App\Support\Cfdi\CfdiXml;
use App\Models\SapCatalogOption;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Catálogos editables de las lupas F4 (19 dic 2026). Antes eran listas fijas en QuoteCatalogs; ahora viven en
 * sap_catalog_options y se crean, editan, desactivan y eliminan desde la ayuda F4 (Cotizaciones y Finanzas).
 *
 * - Las opciones estándar (las de antes) se siembran solas la primera vez que se lee el catálogo; esas no se
 *   eliminan (se desactivan) y su código no cambia: los documentos guardan el código.
 * - Las creadas por el usuario sí se eliminan; el documento que ya la usa conserva el código guardado.
 * - Sin la tabla (migración pendiente) todo sigue funcionando con la lista fija.
 */
class SapCatalog
{
    /**
     * Definición de cada catálogo.
     * code: etiqueta, largo máximo (el de la columna más corta que lo guarda), patrón y ejemplo.
     * showCode: la etiqueta de la fila es «código · nombre» (false: solo el nombre).
     * description: etiqueta del campo opcional Descripción (null = no lo lleva).
     */
    public static function defs(): array
    {
        return [
            'tax-regimes' => [
                'noun' => ['régimen fiscal', 'regímenes fiscales'], 'name' => 'Régimen fiscal',
                'code' => ['Clave', 3, '/^\d{3}$/', '601', 'La clave SAT son 3 dígitos (p. ej. 601).'],
                'showCode' => true, 'description' => null,
            ],
            'cfdi-uses' => [
                'noun' => ['uso del CFDI', 'usos del CFDI'], 'name' => 'Uso del CFDI',
                'code' => ['Clave', 4, '/^[A-Z0-9]{3,4}$/', 'G03', 'La clave SAT son 3 o 4 letras o números en mayúsculas (p. ej. G03).'],
                'showCode' => true, 'description' => null,
            ],
            'sat-payment-methods' => [
                'noun' => ['método de pago', 'métodos de pago'], 'name' => 'Método de pago',
                'code' => ['Clave', 3, '/^[A-Z]{3}$/', 'PUE', 'La clave SAT son 3 letras en mayúsculas (p. ej. PUE).'],
                'showCode' => true, 'description' => null,
            ],
            'sat-payment-forms' => [
                'noun' => ['forma de pago', 'formas de pago'], 'name' => 'Forma de pago',
                'code' => ['Clave', 2, '/^\d{2}$/', '03', 'La clave SAT son 2 dígitos (p. ej. 03).'],
                'showCode' => true, 'description' => null,
            ],
            'isr-rates' => [
                'noun' => ['retención de ISR', 'retenciones de ISR'], 'name' => 'Retención de ISR',
                'code' => ['Tasa %', 5, '/^\d{1,2}(\.\d{1,2})?$/', '1.25', 'La tasa es un número de 0 a 99.99 (p. ej. 1.25).'],
                'showCode' => true, 'description' => null,
            ],
            'carriers' => [
                'noun' => ['paquetería', 'paqueterías'], 'name' => 'Nombre para mostrar',
                'code' => ['Paquetería', 40, '/^[\p{L}\p{N} .&\-]+$/u', 'Paquetexpress', 'Usa letras, números, espacios, punto, guion o &.'],
                'showCode' => false, 'description' => null,
            ],
            'shipping-methods' => [
                'noun' => ['método de envío', 'métodos de envío'], 'name' => 'Método de envío',
                'code' => ['Clave', 20, '/^[a-z0-9_\-]+$/', 'mensajeria', 'La clave va en minúsculas, sin espacios ni acentos (p. ej. mensajeria).'],
                'showCode' => false, 'description' => 'Descripción',
            ],
            // Método con que se registra un cobro de CxC (payments.method, varchar 30).
            'collection-methods' => [
                'noun' => ['método de cobro', 'métodos de cobro'], 'name' => 'Método de cobro',
                'code' => ['Clave', 30, '/^[a-z0-9_\-]+$/', 'paypal', 'La clave va en minúsculas, sin espacios ni acentos (p. ej. paypal).'],
                'showCode' => false, 'description' => null,
            ],
        ];
    }

    /** Opciones estándar de cada catálogo: código => [nombre, descripción]. */
    public static function defaults(string $catalog): array
    {
        $pairs = fn (array $m) => array_map(fn ($v) => [$v, null], $m);

        return match ($catalog) {
            'tax-regimes' => $pairs(self::fromCheckout(CheckoutController::REGIMEN_FISCAL_OPTIONS)),
            // Cotizaciones y CxC compartían estas claves con listas distintas: se siembra la unión de las dos.
            'cfdi-uses' => $pairs(self::fromCheckout(CheckoutController::USO_CFDI_OPTIONS) + self::fromCfdi(CfdiXml::USO_CFDI)),
            'sat-payment-methods' => $pairs(QuoteCatalogs::SAT_PAYMENT_METHODS + self::fromCfdi(CfdiXml::METODO_PAGO)),
            'sat-payment-forms' => $pairs(QuoteCatalogs::SAT_PAYMENT_FORMS + self::fromCfdi(CfdiXml::FORMA_PAGO)),
            'isr-rates' => $pairs(QuoteCatalogs::ISR_RATES),
            'carriers' => $pairs(QuoteCatalogs::CARRIERS),
            'shipping-methods' => array_map(fn ($v) => [$v[0], $v[1]], QuoteCatalogs::SHIPPING_METHODS),
            'collection-methods' => $pairs(\App\Services\Finance\ReceivableV2Data::METHODS),
            default => [],
        };
    }

    public static function exists(string $catalog): bool
    {
        return array_key_exists($catalog, self::defs());
    }

    /** «G03 · Gastos en general» → «Gastos en general». */
    private static function fromCfdi(array $map): array
    {
        $out = [];
        foreach ($map as $k => $v) {
            $out[(string) $k] = trim(preg_replace('/^' . preg_quote((string) $k, '/') . '\s*·\s*/u', '', $v));
        }

        return $out;
    }

    private static function fromCheckout(array $options): array
    {
        $out = [];
        foreach ($options as $o) {
            $out[(string) $o['value']] = trim(preg_replace('/^' . preg_quote((string) $o['value'], '/') . '\s*-\s*/', '', $o['label']));
        }

        return $out;
    }

    /** Siembra las opciones estándar la primera vez (catálogo sin filas). */
    public static function ensureSeeded(string $catalog): void
    {
        if (! SapCatalogOption::tableExists() || SapCatalogOption::of($catalog)->exists()) {
            return;
        }
        $i = 0;
        $now = now();
        $rows = [];
        foreach (self::defaults($catalog) as $code => [$name, $desc]) {
            $rows[] = ['catalog' => $catalog, 'code' => (string) $code, 'name' => $name, 'description' => $desc,
                'is_standard' => true, 'is_active' => true, 'sort_order' => ++$i * 10, 'created_at' => $now, 'updated_at' => $now];
        }
        if ($rows) {
            SapCatalogOption::insertOrIgnore($rows);
        }
    }

    /** @return \Illuminate\Support\Collection<int,SapCatalogOption> */
    public static function options(string $catalog)
    {
        self::ensureSeeded($catalog);

        return SapCatalogOption::of($catalog)->ordered()->get();
    }

    /**
     * código => nombre. $activeOnly=false (la validación) acepta también las desactivadas, para que un documento
     * viejo que ya la tiene se pueda volver a guardar.
     *
     * @return array<string,string>
     */
    public static function map(string $catalog, bool $activeOnly = false): array
    {
        if (! SapCatalogOption::tableExists()) {
            return array_map(fn ($v) => $v[0], self::defaults($catalog));
        }

        return self::options($catalog)->when($activeOnly, fn ($c) => $c->where('is_active', true))
            ->mapWithKeys(fn ($o) => [$o->code => $o->name])->all();
    }

    /** código => [nombre, descripción] (método de envío). */
    public static function withDescriptions(string $catalog, bool $activeOnly = true): array
    {
        if (! SapCatalogOption::tableExists()) {
            return self::defaults($catalog);
        }

        return self::options($catalog)->when($activeOnly, fn ($c) => $c->where('is_active', true))
            ->mapWithKeys(fn ($o) => [$o->code => [$o->name, $o->description]])->all();
    }

    public static function label(string $catalog, ?string $code): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }

        return self::map($catalog)[$code] ?? null;
    }

    /** Pueden administrarlos quienes crean o editan cotizaciones o documentos de Finanzas (el administrador siempre). */
    public static function canManage(?User $user): bool
    {
        if ($user === null) {
            return false;
        }
        if (method_exists($user, 'isAdmin') && $user->isAdmin()) {
            return true;
        }
        foreach (['quotes', 'payments', 'finance', 'receivables', 'payables'] as $mod) {
            if ($user->hasPermission($mod, 'create') || $user->hasPermission($mod, 'edit')) {
                return true;
            }
        }

        return false;
    }

    public static function row(string $catalog, SapCatalogOption $o): array
    {
        $def = self::defs()[$catalog];

        return array_filter([
            'id' => $o->code,
            'label' => $def['showCode'] ? ($o->code . ' · ' . $o->name) : $o->name,
            'code' => $o->code, 'name' => $o->name, 'description' => $o->description,
            'status' => $o->is_active ? 'Activo' : 'Inactivo', 'inactive' => ! $o->is_active,
            'origin' => $o->is_standard ? 'Estándar' : 'Creada',
            'standard' => $o->is_standard ?: null,
            // La ayuda F4 no arma la eliminación de las estándar: explica que solo se desactivan.
            'inUse' => $o->is_standard ? 'Opción estándar del sistema: no se elimina; puedes desactivarla o cambiar su nombre.' : null,
        ], fn ($v) => $v !== null);
    }

    /** Campos del mini formulario de la ayuda F4 (alta y edición). */
    public static function fields(string $catalog): array
    {
        $def = self::defs()[$catalog];
        [$cLabel, $cMax, , $cEx] = $def['code'];
        $f = [
            ['key' => 'code', 'label' => $cLabel, 'required' => true, 'maxlength' => $cMax, 'placeholder' => $cEx, 'standardReadonly' => true],
            ['key' => 'name', 'label' => $def['name'], 'required' => true, 'maxlength' => 191],
        ];
        if ($def['description']) {
            $f[] = ['key' => 'description', 'label' => $def['description'], 'maxlength' => 255];
        }

        return $f;
    }

    /** Respuesta de la ayuda F4 (sap-f4.js) con Crear / Editar / Activar-Desactivar / Eliminar. */
    public static function f4(string $catalog, ?Request $request = null): array
    {
        $def = self::defs()[$catalog];
        $columns = [];
        $columns[] = ['key' => 'code', 'label' => $def['code'][0], 'mono' => true, 'width' => $def['showCode'] ? '84px' : '150px'];
        $columns[] = ['key' => 'name', 'label' => $def['name']];
        if ($def['description']) {
            $columns[] = ['key' => 'description', 'label' => $def['description']];
        }

        if (! SapCatalogOption::tableExists()) {
            $rows = [];
            foreach (self::defaults($catalog) as $code => [$name, $desc]) {
                $rows[] = ['id' => (string) $code, 'label' => $def['showCode'] ? ($code . ' · ' . $name) : $name, 'code' => (string) $code, 'name' => $name, 'description' => $desc];
            }

            return ['columns' => $columns, 'rows' => $rows, 'meta' => ['noun' => $def['noun'], 'locked' => [
                'new' => 'Falta correr la migración del catálogo (sap_catalog_options).',
                'edit' => 'Falta correr la migración del catálogo (sap_catalog_options).',
                'toggle' => 'Falta correr la migración del catálogo (sap_catalog_options).',
            ]]];
        }

        $can = self::canManage($request?->user() ?? auth()->user());
        $args = ['catalog' => $catalog, 'option' => 0];
        $columns[] = ['key' => 'origin', 'label' => 'Origen', 'width' => '90px'];
        $columns[] = ['key' => 'status', 'label' => 'Estatus', 'status' => true, 'width' => '92px'];
        $noPerm = 'No tienes permiso para cambiar este catálogo (se necesita crear o editar en Cotizaciones o Finanzas).';

        return array_filter([
            'columns' => $columns,
            'rows' => self::options($catalog)->map(fn ($o) => self::row($catalog, $o))->values()->all(),
            'createUrl' => $can ? route('admin.sap-catalogs.store', ['catalog' => $catalog]) : null,
            'allowCreate' => $can ?: null,
            'editUrl' => $can ? route('admin.sap-catalogs.update', $args) : null,
            'toggleUrl' => $can ? route('admin.sap-catalogs.toggle', $args) : null,
            'deleteUrl' => $can ? route('admin.sap-catalogs.destroy', $args) : null,
            'createFields' => $can ? self::fields($catalog) : null,
            'editFields' => $can ? self::fields($catalog) : null,
            'meta' => array_filter([
                'noun' => $def['noun'],
                'width' => $def['description'] ? '820px' : '720px',
                'placeholder' => 'Buscar por ' . mb_strtolower($def['code'][0]) . ' o ' . mb_strtolower($def['name']) . '…',
                'locked' => $can ? null : ['new' => $noPerm, 'edit' => $noPerm, 'toggle' => $noPerm],
            ]),
        ], fn ($v) => $v !== null);
    }
}
