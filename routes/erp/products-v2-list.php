<?php

use App\Http\Controllers\Backend\ProductsV2\FavoriteController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use App\Http\Controllers\Backend\ProductsV2\ListController;
use App\Http\Controllers\Backend\ProductsV2\MaterialTypeController;
use Illuminate\Support\Facades\Route;

// Productos — vista SAP (v2): Vista general (List Report). Hereda prefijo /admin y nombre admin.
// Ver nota de la bóveda 66-Productos-SAP-Plan-de-Integracion.
Route::prefix('productos-v2')->name('products-v2.')->middleware(['permission:products', 'sap.ui'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::get('/kpis', [ListController::class, 'kpis'])->name('kpis');
    Route::post('/copiar', [ListController::class, 'copy'])->name('copy')->middleware('permission:products,create');

    Route::post('/favoritos', [FavoriteController::class, 'toggle'])->name('favorites.toggle');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::get('/tipos-de-material', [MaterialTypeController::class, 'index'])->name('material-types.index');
    Route::post('/tipos-de-material', [MaterialTypeController::class, 'store'])->name('material-types.store')->middleware('permission:products,edit');
    Route::put('/tipos-de-material/{materialType}', [MaterialTypeController::class, 'update'])->name('material-types.update')->middleware('permission:products,edit')->whereNumber('materialType');
    Route::post('/tipos-de-material/{materialType}/estatus', [MaterialTypeController::class, 'toggleActive'])->name('material-types.toggle-active')->middleware('permission:products,edit')->whereNumber('materialType');
});
