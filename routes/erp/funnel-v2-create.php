<?php

use App\Http\Controllers\Backend\FunnelV2\CreateController;
use Illuminate\Support\Facades\Route;

// Embudo de Venta · Crear v2 (nuevo chat o lead desde el Embudo): pantalla «crear» de VentasCRM-sales-funnel.dc.html.
// Hereda prefijo /admin, nombre admin. y web+auth. Contrato: side-session-notes/contratos-audiencias-config-embudo-sap.md
// (Round 2, CREA). routes/erp/funnel-v2.php no usa embudo-v2/crear (solo /, /datos, /leads/*, /configuracion).
// GET acepta ?pipeline_id=&stage=&account=&agent= para llegar con la etapa del tablero ya elegida.
Route::prefix('embudo-v2/crear')->name('funnel-v2.')
    ->middleware(['permission:sales-funnel', 'permission:sales-funnel,edit', 'sap.funnel:create'])
    ->group(function () {
        Route::get('/', [CreateController::class, 'create'])->name('create');
        Route::post('/', [CreateController::class, 'store'])->name('store');
    });
