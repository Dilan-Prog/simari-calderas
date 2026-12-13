<?php

use App\Http\Controllers\Backend\ClientsV2\FichaController;
use Illuminate\Support\Facades\Route;

// Clientes — vista SAP (v2): Ficha Ver / Editar / Crear. Hereda prefijo /admin y nombre admin.
Route::prefix('clientes-v2')->name('clients-v2.')->middleware(['permission:clients', 'sap.clients'])->group(function () {
    Route::get('/{customer}', [FichaController::class, 'show'])->name('show')->whereNumber('customer');
});
