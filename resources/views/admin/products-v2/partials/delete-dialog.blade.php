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

<style>
    .sap-del { font-size: 13px; color: var(--sap-text, #1d232a); }
    .sap-del__loading { padding: 18px 0; color: var(--sap-text-muted, #5b6672); }
    .sap-del__card { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px 16px; padding: 10px 12px; border: 1px solid var(--sap-border, #d9dde2); border-radius: var(--sap-radius, 6px); background: #fafbfc; margin-bottom: 12px; }
    .sap-del__card dt { font-size: 11px; color: var(--sap-text-muted, #5b6672); text-transform: uppercase; letter-spacing: .02em; }
    .sap-del__card dd { margin: 0; font-weight: 600; }
    .sap-del__h { display: flex; align-items: baseline; justify-content: space-between; margin: 14px 0 6px; font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: var(--sap-text-muted, #5b6672); }
    .sap-del__h small { font-weight: 600; text-transform: none; letter-spacing: 0; }
    .sap-del__list { list-style: none; margin: 0; padding: 0; border: 1px solid var(--sap-border, #d9dde2); border-radius: var(--sap-radius, 6px); }
    .sap-del__list > li { display: grid; grid-template-columns: 72px 1fr; gap: 4px 10px; padding: 8px 10px; border-top: 1px solid var(--sap-border, #d9dde2); }
    .sap-del__list > li:first-child { border-top: 0; }
    .sap-del__kind { align-self: start; text-align: center; padding: 1px 6px; border-radius: 9px; font-size: 11px; font-weight: 700; }
    .sap-del__kind--block { background: var(--sap-bad-soft, #fdecec); color: var(--sap-bad, #b91c1c); }
    .sap-del__kind--warn { background: var(--sap-warn-soft, #fff6e0); color: var(--sap-warn, #b45309); }
    .sap-del__label { font-weight: 600; }
    .sap-del__detail, .sap-del__effect { grid-column: 2; color: var(--sap-text-muted, #5b6672); }
    .sap-del__links a { color: var(--sap-info, #1d4ed8); margin-right: 8px; text-decoration: none; }
    .sap-del__links a:hover { text-decoration: underline; }
    .sap-del__none { padding: 10px; color: var(--sap-ok, #15803d); border: 1px solid var(--sap-border, #d9dde2); border-radius: var(--sap-radius, 6px); }
    .sap-del__opts { display: grid; gap: 8px; margin-top: 14px; }
    .sap-del__opt { display: grid; grid-template-columns: 20px 1fr; gap: 2px 8px; padding: 10px 12px; border: 1px solid var(--sap-border, #d9dde2); border-radius: var(--sap-radius, 6px); cursor: pointer; }
    .sap-del__opt.is-checked { border-color: var(--sap-accent, #f97316); background: var(--sap-accent-soft, #fff1e6); }
    .sap-del__opt.is-disabled { cursor: not-allowed; opacity: .6; background: #fafbfc; }
    .sap-del__opt input { margin: 2px 0 0; }
    .sap-del__opt strong { font-weight: 700; }
    .sap-del__opt span { grid-column: 2; color: var(--sap-text-muted, #5b6672); }
    .sap-del__rec { display: inline-block; margin-left: 6px; padding: 0 6px; border-radius: 9px; font-size: 11px; font-weight: 700; background: var(--sap-ok-soft, #e7f6ec); color: var(--sap-ok, #15803d); }
    .sap-del__irrev { margin-top: 10px; padding: 8px 10px; border-radius: var(--sap-radius, 6px); background: var(--sap-bad-soft, #fdecec); color: var(--sap-bad, #b91c1c); font-weight: 600; }
    .sap-del__group { list-style: none; margin: 0; padding: 0; border: 1px solid var(--sap-border, #d9dde2); border-radius: var(--sap-radius, 6px); max-height: 260px; overflow: auto; }
    .sap-del__group > li { padding: 8px 10px; border-top: 1px solid var(--sap-border, #d9dde2); }
    .sap-del__group > li:first-child { border-top: 0; }
    .sap-del__row { display: flex; gap: 8px; align-items: flex-start; }
    .sap-del__row label { display: flex; gap: 8px; align-items: flex-start; cursor: pointer; flex: 1; }
    .sap-del__sku { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12px; color: var(--sap-text-muted, #5b6672); }
    .sap-del__sub { margin: 2px 0 0 24px; color: var(--sap-text-muted, #5b6672); font-size: 12px; }
    .sap-del__toggle { white-space: nowrap; font-size: 12px; color: var(--sap-text-muted, #5b6672); display: flex; gap: 4px; align-items: center; }
</style>
