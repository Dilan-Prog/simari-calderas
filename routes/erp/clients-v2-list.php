<?php

use App\Http\Controllers\Backend\ClientsV2\ListController;
use Illuminate\Support\Facades\Route;

// Clientes — vista SAP (v2): Vista general «Índice de clientes». Hereda prefijo /admin y nombre admin.
// Ver nota de la bóveda 68-Clientes-SAP-Integracion. {customer} siempre numérico (el archivo de la ficha
// también declara rutas bajo el mismo prefijo).
Route::prefix('clientes-v2')->name('clients-v2.')->middleware(['permission:clients', 'sap.clients'])->group(function () {
    Route::get('/', [ListController::class, 'index'])->name('index');
});
