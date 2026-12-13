{{--
    Eliminar — vista SAP de Productos (v2). Lo incluyen el listado y la Ficha. El diálogo lo arma
    public/js/admin/sap/products-delete.js al recibir la acción `delete` de la barra de acciones.
    En la Ficha (ruta admin.products-v2.show) se usa $product, o el que se pase como $deleteProduct;
    en el listado se usa la selección (SAP.selection).
    Fase 6: eliminar manda a la papelera (30 días, con Deshacer); la alternativa recomendada sigue siendo
    «Desactivar en su lugar». El borrado definitivo vive en la Papelera (admin.products-v2.trash).
--}}
@php
    $sapDelUser = auth()->user();
    $sapDelProduct = $deleteProduct ?? (request()->routeIs('admin.products-v2.show') ? ($product ?? null) : null);
    $sapDelProductId = $sapDelProduct instanceof \App\Models\Products ? $sapDelProduct->id : null;
@endphp
<div id="sapDeleteConfig" hidden
     data-dependencies-url="{{ route('admin.products-v2.dependencies') }}"
     data-deactivate-url="{{ route('admin.products-v2.deactivate') }}"
     data-reactivate-url="{{ route('admin.products-v2.reactivate') }}"
     data-destroy-url="{{ route('admin.products-v2.destroy') }}"
     data-trash-restore-url="{{ Route::has('admin.products-v2.trash.restore') ? route('admin.products-v2.trash.restore') : '' }}"
     data-trash-url="{{ Route::has('admin.products-v2.trash') ? route('admin.products-v2.trash') : '' }}"
     data-trash-days="{{ \App\Services\Products\ProductTrash::DAYS }}"
     data-index-url="{{ Route::has('admin.products-v2.index') ? route('admin.products-v2.index') : url('/admin/productos-v2') }}"
     data-product-id="{{ $sapDelProductId }}"
     data-can-delete="{{ $sapDelUser && $sapDelUser->hasPermission('products', 'delete') ? '1' : '0' }}"
     data-can-edit="{{ $sapDelUser && $sapDelUser->hasPermission('products', 'edit') ? '1' : '0' }}"></div>


