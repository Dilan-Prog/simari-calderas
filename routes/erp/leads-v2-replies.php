<?php

use App\Http\Controllers\Backend\LeadsV2\QuickReplyDeleteController;
use App\Http\Controllers\Backend\LeadsV2\QuickReplyFichaController;
use App\Http\Controllers\Backend\LeadsV2\QuickReplyListController;
use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use Illuminate\Support\Facades\Route;

// Respuestas rápidas — vista SAP (v2), VentasCRM-leads-inbox--respuestas-rapidas.dc.html (agente RR).
// Hereda prefijo /admin y nombre admin. Lectura con leads-inbox (view); escrituras con leads-inbox,edit
// (igual que la pantalla clásica admin.leads-inbox.quick-replies.*). {reply} siempre numérico.
Route::prefix('leads-v2/respuestas-rapidas')->name('leads-v2.quick-replies.')
    ->middleware(['permission:leads-inbox', 'sap.leads:respuestas'])->group(function () {
        // Vista general (hoja ALV)
        Route::get('/', [QuickReplyListController::class, 'index'])->name('index');
        Route::get('/datos', [QuickReplyListController::class, 'data'])->name('data');
        Route::post('/celdas', [QuickReplyListController::class, 'saveCells'])->name('cells')->middleware('permission:leads-inbox,edit');
        Route::post('/lote', [QuickReplyListController::class, 'bulk'])->name('bulk')->middleware('permission:leads-inbox,edit');

        // Variantes de la hoja: tabla compartida sap_grid_layouts con grid=leads-v2-replies (el JS la manda).
        Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
        Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
        Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
        Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

        // Eliminar (definitivo, sin papelera) con «Dónde se usa» y la alternativa «Desactivar»
        Route::get('/eliminar/revisar', [QuickReplyDeleteController::class, 'check'])->name('delete.check');
        Route::post('/eliminar', [QuickReplyDeleteController::class, 'apply'])->name('delete.apply')->middleware('permission:leads-inbox,edit');

        // Ficha
        Route::get('/crear', [QuickReplyFichaController::class, 'create'])->name('create')->middleware('permission:leads-inbox,edit');
        Route::post('/', [QuickReplyFichaController::class, 'store'])->name('store')->middleware('permission:leads-inbox,edit');
        Route::get('/{reply}', [QuickReplyFichaController::class, 'show'])->name('show')->whereNumber('reply');
        Route::get('/{reply}/editar', [QuickReplyFichaController::class, 'edit'])->name('edit')->whereNumber('reply')->middleware('permission:leads-inbox,edit');
        Route::put('/{reply}', [QuickReplyFichaController::class, 'update'])->name('update')->whereNumber('reply')->middleware('permission:leads-inbox,edit');

        // Menú de la fila: «Subir en el orden» / «Bajar en el orden»
        Route::post('/{reply}/orden', [QuickReplyListController::class, 'reorder'])->name('reorder')->whereNumber('reply')->middleware('permission:leads-inbox,edit');
    });
