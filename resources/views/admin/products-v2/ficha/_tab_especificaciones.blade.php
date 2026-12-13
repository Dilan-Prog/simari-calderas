{{-- Pestaña 5 · Especificaciones (nombre/valor/unidad) y documentación técnica (6 espacios). --}}
<section class="sapf-panel" data-sap-tab-panel="especificaciones" id="sapfPanelEspecificaciones" hidden>
    <div class="sapf-card" id="fld-spec_key" data-field="spec_key" data-tab="especificaciones">
        <div class="sapf-card-head">
            <h2 class="sapf-card-title">Especificaciones técnicas · <span id="sapfSpecCount">{{ count($specs) }}</span> campos</h2>
            <span class="sapf-spec-tools">
                @if (!empty($hasSpecTemplates))
                    <button type="button" class="sapf-btn" id="sapfSpecTemplate" @if(empty($specTemplates)) hidden @endif>Aplicar plantilla de la categoría</button>
                @endif
                <button type="button" class="sapf-btn" id="sapfSpecAdd">+ Agregar campo</button>
            </span>
        </div>
        <p class="sapf-help">La unidad se guarda junto al valor (ej. «20 HP»).
            @if (!empty($hasSpecTemplates))
                @php
                    $tplCount = count($specTemplates ?? []);
                    $tplReq = collect($specTemplates ?? [])->where('required', true)->pluck('name');
                    $tplText = $tplCount
                        ? 'La categoría tiene plantilla: ' . $tplCount . ($tplCount === 1 ? ' campo' : ' campos') . ($tplReq->count() ? ', obligatorios: ' . $tplReq->implode(', ') . ' (solo aviso)' : '') . '.'
                        : 'La categoría no tiene plantilla de especificaciones.';
                @endphp
                <span id="sapfSpecTplInfo">{{ $tplText }}</span>
                @if (\Illuminate\Support\Facades\Route::has('admin.products-v2.spec-templates') && auth()->user()?->hasPermission('categories', 'edit'))
                    <a class="sapf-link" href="{{ route('admin.products-v2.spec-templates', $product->category_id ? ['categoria' => $product->category_id] : []) }}" target="_blank" rel="noopener">Administrar plantillas</a>
                @endif
            @endif
        </p>
        <table class="sapf-table sapf-specs">
            <thead><tr><th>Campo</th><th>Valor</th><th>Unidad</th><th></th></tr></thead>
            <tbody id="sapfSpecs">
            @foreach ($specs as $spec)
                <tr class="sapf-spec">
                    <td><input type="text" name="spec_key[]" value="{{ $spec['key'] ?? '' }}" placeholder="Ej. Potencia" data-track></td>
                    <td><input type="text" class="sapf-spec-value" value="{{ $spec['value'] ?? '' }}" placeholder="Ej. 20" data-track></td>
                    <td><input type="text" class="sapf-spec-unit" value="" placeholder="HP" data-track></td>
                    <td><button type="button" class="sapf-link is-danger" data-spec-remove>Quitar</button></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="sapf-help" id="sapfSpecEmpty" @if (count($specs)) hidden @endif>Sin especificaciones.</p>
    </div>

    <div class="sapf-card" id="fld-docs" data-field="docs" data-tab="especificaciones">
        <h2 class="sapf-card-title">Documentación técnica · <span id="sapfDocCount">{{ $product->documents->count() }}</span> de 6</h2>
        <p class="sapf-help">PDF de hasta 5 MB (el «Documento adicional» acepta también Word). Subir uno nuevo reemplaza el anterior.</p>
        <ul class="sapf-docs">
            @foreach ($documentSlots as $field => [$type, $label, $accept])
                @php $doc = $product->documents->firstWhere('type', $type); @endphp
                <li class="sapf-doc" id="fld-{{ $field }}" data-field="{{ $field }}" data-tab="especificaciones">
                    <span class="sapf-doc-label">{{ $label }}</span>
                    <span class="sapf-doc-file" data-doc-name>
                        @if ($doc)
                            <a href="{{ $doc->url }}" target="_blank" rel="noopener">{{ $doc->original_name ?: 'Ver documento' }}</a>
                        @else
                            <span class="sapf-muted">Sin archivo</span>
                        @endif
                    </span>
                    <label class="sapf-btn sapf-doc-pick">
                        {{ $doc ? 'Reemplazar' : 'Subir' }}
                        <input type="file" name="{{ $field }}" accept="{{ $accept }}" hidden data-doc-input>
                    </label>
                    <button type="button" class="sapf-link is-danger" data-doc-clear hidden>Quitar</button>
                </li>
            @endforeach
        </ul>
    </div>
</section>
