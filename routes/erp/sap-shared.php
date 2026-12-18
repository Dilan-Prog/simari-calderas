<?php

use App\Http\Controllers\Backend\Sap\TableExportController;
use Illuminate\Support\Facades\Route;

// Capa SAP compartida (todas las fichas v2). Hereda prefijo /admin, nombre admin. y web+auth.
Route::post('/sap/tabla/exportar', TableExportController::class)->name('sap.table-export');
