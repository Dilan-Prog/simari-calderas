<?php

use App\Http\Controllers\Backend\Crm\LeadMergeController;
use Illuminate\Support\Facades\Route;

// «Unificar» leads duplicados de la misma bandeja (tarjeta «Posible duplicado» de la ficha). Se carga dentro del grupo admin.
Route::prefix('leads/{lead}/unificar/{other}')->whereNumber(['lead', 'other'])->name('leads-inbox.merge.')
    ->middleware(['permission:leads-inbox', 'permission:leads-inbox,edit'])->group(function () {
        Route::get('/', [LeadMergeController::class, 'confirm'])->name('confirm');
        Route::post('/', [LeadMergeController::class, 'store'])->name('store');
    });
