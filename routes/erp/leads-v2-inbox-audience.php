<?php

use App\Http\Controllers\Backend\LeadsV2\InboxAudienceController;
use Illuminate\Support\Facades\Route;

// «Agregar a audiencia…» desde el Inbox de correo / Inbox de entrada v2. Hereda prefijo /admin, nombre admin. y web+auth.
// Interruptor ui.sap_inbox_audience (sap.audiences:inbox = SapAudiencesUi::inboxAddEnabled, incluye audiences editar).
// Contrato: side-session-notes/contratos-audiencias-config-embudo-sap.md (INB).
Route::prefix('leads-v2/audiencias')
    ->name('leads-v2.audiences.')
    ->middleware(['permission:leads-inbox', 'sap.audiences:inbox'])
    ->group(function () {
        Route::get('/opciones', [InboxAudienceController::class, 'options'])->name('options');
        Route::get('/lead/{lead}', [InboxAudienceController::class, 'lead'])->whereNumber('lead')->name('lead');
        Route::post('/agregar', [InboxAudienceController::class, 'add'])->name('add');
    });
