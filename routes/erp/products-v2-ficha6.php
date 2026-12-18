<?php

use App\Http\Controllers\Backend\ProductsV2\DraftController;
use App\Http\Controllers\Backend\ProductsV2\LockController;
use App\Http\Controllers\Backend\ProductsV2\SpecTemplateController;
use Illuminate\Support\Facades\Route;

// Productos v2 — fase 6 de la ficha: bloqueo de edición, borrador como versión aparte y plantillas de specs.
Route::prefix('productos-v2')
    ->name('products-v2.')
    ->middleware(['permission:products', 'sap.ui'])
    ->group(function () {
        Route::prefix('/{id}/bloqueo')->whereNumber('id')->name('lock.')->group(function () {
            Route::get('/', [LockController::class, 'status'])->name('status');
            Route::post('/tomar', [LockController::class, 'acquire'])->name('acquire')->middleware('permission:products,edit');
            Route::post('/latido', [LockController::class, 'heartbeat'])->name('heartbeat')->middleware('permission:products,edit');
            Route::post('/soltar', [LockController::class, 'release'])->name('release');
            Route::post('/tomar-control', [LockController::class, 'takeover'])->name('takeover')->middleware('permission:products,edit');
        });

        Route::prefix('/{id}/borrador')->whereNumber('id')->name('draft.')->middleware('permission:products,edit')->group(function () {
            Route::get('/', [DraftController::class, 'show'])->name('show');
            Route::post('/', [DraftController::class, 'store'])->name('store');
            Route::delete('/', [DraftController::class, 'destroy'])->name('destroy');
            Route::post('/publicar', [DraftController::class, 'publish'])->name('publish');
        });

        Route::get('/plantillas-specs', [SpecTemplateController::class, 'index'])->name('spec-templates')->middleware('permission:categories');
        Route::get('/plantillas-specs/categoria/{category}', [SpecTemplateController::class, 'forCategory'])->name('spec-templates.category')->whereNumber('category');
        Route::middleware('permission:categories,edit')->group(function () {
            Route::post('/plantillas-specs', [SpecTemplateController::class, 'store'])->name('spec-templates.store');
            Route::put('/plantillas-specs/{template}', [SpecTemplateController::class, 'update'])->name('spec-templates.update')->whereNumber('template');
            Route::delete('/plantillas-specs/{template}', [SpecTemplateController::class, 'destroy'])->name('spec-templates.destroy')->whereNumber('template');
            Route::post('/plantillas-specs/categoria/{category}/orden', [SpecTemplateController::class, 'reorder'])->name('spec-templates.reorder')->whereNumber('category');
        });
    });
