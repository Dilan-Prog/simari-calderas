<?php

use App\Http\Controllers\Backend\BlogV2\DeleteController;
use App\Http\Controllers\Backend\BlogV2\FichaController;
use App\Http\Controllers\Backend\BlogV2\ListController;
use App\Http\Controllers\Backend\BlogV2\ValueHelpController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Blog de la tienda (Ecommerce › Blog). Hereda /admin y el middleware admin. La parte pública (/blog) está en routes/web.php.
Route::prefix('blog-v2')->name('blog-v2.')->middleware(['permission:blog'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:blog,edit');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    // Lupas F4. Dar de alta categorías y etiquetas pide crear o editar (se revisa en el controlador).
    Route::get('/f4/{entity}', [ValueHelpController::class, 'index'])->name('f4')->where('entity', 'categories|tags|authors|products');
    Route::post('/f4/{entity}', [ValueHelpController::class, 'store'])->name('f4.store')->where('entity', 'categories|tags');
    Route::put('/f4/categories/{category}', [ValueHelpController::class, 'update'])->name('f4.update')->whereNumber('category')->middleware('permission:blog,edit');
    Route::delete('/f4/categories/{category}', [ValueHelpController::class, 'destroy'])->name('f4.destroy')->whereNumber('category')->middleware('permission:blog,delete');

    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies')->middleware('permission:blog,delete');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('destroy')->middleware('permission:blog,delete');
    Route::post('/{id}/restaurar', [DeleteController::class, 'restore'])->name('restore')->whereNumber('id')->middleware('permission:blog,edit');

    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:blog,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:blog,create');
    Route::get('/{post}', [FichaController::class, 'show'])->name('show')->whereNumber('post')->withTrashed();
    Route::get('/{post}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('post')->withTrashed()->middleware('permission:blog,edit');
    Route::put('/{post}', [FichaController::class, 'update'])->name('update')->whereNumber('post')->middleware('permission:blog,edit');
});
