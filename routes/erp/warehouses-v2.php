<?php

use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use App\Http\Controllers\Backend\WarehousesV2\DeleteController;
use App\Http\Controllers\Backend\WarehousesV2\FichaController;
use App\Http\Controllers\Backend\WarehousesV2\ListController;
use Illuminate\Support\Facades\Route;

// Almacenes — vista SAP (v2), Logistica-inventory--warehouses.dc.html (Logística y Almacén › Inventario › Almacenes).
// Hereda prefijo /admin, nombre admin. y web+auth. Mismo permiso que las rutas clásicas (inventory). Las rutas clásicas
// admin.inventory.warehouses.* (las usa la lupa de Cotizaciones) no cambian. {warehouse} siempre numérico.
Route::prefix('almacenes-v2')->name('warehouses-v2.')->middleware(['permission:inventory'])->group(function () {
    // Vista general (hoja ALV)
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/celdas', [ListController::class, 'saveCells'])->name('cells')->middleware('permission:inventory,edit');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:inventory,edit');

    // Variantes de la hoja: tabla compartida sap_grid_layouts con grid=warehouses-v2 (el JS la manda).
    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    // Ficha
    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:inventory,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:inventory,create');
    Route::get('/{warehouse}', [FichaController::class, 'show'])->name('show')->whereNumber('warehouse');
    Route::get('/{warehouse}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('warehouse')->middleware('permission:inventory,edit');
    Route::put('/{warehouse}', [FichaController::class, 'update'])->name('update')->whereNumber('warehouse')->middleware('permission:inventory,edit');
    Route::get('/{warehouse}/historial', [FichaController::class, 'history'])->name('history')->whereNumber('warehouse');

    // Eliminar (diálogo con dependencias y «Desactivar en su lugar»)
    Route::get('/{warehouse}/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies')->whereNumber('warehouse');
    Route::delete('/{warehouse}', [DeleteController::class, 'destroy'])->name('destroy')->whereNumber('warehouse')->middleware('permission:inventory,delete');
});
