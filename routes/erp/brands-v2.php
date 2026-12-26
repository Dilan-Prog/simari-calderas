<?php

use App\Http\Controllers\Backend\BrandsV2\DeleteController;
use App\Http\Controllers\Backend\BrandsV2\FichaController;
use App\Http\Controllers\Backend\BrandsV2\ListController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Marcas de la tienda (Ecommerce › Marcas, aprobado el 26 dic 2026). Hereda /admin y el middleware admin. La edición
// masiva sigue en su ruta de siempre (admin.brands.bulk-edit).
Route::prefix('marcas-v2')->name('brands-v2.')->middleware(['permission:brands'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:brands,edit');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('destroy')->middleware('permission:brands,delete');

    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:brands,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:brands,create');
    Route::get('/{brand}', [FichaController::class, 'show'])->name('show')->whereNumber('brand');
    Route::get('/{brand}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('brand')->middleware('permission:brands,edit');
    Route::put('/{brand}', [FichaController::class, 'update'])->name('update')->whereNumber('brand')->middleware('permission:brands,edit');
});
