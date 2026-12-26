<?php

use App\Http\Controllers\Backend\IntegrationsV2\FichaController;
use App\Http\Controllers\Backend\IntegrationsV2\IntegrationsCatalog;
use App\Http\Controllers\Backend\IntegrationsV2\ListController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Integraciones — vista SAP (v2), Ecommerce-integrations.dc.html. Hereda prefijo /admin, nombre admin. y web+auth.
// Mismo permiso que la clásica (settings); admin.integrations.* no cambia y sigue administrando buzón, WhatsApp, webhooks y API.
Route::prefix('integraciones-v2')->name('integrations-v2.')->middleware(['permission:settings'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::middleware('permission:settings,edit')->group(function () {
        Route::delete('/mercadopago/claves', [FichaController::class, 'clearKeys'])->name('clear-keys');
        Route::post('/correo-smtp/enviar-prueba', [FichaController::class, 'sendMail'])->name('send-mail');
        Route::post('/{slug}/probar', [FichaController::class, 'test'])->name('test')->whereIn('slug', IntegrationsCatalog::EDITABLE)->middleware('throttle:20,1');
        Route::get('/{slug}/editar', [FichaController::class, 'edit'])->name('edit')->whereIn('slug', array_keys(IntegrationsCatalog::ITEMS));
        Route::put('/{slug}', [FichaController::class, 'update'])->name('update')->whereIn('slug', IntegrationsCatalog::EDITABLE);
    });
    Route::get('/{slug}', [FichaController::class, 'show'])->name('show')->whereIn('slug', array_keys(IntegrationsCatalog::ITEMS));
});
