<?php

use App\Http\Controllers\Backend\ProductsV2\HistoryController;
use App\Http\Controllers\Backend\ProductsV2\TrashController;
use App\Http\Controllers\Backend\ProductsV2\UndoController;
use Illuminate\Support\Facades\Route;

// Productos — vista SAP (v2), fase 6: Papelera (restaurar / eliminar definitivamente), «Restaurar este
// valor» desde el historial y «Deshacer» el último lote. Hereda prefijo /admin y nombre admin.
Route::prefix('productos-v2')->name('products-v2.')->middleware(['permission:products', 'sap.ui'])->group(function () {
    Route::get('/papelera', [TrashController::class, 'index'])->name('trash');
    Route::get('/papelera/datos', [TrashController::class, 'data'])->name('trash.data');
    Route::post('/papelera/restaurar', [TrashController::class, 'restore'])->name('trash.restore')->middleware('permission:products,edit');
    Route::post('/papelera/eliminar', [TrashController::class, 'purge'])->name('trash.purge')->middleware('permission:products,delete');

    Route::post('/historial/restaurar', [HistoryController::class, 'restore'])->name('history.restore')->middleware('permission:products,edit');
    Route::post('/lote/deshacer', [UndoController::class, 'bulk'])->name('bulk.undo')->middleware('permission:products,edit');
});
