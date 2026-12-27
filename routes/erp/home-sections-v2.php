<?php

use App\Http\Controllers\Backend\HomeSectionsV2\DeleteController;
use App\Http\Controllers\Backend\HomeSectionsV2\FichaController;
use App\Http\Controllers\Backend\HomeSectionsV2\ListController;
use App\Http\Controllers\Backend\HomeSectionsV2\SlideFichaController;
use App\Http\Controllers\Backend\HomeSectionsV2\SlideListController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Secciones del sitio y slides del slider (Ecommerce › Inicio - Secciones). Hereda /admin y el middleware admin.
Route::prefix('inicio-secciones-v2')->name('home-sections-v2.')->middleware(['permission:home-sections'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:home-sections,edit');
    // Vista previa de «Productos que mostrará»: solo lee.
    Route::post('/productos', [FichaController::class, 'products'])->name('products');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('destroy')->middleware('permission:home-sections,delete');

    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:home-sections,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:home-sections,create');
    Route::get('/{section}', [FichaController::class, 'show'])->name('show')->whereNumber('section');
    Route::get('/{section}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('section')->middleware('permission:home-sections,edit');
    Route::put('/{section}', [FichaController::class, 'update'])->name('update')->whereNumber('section')->middleware('permission:home-sections,edit');

    Route::prefix('{section}/slides')->name('slides.')->whereNumber('section')->group(function () {
        Route::get('/', [SlideListController::class, 'index'])->name('index');
        Route::get('/datos', [SlideListController::class, 'data'])->name('data');
        Route::post('/lote', [SlideListController::class, 'bulk'])->name('bulk')->middleware('permission:home-sections,edit');
        Route::post('/reordenar', [SlideListController::class, 'reorder'])->name('reorder')->middleware('permission:home-sections,edit');
        Route::post('/eliminar/dependencias', [SlideFichaController::class, 'dependencies'])->name('dependencies');
        Route::delete('/eliminar', [SlideFichaController::class, 'destroy'])->name('destroy')->middleware('permission:home-sections,delete');
        Route::get('/crear', [SlideFichaController::class, 'create'])->name('create')->middleware('permission:home-sections,create');
        Route::post('/', [SlideFichaController::class, 'store'])->name('store')->middleware('permission:home-sections,create');
        Route::get('/{slide}', [SlideFichaController::class, 'show'])->name('show')->whereNumber('slide');
        Route::get('/{slide}/editar', [SlideFichaController::class, 'edit'])->name('edit')->whereNumber('slide')->middleware('permission:home-sections,edit');
        Route::put('/{slide}', [SlideFichaController::class, 'update'])->name('update')->whereNumber('slide')->middleware('permission:home-sections,edit');
    });
});
