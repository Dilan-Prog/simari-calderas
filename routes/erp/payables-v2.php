<?php

use App\Http\Controllers\Backend\PayablesV2\CfdiController;
use App\Http\Controllers\Backend\PayablesV2\DeleteController;
use App\Http\Controllers\Backend\PayablesV2\ExportController;
use App\Http\Controllers\Backend\PayablesV2\FichaController;
use App\Http\Controllers\Backend\PayablesV2\ListController;
use App\Http\Controllers\Backend\PayablesV2\PaymentController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Cuentas por pagar — vista SAP (v2). Hereda prefijo /admin, nombre admin. y web+auth.
// Exige el permiso clásico payables y el interruptor sap.payables (setting ui.sap_payables + módulo payables-v2).
// Ver nota de la bóveda 71-CxP-SAP-Integracion. {payable} siempre numérico.
Route::prefix('cuentas-por-pagar-v2')->name('payables-v2.')->middleware(['permission:payables', 'sap.payables'])->group(function () {
    // Vista general: hoja ALV, chips, variantes, lote y exportar.
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::get('/exportar', [ExportController::class, 'export'])->name('export');
    Route::get('/exportar/columnas', [ExportController::class, 'columns'])->name('export.columns');
    Route::post('/lote/cancelar', [ListController::class, 'bulkCancel'])->name('bulk.cancel')->middleware('permission:payables,edit');

    // Variantes de la hoja: tabla compartida sap_grid_layouts con grid=payables-v2 (el JS la manda).
    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    // Ficha: Crear / Ver / Editar.
    Route::get('/nueva', [FichaController::class, 'create'])->name('create')->middleware('permission:payables,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:payables,create');
    Route::get('/{payable}', [FichaController::class, 'show'])->name('show')->whereNumber('payable');
    Route::get('/{payable}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('payable')->middleware('permission:payables,edit');
    Route::put('/{payable}', [FichaController::class, 'update'])->name('update')->whereNumber('payable')->middleware('permission:payables,edit');
    Route::patch('/{payable}/cancelar', [FichaController::class, 'cancel'])->name('cancel')->whereNumber('payable')->middleware('permission:payables,edit');

    // Registrar pago (pago saliente aplicado a esta cuenta), como «Registrar cobro» en CxC.
    Route::post('/{payable}/pagos', [PaymentController::class, 'store'])->name('payments.store')->whereNumber('payable')->middleware('permission:payments,create');
    // Registrar pago en lote (Vista general): un pago al proveedor aplicado a las cuentas elegidas, la más antigua primero.
    Route::post('/lote/pago', [PaymentController::class, 'storeBatch'])->name('payments.batch')->middleware('permission:payments,create');

    // «Factura del proveedor»: adjuntar XML / PDF del CFDI (archivo compartido FinanceAttachment + FinanceCfdi). Ver, descargar,
    // quitar y los archivos de la pestaña «Archivos» usan las rutas compartidas admin.finance-attachments.*.
    Route::post('/{payable}/cfdi', [CfdiController::class, 'store'])->name('cfdi.store')->whereNumber('payable')->middleware('permission:payables,edit');

    // Diálogo Eliminar (lo usan el listado y la ficha).
    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('delete.dependencies');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('delete.destroy')->middleware('permission:payables,delete');
});
