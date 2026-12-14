<?php

namespace App\Providers;

use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {

    // SEO Helper
        require_once app_path('Helpers/SeoHelper.php');
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Fechas v2 (capa SAP): DD/MM/AAAA y «DD/MM/AAAA HH:MM». Ver App\Support\SapDate.
        \Illuminate\Support\Facades\Blade::directive('sapDate', fn ($e) => "<?php echo e(\\App\\Support\\SapDate::d($e)); ?>");
        \Illuminate\Support\Facades\Blade::directive('sapDateTime', fn ($e) => "<?php echo e(\\App\\Support\\SapDate::dt($e)); ?>");

        // Doctrine/DBAL no trae soporte nativo para el tipo MySQL "enum".
        // Cuando una migración hace ->enum(...)->change() (ej.
        // database/migrations/2026_06_10_061827_update_services_table.php),
        // Laravel necesita DOS cosas de Doctrine, no solo una:
        //   1. Un mapeo de "cómo se llama en la BD" -> "tipo Doctrine" para
        //      INTROSPECCIONAR la columna existente. Laravel ya registra
        //      esto solo (ChangeColumn::compile() llama
        //      $platform->registerDoctrineTypeMapping('enum', 'string')).
        //   2. Que el tipo Doctrine "enum" (el que declara el propio
        //      Blueprint::enum() de Laravel como $fluent['type']) exista en
        //      el registro GLOBAL Doctrine\DBAL\Types\Type -- esto Laravel
        //      NO lo registra, y sin él CUALQUIER ->enum(...)->change()
        //      revienta con "Unknown column type enum" (ChangeColumn.php
        //      línea 155, vía Type::getType('enum')), tumbando TODO
        //      `php artisan migrate`/`migrate:fresh` posterior a esa
        //      migración -- incluye el migrate:fresh que corre
        //      RefreshDatabase en CADA suite de tests del proyecto.
        // Registrar "enum" como alias de StringType (mismo mapeo que ya usa
        // Laravel para introspección) es el workaround estándar; no cambia
        // el tipo real de la columna en MySQL.
        try {
            if (! \Doctrine\DBAL\Types\Type::hasType('enum')) {
                \Doctrine\DBAL\Types\Type::addType('enum', \Doctrine\DBAL\Types\StringType::class);
            }

            $connection = \Illuminate\Support\Facades\Schema::getConnection();
            if ($connection->getDriverName() === 'mysql') {
                $connection->getDoctrineSchemaManager()
                    ->getDatabasePlatform()
                    ->registerDoctrineTypeMapping('enum', 'string');
            }
        } catch (\Throwable $e) {
            // No debe impedir el boot de la app si Doctrine/DBAL no está
            // disponible por cualquier razón.
        }

        // Producción detrás de proxy/CDN: genera siempre las URLs absolutas
        // (fotos de reportes en la app, enlaces, PDFs) con https y el dominio de
        // APP_URL, aunque la petición llegue al servidor como http.
        $appUrl = (string) config('app.url');
        if ($this->app->environment('production') && str_starts_with($appUrl, 'https://')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
            \Illuminate\Support\Facades\URL::forceRootUrl(rtrim($appUrl, '/'));
        }

        $this->registerCatalogCacheInvalidation();
        \App\Support\QuoteSales::registerInvalidation();

        View::composer('frontend.shop.layouts.header', \App\View\Composers\ShopMegaMenuComposer::class);
        View::composer('frontend.shop.layouts.footer', \App\View\Composers\ShopFooterComposer::class);

        // Fase 16: reemplaza los Model::observe() bespoke (DealObserver,
        // WhatsappConversationObserver) por un bucle sobre el registro
        // central de módulos automatizables. Cada modelo declarado en
        // config/automatable_modules.php (incluyendo Deal y
        // WhatsappConversation, que también son entradas del registro) se
        // registra sobre el mismo AutomatableModelObserver genérico.
        // DealObserver/WhatsappConversationObserver se retiran (Fase 20)
        // solo una vez confirmado por tests de regresión que el observer
        // genérico reproduce su comportamiento exacto.
        $registry = app(\App\Services\AutomatableModuleRegistry::class);
        foreach ($registry->all() as $type => $entry) {
            if (!empty($entry['model']) && class_exists($entry['model'])) {
                $entry['model']::observe(\App\Observers\AutomatableModelObserver::class);
            }
        }

        // Correos automáticos de pedidos de la tienda (Ecommerce > Correos de pedidos).
        \App\Models\StoreOrder::observe(\App\Observers\StoreOrderEmailObserver::class);
    }

    /**
     * Cualquier cambio que altere lo que el catálogo público muestra (productos,
     * categorías, marcas, reglas de envío, filtros técnicos y los ajustes
     * ecommerce.* y catalog.*, p. ej. tipo de cambio o IVA) sube la versión de la
     * caché de CatalogIndex/BadgeResolver. Cambios sin evento de modelo (stock
     * por pedidos, importaciones masivas) los cubre el TTL. Categorías
     * adicionales (product_category_map): Products::syncAdditionalCategories()
     * hace bump; al borrar una categoría o producto el FK cascade limpia el
     * pivote y el deleted() de abajo hace bump.
     */
    private function registerCatalogCacheInvalidation(): void
    {
        $bump = function (): void {
            try {
                \App\Services\Catalog\CatalogCache::bump();
            } catch (\Throwable $e) {
                // Sin caché disponible (p. ej. migraciones/seeders): no debe romper el guardado.
            }
        };

        foreach ([
            \App\Models\Products::class,
            \App\Models\Category::class,
            \App\Models\Brand::class,
            \App\Models\CategoryFilterGroup::class,
            \App\Models\CategoryFilterOption::class,
        ] as $model) {
            $model::saved($bump);
            $model::deleted($bump);
        }

        // Las reglas activas de envío se memorizan por request (ver Products::shippingInfo()).
        $shipping = function () use ($bump): void {
            try {
                \Illuminate\Support\Facades\Cache::driver('array')->forget('shipping_rules.active');
            } catch (\Throwable $e) {
            }
            $bump();
        };
        \App\Models\ShippingRule::saved($shipping);
        \App\Models\ShippingRule::deleted($shipping);

        \App\Models\Setting::saved(function (\App\Models\Setting $setting) use ($bump): void {
            $key = (string) $setting->key;
            if (str_starts_with($key, 'ecommerce.') || str_starts_with($key, 'catalog.')) {
                $bump();
            }
        });
    }
}
