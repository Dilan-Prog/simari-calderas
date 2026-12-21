<?php

use App\Http\Controllers\Backend\ProductsV2\ListController;
use Illuminate\Support\Facades\Route;

// Productos — Índice (DataTable): guardar la edición en celda. Además de «Productos: editar» pide el
// permiso propio «Productos: editar en DataTable» (acción Editar), que se asigna por rol en Roles.
Route::prefix('productos-v2')->name('products-v2.')->middleware(['permission:products', 'sap.ui'])->group(function () {
    Route::post('/celdas', [ListController::class, 'saveCells'])->name('cells')
        ->middleware(['permission:products,edit', 'permission:products-grid-edit,edit']);
    Route::get('/celdas/texto', [ListController::class, 'cellText'])->name('cells.text')
        ->middleware(['permission:products,edit', 'permission:products-grid-edit,edit']);
});
