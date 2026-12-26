<?php

use App\Http\Controllers\Backend\CategoriesV2\DeleteController;
use App\Http\Controllers\Backend\CategoriesV2\FichaController;
use App\Http\Controllers\Backend\CategoriesV2\ListController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Categorías del catálogo (Ecommerce › Categorías, aprobado el 26 dic 2026). Hereda /admin y el middleware admin. El
// editor en vivo y los filtros técnicos siguen en sus rutas de siempre (admin.categories.live-editor / .filters).
Route::prefix('categorias-v2')->name('categories-v2.')->middleware(['permission:categories'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:categories,edit');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('destroy')->middleware('permission:categories,delete');

    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:categories,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:categories,create');
    Route::get('/{category}', [FichaController::class, 'show'])->name('show')->whereNumber('category');
    Route::get('/{category}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('category')->middleware('permission:categories,edit');
    Route::put('/{category}', [FichaController::class, 'update'])->name('update')->whereNumber('category')->middleware('permission:categories,edit');
    Route::delete('/{category}/productos/{product}', [FichaController::class, 'detachProduct'])->name('products.detach')->whereNumber(['category', 'product'])->middleware('permission:categories,edit');
});
