<?php

use App\Http\Controllers\Backend\ProductsV2\F4CatalogController;
use App\Http\Controllers\Backend\ProductsV2\ValueHelpController;
use Illuminate\Support\Facades\Route;

// Productos — vista SAP (v2): ayuda de valores F4 («lupa»). Hereda prefijo /admin y nombre admin.
Route::prefix('productos-v2')->name('products-v2.')->middleware(['permission:products', 'sap.ui'])->group(function () {
    Route::get('/f4/{entity}', [ValueHelpController::class, 'index'])->name('f4')->where('entity', '[a-z\-]+');
    Route::post('/f4/{entity}', [ValueHelpController::class, 'store'])->name('f4.store')->where('entity', '[a-z\-]+');

    // Edición, activación y baja de Marcas, Categorías y Proveedores desde la lupa (permisos de cada módulo en el controlador).
    Route::put('/f4/{entity}/{id}', [F4CatalogController::class, 'update'])->name('f4.update')->where('entity', 'brands|categories|suppliers')->whereNumber('id');
    Route::post('/f4/{entity}/{id}/estatus', [F4CatalogController::class, 'toggle'])->name('f4.toggle')->where('entity', 'brands|categories|suppliers')->whereNumber('id');
    // Catálogo del proveedor (lupa «SKU del proveedor»): la fila se identifica por su SKU.
    Route::put('/f4/supplier-skus/{supplier}/{sku}', [F4CatalogController::class, 'updateSupplierSku'])->name('f4.supplier-sku.update')->whereNumber('supplier')->where('sku', '.+');
    Route::delete('/f4/{entity}/{id}', [F4CatalogController::class, 'destroy'])->name('f4.destroy')->where('entity', 'brands|categories|suppliers')->whereNumber('id');
});
