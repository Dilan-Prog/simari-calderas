<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Contexto de la bitácora (`system_logs.source` y `batch_id`) para la petición o el proceso actual.
 *
 * - `source`: de dónde vino el cambio. Valores: ficha, lote, importacion, inventario, restaurado,
 *   app, api, sistema, panel. Si nadie lo fija, se deduce de la petición (ver detectSource()).
 * - `batch_id`: agrupa los cambios que salieron del mismo guardado («En el mismo guardado» del
 *   historial). Si nadie lo fija, cada petición HTTP tiene uno propio y estable.
 *
 * Se guarda en el contenedor (no en estáticos) para que no se arrastre entre pruebas.
 */
class ActivityContext
{
    private const KEY = 'activity.context';

    public static function set(string $source, ?string $batchId = null): void
    {
        app()->instance(self::KEY, ['source' => $source, 'batch_id' => $batchId ?? (string) Str::uuid()]);
    }

    public static function clear(): void
    {
        app()->forgetInstance(self::KEY);
    }

    /** Ejecuta $fn con el origen indicado y un batch propio; restaura el contexto anterior al salir. */
    public static function run(string $source, callable $fn, ?string $batchId = null)
    {
        $previous = app()->bound(self::KEY) ? app(self::KEY) : null;
        self::set($source, $batchId);
        try {
            return $fn();
        } finally {
            if ($previous === null) {
                self::clear();
            } else {
                app()->instance(self::KEY, $previous);
            }
        }
    }

    public static function source(): string
    {
        $ctx = self::current();

        return $ctx['source'] ?? self::detectSource();
    }

    public static function batchId(): ?string
    {
        $ctx = self::current();
        if (! empty($ctx['batch_id'])) {
            return $ctx['batch_id'];
        }
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return null;
        }
        $request = request();
        if (! $request) {
            return null;
        }
        // Un batch estable por petición HTTP.
        $id = $request->attributes->get('_activity_batch_id');
        if (! $id) {
            $id = (string) Str::uuid();
            $request->attributes->set('_activity_batch_id', $id);
        }

        return $id;
    }

    private static function current(): ?array
    {
        return app()->bound(self::KEY) ? app(self::KEY) : null;
    }

    /** Origen deducido de la petición cuando nadie lo fijó. */
    private static function detectSource(): string
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return 'sistema';
        }
        $request = request();
        if (! $request) {
            return 'sistema';
        }
        if ($request->is('api/mobile/*')) {
            return 'app';
        }
        if ($request->is('api/*')) {
            return 'api';
        }
        $route = (string) optional($request->route())->getName();
        if ($route === '') {
            return 'panel';
        }
        if (str_starts_with($route, 'admin.products.import')) {
            return 'importacion';
        }
        if (str_starts_with($route, 'admin.products.bulk') || $route === 'admin.products-v2.bulk-save') {
            return 'lote';
        }
        if (str_starts_with($route, 'admin.inventory') || str_starts_with($route, 'admin.warehouse') || str_starts_with($route, 'admin.stock-counts')) {
            return 'inventario';
        }
        if (str_starts_with($route, 'admin.products.') || str_starts_with($route, 'admin.products-v2.')) {
            return 'ficha';
        }

        return 'panel';
    }
}
