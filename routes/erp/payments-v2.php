<?php

use App\Http\Controllers\Backend\PaymentsV2\DeleteController;
use App\Http\Controllers\Backend\PaymentsV2\ExportController;
use App\Http\Controllers\Backend\PaymentsV2\FichaController;
use App\Http\Controllers\Backend\PaymentsV2\ListController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Pagos — vista SAP (v2). Hereda prefijo /admin, nombre admin. y web+auth.
// Exige el permiso clásico payments y el interruptor sap.payments (setting ui.sap_payments + módulo payments-v2).
// Ver nota de la bóveda 72-Pagos-SAP-Integracion. {payment} siempre numérico.
Route::prefix('pagos-v2')->name('payments-v2.')->middleware(['permission:payments', 'sap.payments'])->group(function () {
    // Vista general: hoja ALV, chips, variantes, lote y exportar.
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::get('/exportar', [ExportController::class, 'export'])->name('export');
    Route::get('/exportar/columnas', [ExportController::class, 'columns'])->name('export.columns');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:payments,edit');

    // Variantes de la hoja: tabla compartida sap_grid_layouts con grid=payments-v2 (el JS la manda).
    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    // Ficha: Crear / Ver (el diseño no tiene Editar: un pago se aplica, se concilia o se cancela).
    Route::get('/nuevo', [FichaController::class, 'create'])->name('create')->middleware('permission:payments,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:payments,create');
    Route::get('/documentos-abiertos', [FichaController::class, 'openDocuments'])->name('open-documents');
    Route::get('/{payment}', [FichaController::class, 'show'])->name('show')->whereNumber('payment');
    Route::post('/{payment}/aplicar', [FichaController::class, 'apply'])->name('apply')->whereNumber('payment')->middleware('permission:payments,edit');
    Route::delete('/{payment}/aplicaciones/{application}', [FichaController::class, 'unapply'])->name('unapply')->whereNumber('payment')->whereNumber('application')->middleware('permission:payments,edit');
    Route::patch('/{payment}/conciliar', [FichaController::class, 'reconcile'])->name('reconcile')->whereNumber('payment')->middleware('permission:payments,edit');
    Route::patch('/{payment}/desconciliar', [FichaController::class, 'unreconcile'])->name('unreconcile')->whereNumber('payment')->middleware('permission:payments,edit');

    // Diálogo Eliminar (listado y ficha): elimina los pendientes / cancelados sin aplicaciones y cancela los demás.
    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('delete.dependencies');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('delete.destroy')->middleware('permission:payments,delete');
});
