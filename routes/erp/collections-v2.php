<?php

use App\Http\Controllers\Backend\CollectionsV2\DeleteController;
use App\Http\Controllers\Backend\CollectionsV2\FichaController;
use App\Http\Controllers\Backend\CollectionsV2\ListController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Colecciones de la tienda (Ecommerce › Colecciones, aprobado el 26 dic 2026). Hereda /admin y el middleware admin. El
// editor en vivo sigue en su ruta de siempre (admin.collections.live-editor).
Route::prefix('colecciones-v2')->name('collections-v2.')->middleware(['permission:collections'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:collections,edit');
    Route::post('/conteo', [FichaController::class, 'count'])->name('count')->middleware('permission:collections,edit');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('destroy')->middleware('permission:collections,delete');

    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:collections,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:collections,create');
    Route::get('/{collection}', [FichaController::class, 'show'])->name('show')->whereNumber('collection');
    Route::get('/{collection}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('collection')->middleware('permission:collections,edit');
    Route::put('/{collection}', [FichaController::class, 'update'])->name('update')->whereNumber('collection')->middleware('permission:collections,edit');
});
