{{-- Lista de elementos con sus subelementos (ficha del menú y pestaña Subelementos). $nodes = nodos de MenuCatalog::tree
     del mismo padre; $dest = MenuCatalog::resolve; $move = se puede reordenar; $links = liga a cada ficha. --}}
@php
    $C = \App\Http\Controllers\Backend\MenusV2\MenuCatalog::class;
    $sortable = $move && $nodes->count() > 1;
@endphp
<ul class="lgx-list mnx-tree" @if ($sortable) data-mnx-sort="{{ route('admin.menus-v2.items.reorder', $menu->id) }}" @endif>
    @foreach ($nodes as $n)
        @php $i = $n->item; $d = $dest[$i->id]; $t = $C::TYPES[$C::type($i)]; @endphp
        <li class="mnx-node" data-id="{{ $i->id }}" @if ($sortable) draggable="true" @endif>
            <div class="lgx-list__i {{ $i->is_active ? '' : 'is-off' }}">
                @if ($sortable)<span class="lgx-list__grip" aria-hidden="true">⠿</span>@endif
                <span class="lgx-list__m">
                    @if ($links)<a class="pyf-lnk" href="{{ route('admin.menus-v2.items.show', [$menu->id, $i->id]) }}" draggable="false">{{ $i->title }}</a>@else<b>{{ $i->title }}</b>@endif
                    <small>{{ $d['name'] ? $d['name'] . ' · ' : '' }}{{ $d['url'] }}</small>
                </span>
                @if ($d['issue'])<span class="pv-pill pv-pill--bad">{{ $d['issue'] }}</span>@endif
                <span class="pv-pill pv-pill--{{ $t[1] }}">{{ $t[0] }}</span>
                <span class="mnx-target">{{ $C::TARGETS[$i->target] ?? 'Misma pestaña' }}</span>
                @unless ($i->is_active)<span class="pv-pill pv-pill--neu">Inactivo</span>@endunless
                @if ($sortable)
                    <button type="button" class="lgx-ib" data-mnx-mv="-1" aria-label="Subir {{ $i->title }}">↑</button>
                    <button type="button" class="lgx-ib" data-mnx-mv="1" aria-label="Bajar {{ $i->title }}">↓</button>
                @endif
            </div>
            @if ($n->kids)
                @include('admin.menus-v2._tree', ['nodes' => $tree->filter(fn ($x) => $x->parent && $x->parent->id === $i->id)])
            @endif
        </li>
    @endforeach
</ul>