{{-- Estilos tomados literalmente de ProductoEliminar.dc.html (diálogos «Eliminar 1 producto» y «Eliminar en lote»). --}}
<style>
    .sap-dialog.sap-dialog--del { width: 660px; max-width: calc(100% - 48px); max-height: 800px; border-radius: 12px; box-shadow: 0 24px 70px rgba(20, 21, 22, .20); overflow: hidden; font-family: Inter, var(--sap-font, sans-serif); }
    .sap-dialog.sap-dialog--del-lote { width: 700px; }
    .sap-backdrop:has(> .sap-dialog--del) { padding-top: 48px; }
    .sap-backdrop:has(> .sap-dialog--del-lote) { padding-top: 72px; }
    .sap-dialog--del .sap-dialog__head { padding: 14px 18px; border-bottom: 1px solid #e6e8eb; gap: 10px; }
    .sap-dialog--del .sap-del__ico { width: 32px; height: 32px; border-radius: 8px; background: #fde8e8; color: #b91c1c; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .sap-dialog--del .sap-del__titles { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
    .sap-dialog--del .sap-dialog__title { margin: 0; font-size: 16px; font-weight: 800; color: #17191c; }
    .sap-dialog--del .sap-del__subtitle { font-size: 12.5px; color: #4b5563; }
    .sap-dialog--del .sap-del__subtitle[hidden] { display: none !important; }
    .sap-dialog--del .sap-dialog__x { width: 36px; height: 36px; padding: 0; border: 0; border-radius: 8px; background: transparent; color: #4b5563; display: flex; align-items: center; justify-content: center; cursor: pointer; }
    .sap-dialog--del .sap-dialog__x:hover { background: #f0f1f3; }
    .sap-dialog--del .sap-dialog__body { flex: 1; min-height: 0; overflow-y: auto; padding: 16px 18px; }
    .sap-dialog--del-lote .sap-dialog__body { padding: 14px 18px; }
    .sap-dialog--del .sap-dialog__foot { padding: 12px 18px; border-top: 1px solid #e6e8eb; background: #ffffff; border-radius: 0; gap: 8px; }
    .sap-dialog--del .sap-dialog__foot-left { flex: 1; margin-right: 0; }
    .sap-dialog--del .sap-del__foot { font-size: 12px; color: #4b5563; }
    .sap-dialog--del .sap-dialog__foot .sap-btn { height: 36px; border-radius: 8px; padding: 0 14px; cursor: pointer; }
    .sap-dialog--del .sap-dialog__foot .sap-btn--ghost { border: 1px solid #d4d7dc; background: #ffffff; color: #374151; font: 600 13px Inter, sans-serif; }
    .sap-dialog--del .sap-dialog__foot .sap-btn--ghost:hover { background: #f8f9fa; }
    .sap-dialog--del .sap-del__ok { border: 0; color: #ffffff; font: 700 13.5px Inter, sans-serif; padding: 0 16px; }
    .sap-dialog--del .sap-del__ok--deact { background: #ff6213; }
    .sap-dialog--del .sap-del__ok--del { background: #b91c1c; }
    .sap-dialog--del .sap-del__ok--off, .sap-dialog--del .sap-del__ok:disabled { background: #d4d7dc; cursor: not-allowed; }

    .sap-del { display: flex; flex-direction: column; gap: 14px; font-size: 13px; color: #17191c; }
    .sap-del__loading { padding: 18px 0; color: #4b5563; }
    .sap-del__mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: #17191c; font-weight: 600; }
    /* Tarjeta del producto */
    .sap-del__card { border: 1px solid #e6e8eb; border-radius: 10px; padding: 12px 14px; display: flex; gap: 12px; align-items: center; }
    .sap-del__thumb { width: 48px; height: 48px; border-radius: 8px; background: #f0f1f3; color: #6b7280; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .sap-del__cardbody { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 3px; }
    .sap-del__cardtop { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .sap-del__cardtop > b { font-size: 14px; color: #17191c; }
    .sap-del__st { display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; font-weight: 700; border-radius: 999px; padding: 1px 8px; }
    .sap-del__st > span { width: 6px; height: 6px; border-radius: 50%; }
    .sap-del__st--on { color: #15803d; background: #e6f4ea; }
    .sap-del__st--on > span { background: #16a34a; }
    .sap-del__st--off { color: #4b5563; background: #f0f1f3; }
    .sap-del__st--off > span { background: #9ca3af; }
    .sap-del__line { font-size: 12.5px; color: #4b5563; }
    .sap-del__meta { font-size: 12px; color: #4b5563; }
    /* Dónde se usa */
    .sap-del__sec { display: flex; flex-direction: column; gap: 8px; }
    .sap-del__sechead { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; }
    .sap-del__sect { font-size: 13.5px; font-weight: 800; color: #17191c; }
    .sap-del__secsum { font-size: 12.5px; color: #4b5563; }
    .sap-del__none { border: 1px solid #e6e8eb; border-radius: 10px; padding: 10px 14px; font-size: 13px; color: #15803d; background: #f3faf5; }
    .sap-del__deps { list-style: none; margin: 0; padding: 0; border: 1px solid #e6e8eb; border-radius: 10px; overflow: hidden; }
    .sap-del__dep { display: flex; gap: 10px; padding: 10px 14px; border-bottom: 1px solid #eef0f2; }
    .sap-del__dep:last-child { border-bottom: 0; }
    .sap-del__dep--block { background: #fffafa; }
    .sap-del__dep--warn { background: #ffffff; }
    .sap-del__depico { width: 28px; height: 28px; border-radius: 7px; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .sap-del__dep--block .sap-del__depico { background: #fde8e8; color: #b91c1c; }
    .sap-del__dep--warn .sap-del__depico { background: #fef3c7; color: #a16207; }
    .sap-del__depbody { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 3px; }
    .sap-del__deptop { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .sap-del__deptop > b { font-size: 13px; color: #17191c; }
    .sap-del__kind { font-size: 11px; font-weight: 700; border-radius: 4px; padding: 0 6px; line-height: 18px; }
    .sap-del__dep--block .sap-del__kind { color: #b91c1c; background: #fde8e8; }
    .sap-del__dep--warn .sap-del__kind { color: #a16207; background: #fef3c7; }
    .sap-del__deplinks { font-size: 12.5px; color: #374151; display: flex; gap: 10px; flex-wrap: wrap; }
    .sap-del__link { color: #1d4ed8; text-decoration: none; font-weight: 600; }
    .sap-del__link:hover { text-decoration: underline; }
    .sap-del__link.is-plain { color: #374151; font-weight: 400; }
    .sap-del__detail { color: #4b5563; }
    .sap-del__effect { font-size: 12px; }
    .sap-del__dep--block .sap-del__effect { color: #b91c1c; }
    .sap-del__dep--warn .sap-del__effect { color: #4b5563; }
    /* ¿Qué quieres hacer? */
    .sap-del__opts { display: flex; flex-direction: column; gap: 8px; }
    .sap-del__opt { border: 1px solid #e6e8eb; background: #ffffff; border-radius: 10px; padding: 10px 14px; display: flex; gap: 10px; align-items: flex-start; text-align: left; cursor: pointer; font-family: Inter, sans-serif; color: inherit; }
    .sap-del__opt.is-checked { border: 2px solid #f97316; background: #fff4ec; }
    .sap-del__opt:disabled { background: #f8f9fa; cursor: not-allowed; }
    .sap-del__opt:focus-visible { outline: 2px solid #f97316; outline-offset: 2px; }
    .sap-del__dot { width: 16px; height: 16px; margin-top: 2px; border-radius: 50%; border: 2px solid #9ca3af; box-sizing: border-box; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .sap-del__dot > span { width: 8px; height: 8px; border-radius: 50%; background: transparent; }
    .sap-del__opt.is-checked .sap-del__dot { border-color: #f97316; }
    .sap-del__opt.is-checked .sap-del__dot > span { background: #f97316; }
    .sap-del__opt:disabled .sap-del__dot { border-color: #d4d7dc; }
    .sap-del__optbody { display: flex; flex-direction: column; gap: 3px; }
    .sap-del__opttop { display: flex; align-items: center; gap: 8px; }
    .sap-del__optbody b { font-size: 13.5px; color: #17191c; }
    .sap-del__opt--del b { color: #b91c1c; }
    .sap-del__opt--del:disabled b { color: #6b7280; }
    .sap-del__rec { font-size: 11px; font-weight: 700; color: #15803d; background: #e6f4ea; border-radius: 999px; padding: 1px 8px; }
    .sap-del__opttext { font-size: 12.5px; line-height: 1.45; color: #4b5563; }
    .sap-del__why { font-size: 12.5px; font-weight: 600; color: #b91c1c; }
    /* En lote */
    .sap-del__grp { display: flex; flex-direction: column; gap: 6px; }
    .sap-del__grph { display: flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 700; letter-spacing: .04em; }
    .sap-del__grph--ok { color: #15803d; }
    .sap-del__grph--bad { color: #b91c1c; }
    .sap-del__pick, .sap-del__blocked { list-style: none; margin: 0; padding: 0; border: 1px solid #e6e8eb; border-radius: 10px; overflow: hidden; max-height: 260px; overflow-y: auto; }
    .sap-del__blocked { border-color: #f5c2c2; }
    .sap-del__pick > li { border-bottom: 1px solid #eef0f2; }
    .sap-del__pick > li:last-child, .sap-del__blocked > li:last-child { border-bottom: 0; }
    .sap-del__pick label { display: flex; gap: 10px; align-items: flex-start; padding: 10px 14px; cursor: pointer; }
    .sap-del__chk { width: 16px; height: 16px; margin: 2px 0 0; accent-color: #b91c1c; }
    .sap-del__blocked > li { display: flex; gap: 10px; align-items: flex-start; padding: 10px 14px; border-bottom: 1px solid #fbe3e3; background: #fffafa; }
    .sap-del__pbody { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 2px; }
    .sap-del__blocked .sap-del__pbody { gap: 3px; }
    .sap-del__ptop { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .sap-del__ptop > b { font-size: 13px; color: #17191c; }
    .sap-del__psku { font-size: 12px; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; color: #4b5563; }
    .sap-del__note { font-size: 12px; color: #4b5563; }
    .sap-del__note.is-warn { color: #a16207; }
    .sap-del__pwhy { font-size: 12.5px; color: #b91c1c; font-weight: 600; }
    .sap-del__blocked .sap-del__deplinks { font-size: 12px; }
    .sap-del__dbtn { height: 30px; border: 1px solid #d4d7dc; background: #ffffff; color: #374151; border-radius: 7px; font: 600 12.5px Inter, sans-serif; padding: 0 10px; cursor: pointer; white-space: nowrap; }
    .sap-del__dbtn.is-on { border-color: #16a34a; background: #e6f4ea; color: #15803d; }
    .sap-del__dbtn:disabled { color: #9ca3af; cursor: not-allowed; }
</style>
