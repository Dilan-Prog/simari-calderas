<?php

use App\Http\Controllers\Backend\InventoryV2\ExportController;
use App\Http\Controllers\Backend\InventoryV2\FichaController;
use App\Http\Controllers\Backend\InventoryV2\ListController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Inventario — vista SAP (v2), Logistica-inventory.dc.html (Logística y Almacén › Inventario › Inventario):
// existencias por producto × almacén, kárdex y exportación de movimientos. Hereda prefijo /admin, nombre admin. y
// web+auth. Mismo permiso que las rutas clásicas (inventory). Crear = admin.inventory.docs.create (documento de
// inventario) y Edición masiva = admin.inventory.bulk-edit: no se duplican aquí. {stock} = warehouse_product_stock.id.
Route::prefix('inventario-v2')->name('inventory-v2.')->middleware(['permission:inventory'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');

    // Variantes de la hoja: sap_grid_layouts con grid=inventory-v2.
    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    // Exportar movimientos (xlsx / csv)
    Route::get('/exportar', [ExportController::class, 'export'])->name('export');
    Route::get('/exportar/columnas', [ExportController::class, 'columns'])->name('export.columns');

    // Ficha (solo lectura) y lupa de producto del Kárdex
    Route::get('/f4/productos', [FichaController::class, 'f4Products'])->name('f4.products');
    Route::get('/ir', [FichaController::class, 'go'])->name('go');
    Route::get('/{stock}', [FichaController::class, 'show'])->name('show')->whereNumber('stock');
});
