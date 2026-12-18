{{-- Pestaña 6 · Bloques: reutiliza el panel de la vista clásica (se guarda solo, por AJAX). --}}
<section class="sapf-panel" data-sap-tab-panel="bloques" id="sapfPanelBloques" hidden>
    @if ($isCreate)
        <div class="sapf-card">
            <h2 class="sapf-card-title">Bloques de la página de producto</h2>
            <p class="sapf-help">Las plantillas de bloques vienen de la categoría. El orden y los bloques propios se ajustan desde la ficha después de crear el producto.</p>
        </div>
    @elseif ($canEdit)
        <div class="sapf-blocks-host">
            @include('admin.products.edit_product._blocks_panel')
        </div>
    @else
        <div class="sapf-card">
            <p class="sapf-help">Necesitas permiso de edición de Productos para cambiar los bloques.</p>
        </div>
    @endif
</section>
