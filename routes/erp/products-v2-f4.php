<?php

use App\Http\Controllers\Backend\ProductsV2\ValueHelpController;
use Illuminate\Support\Facades\Route;

// Productos — vista SAP (v2): ayuda de valores F4 («lupa»). Hereda prefijo /admin y nombre admin.
Route::prefix('productos-v2')->name('products-v2.')->middleware(['permission:products', 'sap.ui'])->group(function () {
    Route::get('/f4/{entity}', [ValueHelpController::class, 'index'])->name('f4')->where('entity', '[a-z\-]+');
    Route::post('/f4/{entity}', [ValueHelpController::class, 'store'])->name('f4.store')->where('entity', '[a-z\-]+');
});
