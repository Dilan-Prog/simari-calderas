<?php

use App\Http\Controllers\Backend\FunnelV2\ActionsController;
use App\Http\Controllers\Backend\FunnelV2\BoardController;
use Illuminate\Support\Facades\Route;

// Embudo de Venta — vista SAP (v2): Vista general (Embudo-vista.dc.html). Hereda prefijo /admin, nombre admin.
// y web+auth. Contrato: side-session-notes/contratos-leads-embudo-sap.md (FUNNEL). Mover, nuevo chat, crear negocio y
// reasignar en conversaciones usan los endpoints JSON del Embudo clásico (admin.whatsapp-funnel.*).
Route::prefix('embudo-v2')->name('funnel-v2.')->middleware(['permission:sales-funnel', 'sap.funnel'])->group(function () {
    Route::get('/', [BoardController::class, 'index'])->name('index');
    Route::get('/datos', [BoardController::class, 'data'])->name('data');

    Route::middleware('permission:sales-funnel,edit')->group(function () {
        Route::post('/leads/{lead}/asignar', [ActionsController::class, 'assignLead'])->whereNumber('lead')->name('lead.assign');
        Route::post('/leads/{lead}/negocio', [ActionsController::class, 'leadDeal'])->whereNumber('lead')->name('lead.deal');
        Route::post('/configuracion', [ActionsController::class, 'settings'])->name('settings');
    });
});
