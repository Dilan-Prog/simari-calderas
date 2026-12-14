<?php

use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use App\Http\Controllers\Backend\ReceivablesV2\FichaController;
use App\Http\Controllers\Backend\ReceivablesV2\ListController;
use Illuminate\Support\Facades\Route;

// Cuentas por Cobrar — vista SAP (v2). Hereda prefijo /admin, nombre admin. y web+auth (glob de routes/admin.php).
// Interruptor ui.sap_receivables + módulo receivables-v2 (middleware sap.receivables); permisos de datos = receivables.
// Adjuntos (comprobantes, XML/PDF del CFDI): rutas compartidas admin.finance-attachments.* (finance-attachments.php).
Route::prefix('cuentas-por-cobrar-v2')->name('receivables-v2.')->middleware(['permission:receivables', 'sap.receivables'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::get('/exportar', [ListController::class, 'export'])->name('export');

    Route::prefix('layouts')->name('layouts.')->group(function () {
        Route::get('/', [GridLayoutController::class, 'index'])->name('index')->defaults('grid', 'receivables-v2');
        Route::post('/', [GridLayoutController::class, 'store'])->name('store')->defaults('grid', 'receivables-v2');
        Route::put('/{layout}', [GridLayoutController::class, 'update'])->name('update')->whereNumber('layout')->defaults('grid', 'receivables-v2');
        Route::delete('/{layout}', [GridLayoutController::class, 'destroy'])->name('destroy')->whereNumber('layout')->defaults('grid', 'receivables-v2');
    });

    Route::post('/eliminar/dependencias', [FichaController::class, 'dependencies'])->name('delete.dependencies')->middleware('permission:receivables,delete');
    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:receivables,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:receivables,create');
    Route::get('/{receivable}', [FichaController::class, 'show'])->name('show')->whereNumber('receivable');
    Route::put('/{receivable}', [FichaController::class, 'update'])->name('update')->whereNumber('receivable')->middleware('permission:receivables,edit');
    Route::delete('/{receivable}', [FichaController::class, 'destroy'])->name('destroy')->whereNumber('receivable')->middleware('permission:receivables,delete');
    Route::post('/{receivable}/cobro', [FichaController::class, 'cobro'])->name('cobro')->whereNumber('receivable')->middleware('permission:receivables,edit');
    Route::post('/{receivable}/gestiones', [FichaController::class, 'storeGestion'])->name('gestiones.store')->whereNumber('receivable')->middleware('permission:receivables,edit');
    Route::put('/{receivable}/gestiones/{gestion}', [FichaController::class, 'updateGestion'])->name('gestiones.update')->whereNumber('receivable')->whereNumber('gestion')->middleware('permission:receivables,edit');
    Route::delete('/{receivable}/gestiones/{gestion}', [FichaController::class, 'destroyGestion'])->name('gestiones.destroy')->whereNumber('receivable')->whereNumber('gestion')->middleware('permission:receivables,edit');
    Route::post('/{receivable}/cfdi', [FichaController::class, 'saveCfdi'])->name('cfdi')->whereNumber('receivable')->middleware('permission:receivables,edit');
    Route::post('/{receivable}/cfdi/archivo', [FichaController::class, 'cfdiFile'])->name('cfdi.file')->whereNumber('receivable')->middleware('permission:receivables,edit');
});
