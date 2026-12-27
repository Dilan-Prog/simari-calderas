<?php

use App\Http\Controllers\Backend\MenusV2\DeleteController;
use App\Http\Controllers\Backend\MenusV2\FichaController;
use App\Http\Controllers\Backend\MenusV2\ItemDeleteController;
use App\Http\Controllers\Backend\MenusV2\ItemFichaController;
use App\Http\Controllers\Backend\MenusV2\ItemListController;
use App\Http\Controllers\Backend\MenusV2\ItemMoveController;
use App\Http\Controllers\Backend\MenusV2\ListController;
use App\Http\Controllers\Backend\MenusV2\TargetController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Menús del sitio y sus elementos (Ecommerce › Menús). Hereda /admin y el middleware admin.
Route::prefix('menus-v2')->name('menus-v2.')->middleware(['permission:menu'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:menu,edit');
    Route::get('/destinos/{type}', TargetController::class)->name('targets');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('destroy')->middleware('permission:menu,delete');

    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:menu,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:menu,create');
    Route::get('/{menu}', [FichaController::class, 'show'])->name('show')->whereNumber('menu');
    Route::get('/{menu}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('menu')->middleware('permission:menu,edit');
    Route::put('/{menu}', [FichaController::class, 'update'])->name('update')->whereNumber('menu')->middleware('permission:menu,edit');

    // Elementos de un menú. scopeBindings: el elemento tiene que ser de ese menú (si no, 404).
    Route::prefix('{menu}/elementos')->name('items.')->whereNumber('menu')->scopeBindings()->group(function () {
        Route::get('/', [ItemListController::class, 'index'])->name('index');
        Route::get('/datos', [ItemListController::class, 'data'])->name('data');
        Route::post('/lote', [ItemListController::class, 'bulk'])->name('bulk')->middleware('permission:menu,edit');
        Route::post('/reordenar', [ItemMoveController::class, 'reorder'])->name('reorder')->middleware('permission:menu,edit');

        Route::post('/eliminar/dependencias', [ItemDeleteController::class, 'dependencies'])->name('dependencies');
        Route::delete('/eliminar', [ItemDeleteController::class, 'destroy'])->name('destroy')->middleware('permission:menu,delete');

        Route::get('/crear', [ItemFichaController::class, 'create'])->name('create')->middleware('permission:menu,create');
        Route::post('/', [ItemFichaController::class, 'store'])->name('store')->middleware('permission:menu,create');
        Route::get('/{item}', [ItemFichaController::class, 'show'])->name('show')->whereNumber('item');
        Route::get('/{item}/editar', [ItemFichaController::class, 'edit'])->name('edit')->whereNumber('item')->middleware('permission:menu,edit');
        Route::put('/{item}', [ItemFichaController::class, 'update'])->name('update')->whereNumber('item')->middleware('permission:menu,edit');
        Route::get('/{item}/padres', [ItemMoveController::class, 'parents'])->name('parents')->whereNumber('item');
        Route::post('/{item}/anidar', [ItemMoveController::class, 'nest'])->name('nest')->whereNumber('item')->middleware('permission:menu,edit');
    });
});
