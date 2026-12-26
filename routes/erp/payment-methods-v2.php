<?php

use App\Http\Controllers\Backend\PaymentMethodsV2\DeleteController;
use App\Http\Controllers\Backend\PaymentMethodsV2\FichaController;
use App\Http\Controllers\Backend\PaymentMethodsV2\ListController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Métodos de Pago — vista SAP (v2), Ecommerce-payment-methods.dc.html. Hereda prefijo /admin, nombre admin. y web+auth.
// Mismo permiso que la pantalla clásica (admin.payment-methods.*), que sigue disponible.
Route::prefix('metodos-pago-v2')->name('payment-methods-v2.')->middleware('permission:payment-methods')->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/celdas', [ListController::class, 'saveCells'])->name('cells')->middleware('permission:payment-methods,edit');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:payment-methods,edit');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:payment-methods,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:payment-methods,create');
    Route::get('/{method}', [FichaController::class, 'show'])->name('show')->whereNumber('method');
    Route::get('/{method}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('method')->middleware('permission:payment-methods,edit');
    Route::put('/{method}', [FichaController::class, 'update'])->name('update')->whereNumber('method')->middleware('permission:payment-methods,edit');
    Route::get('/{method}/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies')->whereNumber('method');
    Route::delete('/{method}', [DeleteController::class, 'destroy'])->name('destroy')->whereNumber('method')->middleware('permission:payment-methods,delete');
});
