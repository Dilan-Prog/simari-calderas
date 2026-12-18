<?php

use App\Http\Controllers\Backend\ProductsV2\ExportController;
use App\Http\Controllers\Backend\ProductsV2\ImportController;
use Illuminate\Support\Facades\Route;

// Productos v2 · fase 6: «Deshacer importación» (15 min), plantillas e historial (7 días) de exportación.
// Hereda prefijo /admin y nombre admin. Ver nota de la bóveda 66-Productos-SAP-Plan-de-Integracion.
Route::prefix('productos-v2')->name('products-v2.')->middleware(['permission:products', 'sap.ui'])->group(function () {
    Route::post('/importar/lotes/{uuid}/deshacer', [ImportController::class, 'undo'])->name('import.undo');

    Route::get('/exportar/plantillas', [ExportController::class, 'templates'])->name('export.templates');
    Route::post('/exportar/plantillas', [ExportController::class, 'storeTemplate'])->name('export.templates.store');
    Route::put('/exportar/plantillas/{id}', [ExportController::class, 'updateTemplate'])->whereNumber('id')->name('export.templates.update');
    Route::delete('/exportar/plantillas/{id}', [ExportController::class, 'destroyTemplate'])->whereNumber('id')->name('export.templates.destroy');

    Route::get('/exportar/historial', [ExportController::class, 'history'])->name('export.history');
    Route::get('/exportar/historial/{id}/descargar', [ExportController::class, 'downloadHistory'])->whereNumber('id')->name('export.history.download');
});
