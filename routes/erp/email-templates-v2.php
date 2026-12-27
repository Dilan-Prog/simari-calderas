<?php

use App\Http\Controllers\Backend\EmailTemplatesV2\DeleteController;
use App\Http\Controllers\Backend\EmailTemplatesV2\FichaController;
use App\Http\Controllers\Backend\EmailTemplatesV2\ListController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Plantillas de correo de toda la tienda (Comunicación, aprobado el 27 dic 2026). Hereda /admin y el middleware admin;
// mismo permiso que las plantillas de Email Marketing. Elegirlas al enviar pide el permiso de cada módulo.
Route::prefix('plantillas-correo-v2')->name('email-templates-v2.')->middleware(['permission:email-marketing'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:email-marketing,edit');

    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('dependencies');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('destroy')->middleware('permission:email-marketing,delete');

    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:email-marketing,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:email-marketing,create');
    Route::post('/bloques', [FichaController::class, 'blocks'])->name('blocks');
    Route::get('/diseno-base', [FichaController::class, 'starter'])->name('starter');
    Route::post('/vista-previa', [FichaController::class, 'preview'])->name('preview-draft');
    Route::get('/{template}', [FichaController::class, 'show'])->name('show')->whereNumber('template');
    Route::get('/{template}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('template')->middleware('permission:email-marketing,edit');
    Route::get('/{template}/vista-previa', [FichaController::class, 'preview'])->name('preview')->whereNumber('template');
    Route::post('/{template}/prueba', [FichaController::class, 'test'])->name('test')->whereNumber('template')->middleware(['permission:email-marketing,edit', 'throttle:10,1']);
    Route::put('/{template}', [FichaController::class, 'update'])->name('update')->whereNumber('template')->middleware('permission:email-marketing,edit');
});
