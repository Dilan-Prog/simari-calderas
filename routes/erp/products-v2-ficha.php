<?php

use App\Http\Controllers\Backend\ProductsV2\DocumentController;
use App\Http\Controllers\Backend\ProductsV2\FichaController;
use Illuminate\Support\Facades\Route;

// Productos v2 (estilo SAP) — Ficha: Ver / Editar / Crear. Guardar usa admin.products.store/update.
Route::prefix('productos-v2')
    ->name('products-v2.')
    ->middleware(['permission:products', 'sap.ui'])
    ->group(function () {
        Route::get('/nuevo', [FichaController::class, 'create'])->name('create')->middleware('permission:products,create');
        Route::get('/slug-disponible', [FichaController::class, 'slugCheck'])->name('slug-check');
        Route::get('/{id}', [FichaController::class, 'show'])->name('show')->whereNumber('id');
        // «Quitar» de la Documentación técnica (también el PDF roto): borra el renglón al momento.
        Route::delete('/{id}/documentos/{doc}', [DocumentController::class, 'destroy'])->name('documents.destroy')
            ->whereNumber(['id', 'doc'])->middleware('permission:products,edit');
    });
