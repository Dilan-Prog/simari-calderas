<?php

use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use App\Http\Controllers\Backend\StockCountsV2\DeleteController;
use App\Http\Controllers\Backend\StockCountsV2\FichaController;
use App\Http\Controllers\Backend\StockCountsV2\ListController;
use Illuminate\Support\Facades\Route;

// Conteos físicos — vista SAP (v2), Logistica-stock-counts.dc.html. Hereda prefijo /admin y nombre admin.
// Permisos = los de la pantalla clásica (stock-counts). La lógica de stock es StockCountService.
// Sin interruptor propio, como Documentos de inventario. {count} numérico. Sin Editar del encabezado (diseño).
Route::prefix('conteos-fisicos-v2')->name('stock-counts-v2.')->middleware(['permission:stock-counts'])->group(function () {
    // Vista general (hoja ALV)
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:stock-counts,edit');
    Route::get('/exportar', [FichaController::class, 'export'])->name('export');

    // Variantes de la hoja: tabla compartida sap_grid_layouts con grid=stock-counts-v2 (el JS la manda).
    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    // Lupa F4 de productos (Crear · productos seleccionados)
    Route::get('/f4/productos', [FichaController::class, 'products'])->name('f4.products');

    // Ficha
    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:stock-counts,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:stock-counts,create');
    Route::get('/{count}', [FichaController::class, 'show'])->name('show')->whereNumber('count');
    Route::patch('/{count}/lineas/{line}', [FichaController::class, 'saveLine'])->name('lines.update')->whereNumber('count')->whereNumber('line')->middleware('permission:stock-counts,edit');
    Route::post('/{count}/cerrar', [FichaController::class, 'close'])->name('close')->whereNumber('count')->middleware('permission:stock-counts,edit');
    Route::post('/{count}/ajustar', [FichaController::class, 'adjust'])->name('adjust')->whereNumber('count')->middleware('permission:stock-counts,edit');

    // Eliminar (diálogo con dependencias; solo abiertos o en conteo)
    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('delete.dependencies');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('delete.destroy')->middleware('permission:stock-counts,delete');
});
