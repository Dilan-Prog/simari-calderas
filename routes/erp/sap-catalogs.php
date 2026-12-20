<?php

use App\Http\Controllers\Backend\PaymentMethodCatalogController;
use App\Http\Controllers\Backend\SapCatalogController;
use Illuminate\Support\Facades\Route;

// Catálogos editables de las lupas F4 (Cotizaciones y Finanzas, 19 dic 2026). Hereda prefijo /admin, nombre
// admin. y web+auth. Leerlos solo pide sesión; cambiarlos lo revisa SapCatalog::canManage (crear/editar en
// Cotizaciones o Finanzas). {option} es el código de la opción (puede traer punto o espacios: 1.25, DHL Express).
Route::prefix('catalogos-sap')->name('sap-catalogs.')->group(function () {
    // Métodos de pago (tabla payment_methods) — van antes de /{catalog} para que no los tome esa ruta.
    Route::prefix('metodos-de-pago')->name('payment-methods.')->group(function () {
        Route::get('/', [PaymentMethodCatalogController::class, 'index'])->name('index');
        Route::post('/', [PaymentMethodCatalogController::class, 'store'])->name('store');
        Route::put('/{method}', [PaymentMethodCatalogController::class, 'update'])->name('update')->whereNumber('method');
        Route::post('/{method}/estatus', [PaymentMethodCatalogController::class, 'toggle'])->name('toggle')->whereNumber('method');
        Route::delete('/{method}', [PaymentMethodCatalogController::class, 'destroy'])->name('destroy')->whereNumber('method');
    });

    // ✎ de la lupa Moneda: tipo de cambio USD → MXN predeterminado.
    Route::put('/monedas/{currency}', [SapCatalogController::class, 'currencyRate'])->name('currency-rate')->where('currency', '[A-Za-z0-9]+');

    Route::get('/{catalog}', [SapCatalogController::class, 'index'])->name('index');
    Route::post('/{catalog}', [SapCatalogController::class, 'store'])->name('store');
    Route::put('/{catalog}/{option}', [SapCatalogController::class, 'update'])->name('update')->where('option', '[^/]+');
    Route::post('/{catalog}/{option}/estatus', [SapCatalogController::class, 'toggle'])->name('toggle')->where('option', '[^/]+');
    Route::delete('/{catalog}/{option}', [SapCatalogController::class, 'destroy'])->name('destroy')->where('option', '[^/]+');
});
