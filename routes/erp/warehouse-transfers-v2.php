<?php

use App\Http\Controllers\Backend\ProductsV2\GridLayoutController;
use App\Http\Controllers\Backend\WarehouseTransfersV2\DeleteController;
use App\Http\Controllers\Backend\WarehouseTransfersV2\FichaController;
use App\Http\Controllers\Backend\WarehouseTransfersV2\ListController;
use App\Http\Controllers\Backend\WarehouseTransfersV2\ValueHelpController;
use Illuminate\Support\Facades\Route;

// Traspasos de almacén — vista SAP (v2), Logistica-warehouse-transfers.dc.html. Hereda prefijo /admin y nombre admin.
// Permisos = los de la pantalla clásica (warehouse-transfers). La lógica de stock es WarehouseTransferService.
// Sin interruptor propio, como Documentos de inventario (la otra pantalla de Logística en estilo SAP). {transfer} numérico.
Route::prefix('traspasos-v2')->name('warehouse-transfers-v2.')->middleware(['permission:warehouse-transfers'])->group(function () {
    // Vista general (hoja ALV)
    Route::get('/', [ListController::class, 'index'])->name('index');
    Route::get('/datos', [ListController::class, 'data'])->name('data');
    Route::post('/lote', [ListController::class, 'bulk'])->name('bulk')->middleware('permission:warehouse-transfers,edit');

    // Variantes de la hoja: tabla compartida sap_grid_layouts con grid=warehouse-transfers-v2 (el JS la manda).
    Route::get('/layouts', [GridLayoutController::class, 'index'])->name('layouts.index');
    Route::post('/layouts', [GridLayoutController::class, 'store'])->name('layouts.store');
    Route::put('/layouts/{layout}', [GridLayoutController::class, 'update'])->name('layouts.update')->whereNumber('layout');
    Route::delete('/layouts/{layout}', [GridLayoutController::class, 'destroy'])->name('layouts.destroy')->whereNumber('layout');

    // Ayudas de valores (lupa F4) y saldos del origen
    Route::get('/f4/productos', [ValueHelpController::class, 'products'])->name('f4.products');
    Route::get('/saldos', [FichaController::class, 'balancesJson'])->name('balances');

    // Ficha
    Route::get('/crear', [FichaController::class, 'create'])->name('create')->middleware('permission:warehouse-transfers,create');
    Route::post('/', [FichaController::class, 'store'])->name('store')->middleware('permission:warehouse-transfers,create');
    Route::get('/{transfer}', [FichaController::class, 'show'])->name('show')->whereNumber('transfer');
    Route::get('/{transfer}/editar', [FichaController::class, 'edit'])->name('edit')->whereNumber('transfer')->middleware('permission:warehouse-transfers,edit');
    Route::put('/{transfer}', [FichaController::class, 'update'])->name('update')->whereNumber('transfer')->middleware('permission:warehouse-transfers,edit');
    Route::post('/{transfer}/enviar', [FichaController::class, 'ship'])->name('ship')->whereNumber('transfer')->middleware('permission:warehouse-transfers,edit');
    Route::post('/{transfer}/recibir', [FichaController::class, 'receive'])->name('receive')->whereNumber('transfer')->middleware('permission:warehouse-transfers,edit');
    Route::post('/{transfer}/cancelar', [FichaController::class, 'cancel'])->name('cancel')->whereNumber('transfer')->middleware('permission:warehouse-transfers,edit');

    // Eliminar (diálogo con dependencias; solo borradores)
    Route::post('/eliminar/dependencias', [DeleteController::class, 'dependencies'])->name('delete.dependencies');
    Route::delete('/eliminar', [DeleteController::class, 'destroy'])->name('delete.destroy')->middleware('permission:warehouse-transfers,delete');
});
