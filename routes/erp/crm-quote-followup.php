<?php

use App\Http\Controllers\Backend\Crm\QuoteFollowUpController;
use Illuminate\Support\Facades\Route;

// «Dar seguimiento» a una cotización (lead + negocio + tarea en la Bandeja de leads).
// Se carga dentro del grupo admin. Requiere ver cotizaciones y crear en la Bandeja de leads.
Route::post('cotizaciones/{quote}/seguimiento', [QuoteFollowUpController::class, 'store'])
    ->whereNumber('quote')
    ->middleware(['permission:quotes', 'permission:leads-inbox,create'])
    ->name('quotes.follow-up');
