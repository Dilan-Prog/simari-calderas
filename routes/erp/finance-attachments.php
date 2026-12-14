<?php

use App\Http\Controllers\Backend\Finance\FinanceAttachmentController;
use Illuminate\Support\Facades\Route;

// Archivos privados de Finanzas (CxC, CxP, pagos). Hereda prefijo /admin y nombre admin.
// El permiso (módulo del documento dueño: receivables / payables / payments) lo revisa el controlador.
Route::prefix('finanzas/adjuntos')->name('finance-attachments.')->group(function () {
    Route::post('/', [FinanceAttachmentController::class, 'store'])->name('store');
    Route::get('/{attachment}', [FinanceAttachmentController::class, 'show'])->name('show')->whereNumber('attachment');
    Route::get('/{attachment}/descargar', [FinanceAttachmentController::class, 'download'])->name('download')->whereNumber('attachment');
    Route::delete('/{attachment}', [FinanceAttachmentController::class, 'destroy'])->name('destroy')->whereNumber('attachment');
});
