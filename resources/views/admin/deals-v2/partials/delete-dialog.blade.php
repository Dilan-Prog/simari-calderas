{{--
    Eliminar — vista SAP de Negocios (v2). Lo incluyen el listado (index), la ficha (ficha/show) y la
    Papelera. El diálogo lo arma public/js/admin/sap/deals-delete.js:
      DealsV2.openDelete(ids, {onDone})  → «Dónde se usa», «Marcar como perdido» (recomendado, abre
                                           DealsV2.openClose('lost', ids) de LIST) o «Enviar a la papelera»
                                           con «Deshacer» en la barra de estado.
      DealsV2.openPurge(ids, {onDone})   → borrado definitivo desde la Papelera (escribir el folio).
    onDone({kind: 'deleted'|'restored'|'lost'|'purged', ids}).
    El partial carga su propio CSS/JS una sola vez (@pushOnce); si la página también los carga no pasa nada.
--}}
@php
    $dv2DelUser = auth()->user();
    $dv2DelR = \Illuminate\Support\Facades\Route::class;
@endphp
<div id="dealsV2DeleteConfig" hidden
     data-dependencies-url="{{ route('admin.deals-v2.dependencies') }}"
     data-destroy-url="{{ route('admin.deals-v2.destroy') }}"
     data-undo-url="{{ route('admin.deals-v2.undo') }}"
     data-purge-url="{{ route('admin.deals-v2.trash.purge') }}"
     data-trash-url="{{ route('admin.deals-v2.trash') }}"
     data-index-url="{{ $dv2DelR::has('admin.deals-v2.index') ? route('admin.deals-v2.index') : route('admin.deals.index') }}"
     data-days="{{ \App\Http\Controllers\Backend\DealsV2\DeleteController::TRASH_DAYS }}"
     data-can-delete="{{ $dv2DelUser && $dv2DelUser->hasPermission('deals', 'delete') ? '1' : '0' }}"
     data-can-edit="{{ $dv2DelUser && $dv2DelUser->hasPermission('deals', 'edit') ? '1' : '0' }}"></div>

@pushOnce('styles', 'dv2-io-css')
    <link rel="stylesheet" href="{{ asset('css/admin/sap/deals-io.css') }}?v={{ @filemtime(public_path('css/admin/sap/deals-io.css')) }}">
@endPushOnce
@pushOnce('scripts', 'dv2-delete-js')
    <script src="{{ asset('js/admin/sap/deals-delete.js') }}?v={{ @filemtime(public_path('js/admin/sap/deals-delete.js')) }}"></script>
@endPushOnce
