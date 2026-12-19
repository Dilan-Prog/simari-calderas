<?php

use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use App\Http\Controllers\Backend\ShipmentsV2\DeleteController;
use App\Http\Controllers\Backend\ShipmentsV2\ExportController;
use App\Http\Controllers\Backend\ShipmentsV2\FichaController;
use App\Http\Controllers\Backend\ShipmentsV2\ListController;
use Illuminate\Support\Facades\Route;

// Envíos — vista SAP (v2), Logistica-shipments.dc.html. Hereda prefijo /admin y nombre admin.
// Mismo permiso que el listado clásico (shipments). {shipment} siempre numérico.
Route::prefix('envios-v2')->name('shipments-v2.')->middleware(['permission:shipments'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::get('/exportar', [ExportController::class, 'export'])->name('export');
    Route::post('/estatus', [ListController::class, 'status'])->name('status')->middleware('permission:shipments,edit');

    // Variantes de la hoja: tabla compartida sap_grid_layouts con grid=shipments-v2 (el JS la manda).
    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    // Eliminar (diálogo con dependencias): solo preparando o enviado.
    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('destroy')->middleware('permission:shipments,delete');

    // Ficha: Crear (envío B2B) / Ver / Editar.
    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:shipments,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:shipments,create');
    Route::get('/{shipment}', [FichaController::class, 'show'])->name('show')->whereNumber('shipment');
    Route::get('/{shipment}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('shipment')->middleware('permission:shipments,edit');
    Route::put('/{shipment}', [FichaController::class, 'update'])->name('update')->whereNumber('shipment')->middleware('permission:shipments,edit');
});
