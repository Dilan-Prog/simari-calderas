<?php

use App\Http\Controllers\Backend\ProductsV2\BulkController;
use App\Http\Controllers\Backend\ProductsV2\HistoryController;
use Illuminate\Support\Facades\Route;

// Productos v2 (vista SAP): diálogo «Editar en lote» (apoyo) e «Historial de cambios».
// Heredan prefijo /admin y nombre admin. del grupo de routes/admin.php.
Route::prefix('productos-v2')
    ->name('products-v2.')
    ->middleware(['permission:products', 'sap.ui'])
    ->group(function () {
        Route::get('/lote/valores', [BulkController::class, 'bulkValues'])->name('bulk-values');
        Route::post('/lote/categorias', [BulkController::class, 'bulkCategories'])
            ->name('bulk-categories')
            ->middleware('permission:products,edit');

        Route::get('/{id}/historial', [HistoryController::class, 'page'])->whereNumber('id')->name('history');
        Route::get('/{id}/historial/datos', [HistoryController::class, 'data'])->whereNumber('id')->name('history.data');
        Route::get('/{id}/historial/csv', [HistoryController::class, 'csv'])->whereNumber('id')->name('history.csv');
    });
