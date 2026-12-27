<?php

use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use App\Http\Controllers\Backend\ShippingRulesV2\DeleteController;
use App\Http\Controllers\Backend\ShippingRulesV2\FichaController;
use App\Http\Controllers\Backend\ShippingRulesV2\ListController;
use Illuminate\Support\Facades\Route;

// Reglas de envío de la tienda (Ecommerce › Reglas de Envío). Hereda /admin y el middleware admin.
Route::prefix('reglas-envio-v2')->name('shipping-rules-v2.')->middleware(['permission:shipping-rules'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:shipping-rules,edit');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('destroy')->middleware('permission:shipping-rules,delete');

    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:shipping-rules,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:shipping-rules,create');
    Route::get('/{rule}', [FichaController::class, 'show'])->name('show')->whereNumber('rule');
    Route::get('/{rule}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('rule')->middleware('permission:shipping-rules,edit');
    Route::put('/{rule}', [FichaController::class, 'update'])->name('update')->whereNumber('rule')->middleware('permission:shipping-rules,edit');
});
