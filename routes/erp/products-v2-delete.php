<?php

use App\Http\Controllers\Backend\ProductsV2\DeleteController;
use Illuminate\Support\Facades\Route;

// Productos — vista SAP (v2): Eliminar («Dónde se usa», Desactivar en su lugar con Deshacer, borrado
// definitivo sin papelera). Hereda prefijo /admin y nombre admin. Ver nota 66-Productos-SAP-Plan-de-Integracion.
Route::prefix('productos-v2')->name('products-v2.')->middleware(['permission:products', 'sap.ui'])->group(function () {
    Route::get('/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies');
    Route::post('/desactivar', [DeleteController::class, 'deactivate'])->name('deactivate')->middleware('permission:products,edit');
    Route::post('/reactivar', [DeleteController::class, 'reactivate'])->name('reactivate')->middleware('permission:products,edit');
    Route::post('/eliminar', [DeleteController::class, 'destroy'])->name('destroy')->middleware('permission:products,delete');
});
