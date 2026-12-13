<?php

use App\Http\Controllers\Backend\DealsV2\DeleteController;
use App\Http\Controllers\Backend\DealsV2\ExportController;
use App\Http\Controllers\Backend\DealsV2\TrashController;
use Illuminate\Support\Facades\Route;

// Negocios — vista SAP (v2): Eliminar («Dónde se usa», a la papelera con Deshacer), Papelera
// (restaurar / eliminar definitivamente escribiendo el folio) y panel «Exportar negocios».
// Hereda prefijo /admin y nombre admin. Contrato: side-session-notes/contratos-negocios-pipelines-sap.md (DEL).
Route::prefix('negocios-v2')->name('deals-v2.')->middleware(['permission:deals', 'sap.deals'])->group(function () {
    Route::get('/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies');
    Route::post('/eliminar', [DeleteController::class, 'destroy'])->name('destroy')->middleware('permission:deals,delete');
    Route::post('/papelera/deshacer', [DeleteController::class, 'undo'])->name('undo')->middleware('permission:deals,delete');

    Route::get('/papelera', [TrashController::class, 'index'])->name('trash');
    Route::get('/papelera/datos', [TrashController::class, 'data'])->name('trash.data');
    Route::post('/papelera/restaurar', [TrashController::class, 'restore'])->name('trash.restore')->middleware('permission:deals,edit');
    Route::post('/papelera/eliminar', [TrashController::class, 'purge'])->name('trash.purge')->middleware('permission:deals,delete');

    Route::get('/exportar/columnas', [ExportController::class, 'columns'])->name('export.columns');
    Route::post('/exportar', [ExportController::class, 'export'])->name('export');
});
