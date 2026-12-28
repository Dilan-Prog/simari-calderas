<?php

use App\Http\Controllers\Backend\ClientsV2\DeleteController;
use App\Http\Controllers\Backend\ClientsV2\ListController;
use App\Http\Controllers\Backend\ClientsV2\ValueHelpController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Clientes — vista SAP (v2): Vista general «Índice de clientes». Hereda prefijo /admin y nombre admin.
// Ver nota de la bóveda 68-Clientes-SAP-Integracion. {customer} siempre numérico (el archivo de la ficha
// también declara rutas bajo el mismo prefijo).
Route::prefix('clientes-v2')->name('clients-v2.')->middleware(['permission:clients', 'sap.clients'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::get('/exportar', [ListController::class, 'export'])->name('export');
    Route::post('/celdas', [ListController::class, 'saveCells'])->name('cells')->middleware('permission:clients,edit');
    Route::post('/lote/estado', [ListController::class, 'bulkStatus'])->name('bulk.status')->middleware('permission:clients,edit');
    Route::post('/lote/etiquetas', [ListController::class, 'bulkTags'])->name('bulk.tags')->middleware('permission:clients,edit');

    // Variantes de la hoja: tabla compartida sap_grid_layouts con grid=clients-v2 (el JS la manda).
    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    // Ayuda de valores F4 (tipo, doc, src, status, tags).
    Route::get('/f4/{entity}', [ValueHelpController::class, 'index'])->name('f4')->where('entity', '[a-z]+');
    Route::post('/f4/{entity}', [ValueHelpController::class, 'store'])->name('f4.store')->where('entity', '[a-z]+')->middleware('permission:clients,edit');
    Route::put('/f4/{entity}/{code}', [ValueHelpController::class, 'update'])->name('f4.update')->where('entity', 'src|channel')->middleware('permission:clients,edit');

    // Diálogo Eliminar (lo usan el listado y la ficha).
    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('delete.dependencies');
    Route::post('/eliminar/inactivar', [DeleteController::class, 'inactivate'])->name('delete.inactivate')->middleware('permission:clients,edit');
    Route::post('/eliminar/reactivar', [DeleteController::class, 'reactivate'])->name('delete.reactivate')->middleware('permission:clients,edit');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('delete.destroy')->middleware('permission:clients,delete');
});
