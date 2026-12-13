<?php

use App\Http\Controllers\Backend\ProductsV2\ExportController;
use App\Http\Controllers\Backend\ProductsV2\ImportController;
use Illuminate\Support\Facades\Route;

// Productos — vista SAP (v2): asistente «Importar productos» y panel «Exportar productos».
// Hereda prefijo /admin y nombre admin. Ver nota de la bóveda 66-Productos-SAP-Plan-de-Integracion.
Route::prefix('productos-v2')->name('products-v2.')->middleware(['permission:products', 'sap.ui'])->group(function () {
    Route::get('/importar', [ImportController::class, 'index'])->name('import');
    // El permiso fino (crear/editar) se revisa según el modo elegido en el controlador.
    Route::post('/importar/archivo', [ImportController::class, 'upload'])->name('import.upload');
    Route::post('/importar/{uuid}/validar', [ImportController::class, 'validateRows'])->name('import.validate');
    Route::get('/importar/{uuid}/errores', [ImportController::class, 'errors'])->name('import.errors');
    Route::post('/importar/{uuid}/ejecutar', [ImportController::class, 'run'])->name('import.run');
    Route::delete('/importar/{uuid}', [ImportController::class, 'discard'])->name('import.discard');

    Route::get('/exportar/columnas', [ExportController::class, 'columns'])->name('export.columns');
    Route::post('/exportar', [ExportController::class, 'export'])->name('export');
});
