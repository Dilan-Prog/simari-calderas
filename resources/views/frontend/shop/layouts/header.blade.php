<header class="eq-header" x-data="megaMenu()" x-effect="document.body.classList.toggle('eq-no-scroll', mobileNav)">
  <div class="eq-header__topbar">
    <span>Envío a toda la República Mexicana</span>
  </div>

  <div class="eq-header__row">
    <div class="eq-header__row-inner">
      <a href="{{ route('home') }}" class="eq-header__logo" aria-label="Ir al inicio">
        <img src="{{ asset('images/logo/equiterm-logo-blanco-color-3x.png') }}" alt="Equiterm Industries" width="140" height="40">
      </a>

      <div class="eq-search" id="eqMobileSearch" :class="{ 'is-open-mobile': mobileSearch }" x-data="searchOverlay()" @keydown.escape.window="close()">
        <form class="eq-header__search" @submit.prevent="submit()">
          <input type="text" x-model="query" @input="onInput()" @focus="onFocus()" placeholder="Buscar calderas, calentadores, refacciones..." autocomplete="off">
          <button type="submit" aria-label="Buscar">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3" stroke-linecap="round"/></svg>
          </button>
        </form>

        <template x-teleport="body">
          <div class="eq-search-overlay" x-show="open" x-cloak @click.self="close()">
            <div class="eq-search-overlay__panel">
              <button type="button" class="eq-search-overlay__close" @click="close()" aria-label="Cerrar búsqueda">&times;</button>

              <div class="eq-search-overlay__sidebar">
                <div class="eq-search-overlay__block">
                  <div class="eq-search-overlay__label">Ordenar</div>
                  <select class="eq-search-overlay__select" x-model="orden" @change="fetchResults()">
                    <option value="relevancia">Relevancia</option>
                    <option value="descuento">Mayor descuento</option>
                    <option value="precio_asc">Precio: menor a mayor</option>
                    <option value="precio_desc">Precio: mayor a menor</option>
                  </select>
                </div>

                <div class="eq-search-overlay__block" x-show="categories.length">
                  <div class="eq-search-overlay__label">Categorías</div>
                  <template x-for="cat in categories" :key="cat.id">
                    <button type="button" class="eq-search-overlay__facet" :class="{ 'is-active': selectedCategory === cat.id }" @click="toggleCategory(cat.id)">
                      <span x-text="cat.name"></span>
                      <span class="eq-search-overlay__facet-count" x-text="cat.count"></span>
                    </button>
                  </template>
                </div>

                <div class="eq-search-overlay__block" x-show="brands.length">
                  <div class="eq-search-overlay__label">Marcas</div>
                  <template x-for="brand in brands" :key="brand.id">
                    <button type="button" class="eq-search-overlay__facet" :class="{ 'is-active': selectedBrand === brand.id }" @click="toggleBrand(brand.id)">
                      <span x-text="brand.name"></span>
                      <span class="eq-search-overlay__facet-count" x-text="brand.count"></span>
                    </button>
                  </template>
                </div>
              </div>

              <div class="eq-search-overlay__main">
                <div class="eq-search-overlay__main-header">
                  <h2>Productos <span x-show="total > 0" x-text="'(' + total + ')'"></span></h2>
                  <a :href="viewAllUrl" class="eq-search-overlay__view-all">Ver todos los resultados</a>
                </div>
                <div class="eq-search-overlay__grid" x-html="productsHtml"></div>
                <div class="eq-search-overlay__loading" x-show="loading" x-cloak>Buscando...</div>
              </div>
            </div>
          </div>
        </template>
      </div>

      <div class="eq-header__actions">
        <button type="button" class="eq-header__action eq-header__mobile-only eq-header__search-toggle" @click="toggleMobileSearch()" :aria-expanded="mobileSearch" aria-controls="eqMobileSearch" aria-label="Buscar">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3" stroke-linecap="round"/></svg>
        </button>
        @if (Auth::guard('customer')->check())
          @php $headerCustomer = Auth::guard('customer')->user(); @endphp
          <div class="eq-header__user" x-data="{ userOpen: false, logoutOpen: false }" @click.outside="userOpen = false">
            <button type="button" class="eq-header__action eq-header__user-btn" @click="userOpen = !userOpen" aria-label="Mi Cuenta" :aria-expanded="userOpen">
              <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.5-6 8-6s8 2 8 6" stroke-linecap="round"/></svg>
              <span class="eq-header__action-label">Mi Cuenta</span>
            </button>
            <div class="eq-header__user-menu" x-show="userOpen" x-cloak>
              <div class="eq-header__user-menu-head">
                <div class="eq-header__user-menu-name">Hola, {{ \App\Support\PortalContext::member()?->first_name ?? $headerCustomer->first_name }}</div>
                <div class="eq-header__user-menu-email">{{ \App\Support\PortalContext::displayEmail() }}</div>
              </div>
              {{-- Los usuarios del equipo del portal (roles) no tienen cuenta de tienda: solo ven el portal. --}}
              @if (\App\Support\PortalContext::isOwner())
              <a href="{{ route('shop.account') }}">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.5-6 8-6s8 2 8 6" stroke-linecap="round"/></svg>
                Mi perfil
              </a>
              <a href="{{ route('shop.account') }}#pedidos">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="4" width="16" height="17" rx="1.5"/><path d="M8 9h8M8 13h8M8 17h5" stroke-linecap="round"/></svg>
                Mis pedidos
              </a>
              <a href="{{ route('shop.account') }}#direcciones">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 21s7-7.2 7-12a7 7 0 1 0-14 0c0 4.8 7 12 7 12z"/><circle cx="12" cy="9" r="2.5"/></svg>
                Direcciones
              </a>
              <a href="{{ route('shop.account') }}#pagos">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18" stroke-linecap="round"/></svg>
                Métodos de pago
              </a>
              <a href="{{ route('shop.account') }}#favoritos">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20s-8-4.5-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 9c0 6.5-8 11-8 11z" stroke-linejoin="round"/></svg>
                Favoritos
              </a>
              @endif
              @if ($headerCustomer->portal_access)
                <a href="{{ route('customer.dashboard') }}">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14.7 6.3a4.5 4.5 0 0 0-6.4 6.4l-5 5V21h3.3l5-5a4.5 4.5 0 0 0 6.4-6.4l-2.8 2.8-2.3-2.3 2.8-2.8z" stroke-linecap="round" stroke-linejoin="round"/></svg>
                  Portal de servicios
                </a>
              @endif
              <div class="eq-header__user-menu-footer">
                <button type="button" @click="logoutOpen = true; userOpen = false">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9" stroke-linecap="round" stroke-linejoin="round"/></svg>
                  Cerrar sesión
                </button>
              </div>
            </div>

            <template x-teleport="body">
              <div class="eq-modal" x-show="logoutOpen" x-cloak @click.self="logoutOpen = false" @keydown.escape.window="logoutOpen = false">
                <div class="eq-modal__card">
                  <div class="eq-modal__icon eq-modal__icon--danger">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9" stroke-linecap="round" stroke-linejoin="round"/></svg>
                  </div>
                  <div class="eq-modal__title">¿Cerrar sesión?</div>
                  <div class="eq-modal__text">Tendrás que iniciar sesión de nuevo para acceder a tu cuenta.</div>
                  <div class="eq-modal__actions">
                    <button type="button" class="eq-modal__btn" @click="logoutOpen = false">Cancelar</button>
                    <form method="POST" action="{{ route('shop.logout') }}" style="flex:1;display:flex;">
                      @csrf
                      <button type="submit" class="eq-modal__btn eq-modal__btn--danger">Cerrar sesión</button>
                    </form>
                  </div>
                </div>
              </div>
            </template>
          </div>
        @elseif (Auth::guard('web')->check())
          {{-- Usuario interno (cualquier rol) ya dentro: su panel, con los permisos de su rol. Antes vivía en el footer. --}}
          <a href="{{ route('admin.dashboard') }}" class="eq-header__action" aria-label="Panel Admin">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
            <span class="eq-header__action-label">Panel Admin</span>
          </a>
        @else
          <a href="{{ route('shop.login') }}" class="eq-header__action" aria-label="Iniciar sesión">
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.5-6 8-6s8 2 8 6" stroke-linecap="round"/></svg>
            <span class="eq-header__action-label">Iniciar sesión</span>
          </a>
        @endif
        <a href="#" class="eq-header__action eq-header__desktop-only" aria-label="Favoritos">
          <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 20s-8-4.5-8-11a4.5 4.5 0 0 1 8-2.8A4.5 4.5 0 0 1 20 9c0 6.5-8 11-8 11z" stroke-linejoin="round"/></svg>
          <span class="eq-header__action-label">Favoritos</span>
        </a>
        <a href="{{ route('checkout.index') }}" class="eq-header__action eq-header__cart" aria-label="Carrito">
          <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3h2l2.4 12.4a2 2 0 0 0 2 1.6h8.6a2 2 0 0 0 2-1.6L22 8H6" stroke-linecap="round" stroke-linejoin="round"/><circle cx="9" cy="21" r="1.4" fill="currentColor" stroke="none"/><circle cx="18" cy="21" r="1.4" fill="currentColor" stroke="none"/></svg>
          <span class="eq-header__action-label">Carrito</span>
          <span class="eq-header__cart-badge" x-text="$store.shop.cartCount">0</span>
        </a>
        <button type="button" class="eq-header__action eq-header__mobile-only eq-header__burger" @click="toggleMobileNav()" :aria-expanded="mobileNav" aria-controls="eqMobileNav" aria-label="Menú">
          <svg x-show="!mobileNav" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
          <svg x-show="mobileNav" x-cloak width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
        </button>
      </div>
    </div>
  </div>

  <div class="eq-header__nav-row">
    <nav class="eq-header__nav">
      <div class="eq-header__nav-item" @click="open('categorias')" @mouseleave="close()">
        <span>Categorías
          <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </span>
      </div>

      <div class="eq-header__nav-item" @click="open('servicios')" @mouseleave="close()">
        <span>Servicios
          <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M6 9l6 6 6-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </span>
      </div>

      @foreach ($headerMainItems as $item)
        <a href="{{ $item->resolved_url }}" target="{{ $item->target }}" @mouseenter="close()">{{ $item->title }}</a>
      @endforeach
      {{-- "Nosotros" y "Folletos" van fijos en el menú; si alguien ya los agrega desde Menús (enlace a /nosotros o /folletos) no se duplican. --}}
      @php
        $headerHasLink = fn (string $path) => $headerMainItems->contains(fn ($i) => rtrim((string) parse_url($i->resolved_url, PHP_URL_PATH), '/') === $path);
        $showAboutLink = ! $headerHasLink('/nosotros');
        $showFoldersLink = ! $headerHasLink('/folletos');
      @endphp
      @if ($showAboutLink)
        <a href="{{ route('about') }}" @mouseenter="close()" @if (request()->routeIs('about')) aria-current="page" @endif>Nosotros</a>
      @endif
      @if ($showFoldersLink)
        <a href="{{ route('folletos.index') }}" @mouseenter="close()" @if (request()->routeIs('folletos.*')) aria-current="page" @endif>Folletos</a>
      @endif

      {{-- MEGA MENU: CATEGORÍAS --}}
      <div class="eq-mega" x-show="activeMenu === 'categorias'" x-cloak @mouseenter="cancelClose()" @mouseleave="close()">
        <div class="eq-mega__col eq-mega__col--categories">
          @foreach ($megaMenuCategories as $category)
            <a href="{{ route('catalog.category', $category->slug) }}" class="eq-mega__item" :class="{ 'is-active': activeCategoryId === {{ $category->id }} }" @mouseenter="setCategory({{ $category->id }})">
              {{ $category->name }}
            </a>
          @endforeach
        </div>

        <div class="eq-mega__col eq-mega__col--brands">
          @foreach ($megaMenuCategories as $category)
            <template x-if="activeCategoryId === {{ $category->id }}">
              <div>
                @forelse ($category->children as $sub)
                  <a href="{{ route('catalog.category', $sub->slug) }}" class="eq-mega__item" :class="{ 'is-active': activeSubCategoryId === {{ $sub->id }} }" @mouseenter="setSubCategory({{ $sub->id }})">
                    <span>{{ $sub->name }}</span>
                  </a>
                @empty
                  <p class="eq-mega__empty">Sin subcategorías</p>
                @endforelse
              </div>
            </template>
          @endforeach
        </div>

        <div class="eq-mega__col eq-mega__col--models">
          @foreach ($megaMenuCategories as $category)
            @foreach ($category->children as $sub)
              <template x-if="activeCategoryId === {{ $category->id }} && activeSubCategoryId === {{ $sub->id }}">
                <div>
                  @forelse ($sub->children as $child)
                    <a href="{{ route('catalog.category', $child->slug) }}" class="eq-mega__model" @mouseenter="setModel({{ $child->id }})">{{ $child->name }}</a>
                  @empty
                    <p class="eq-mega__empty">Sin categorías hijas</p>
                  @endforelse
                </div>
              </template>
            @endforeach
          @endforeach
        </div>

        <div class="eq-mega__col eq-mega__col--featured">
          <div class="eq-mega__col-label">Productos destacados</div>
          <div class="eq-mega__grid">
            {{--
              FIX: $megaMenuCategoryProducts agrupa por el category_id
              PROPIO de cada producto — que casi siempre es una subcategoría
              (hoja), no la categoría padre. Antes esto solo comparaba contra
              activeCategoryId (padre), así que la columna quedaba vacía en
              cuanto una categoría tenía subcategorías (el caso normal): el
              grupo de productos vive bajo el id de la subcategoría, nunca
              bajo el del padre. Ahora compara contra la subcategoría activa
              cuando hay una elegida, y contra la categoría padre solo
              cuando todavía no se ha entrado a ninguna subcategoría (padres
              sin hijas, p. ej. "Equipos de Refrigeración").
              Además ahora existe un 3er nivel (activeModelId, categoría
              hija / "modelo"). La condición prioriza el nivel más
              específico activo: hija > subcategoría > categoría padre.
            --}}
            @foreach ($megaMenuCategoryProducts as $categoryId => $products)
              <template x-if="activeModelId === {{ $categoryId }}
                  || (activeModelId === null && activeSubCategoryId === {{ $categoryId }})
                  || (activeModelId === null && activeSubCategoryId === null && activeCategoryId === {{ $categoryId }})">
                <div class="eq-mega__grid-row">
                  @foreach ($products as $product)
                    <x-frontend.shop.product-card :product="$product" compact="true" />
                  @endforeach
                </div>
              </template>
            @endforeach
          </div>
          <a href="{{ route('catalog.index') }}" class="eq-mega__see-more">Ver más productos</a>
        </div>
      </div>

      {{-- MEGA MENU: SERVICIOS --}}
      @php
          $firstServiceCategory = $megaMenuServiceCategories->first();
          $firstServiceChildId = $firstServiceCategory?->activeChildren?->first()?->id;
      @endphp
      <div class="eq-mega eq-mega--servicios" x-show="activeMenu === 'servicios'" x-cloak
           x-init="if (activeServiceCategoryId === null) { activeServiceCategoryId = {{ $firstServiceCategory?->id ?? 'null' }}; activeServiceId = {{ $firstServiceChildId ?? 'null' }}; }"
           @mouseenter="cancelClose()" @mouseleave="close()">

        <div class="eq-mega__col eq-mega__col--categories">
          @forelse ($megaMenuServiceCategories as $category)
            <a href="{{ url($category->publicPath()) }}" class="eq-mega__item" :class="{ 'is-active': activeServiceCategoryId === {{ $category->id }} }"
               @mouseenter="setServiceCategory({{ $category->id }}, {{ optional($category->activeChildren->first())->id ?? 'null' }})">
              {{ $category->name }}
            </a>
          @empty
            <p class="eq-mega__empty">Próximamente</p>
          @endforelse
        </div>

        <div class="eq-mega__col eq-mega__col--svc-list">
          @foreach ($megaMenuServiceCategories as $category)
            <template x-if="activeServiceCategoryId === {{ $category->id }}">
              <div>
                <div class="eq-mega__col-label">{{ $category->name }}</div>
                <a href="{{ url($category->publicPath()) }}" class="eq-mega__see-all">Ver todos los servicios</a>
                @forelse ($category->activeChildren as $child)
                  <a href="{{ url($child->publicPath()) }}" class="eq-mega__item" :class="{ 'is-active': activeServiceId === {{ $child->id }} }" @mouseenter="setServiceId({{ $child->id }})">
                    {{ $child->name }}
                  </a>
                @empty
                  <p class="eq-mega__empty">Próximamente</p>
                @endforelse
              </div>
            </template>
          @endforeach
        </div>

        <div class="eq-mega__col eq-mega__col--svc-promo">
          @forelse ($megaMenuServiceCategories as $category)
            @foreach ($category->activeChildren as $child)
              <template x-if="activeServiceId === {{ $child->id }}">
                <div class="eq-mega__svc-promo">
                  <div class="eq-mega__svc-promo-media">
                    <div class="eq-mega__svc-promo-photo">
                      @if ($child->promoMainImageUrl)
                        <img src="{{ $child->promoMainImageUrl }}" alt="{{ $child->name }}">
                      @endif
                    </div>
                    @if ($child->promoThumbs->isNotEmpty())
                      <div class="eq-mega__svc-promo-thumbs">
                        @foreach ($child->promoThumbs as $img)
                          <img src="{{ $img->url }}" alt="{{ $img->alt_text ?? $child->name }}">
                        @endforeach
                      </div>
                    @endif
                  </div>

                  <div class="eq-mega__svc-promo-body">
                    <div class="eq-mega__col-label">{{ $category->name }}</div>
                    <div class="eq-mega__svc-promo-title">{{ $child->name }}</div>
                    @if ($child->short_description)
                      <p class="eq-mega__svc-promo-desc">{{ $child->short_description }}</p>
                    @endif

                    @if ($child->rating_average_displayed)
                      <div class="eq-mega__svc-promo-rating">
                        <span class="eq-mega__svc-promo-stars">
                          @foreach ($child->promoStars as $filled)
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="{{ $filled ? '#ff6213' : '#e5e1de' }}"><path d="M12 2.6l2.9 5.9 6.5.95-4.7 4.6 1.1 6.45L12 17.45 6.2 20.5l1.1-6.45-4.7-4.6 6.5-.95L12 2.6z"/></svg>
                          @endforeach
                        </span>
                        <strong>{{ number_format($child->rating_average_displayed, 1) }}</strong>
                        @if ($child->rating_total_rated)
                          <span class="eq-mega__svc-promo-reviews">({{ $child->rating_total_rated }} opiniones)</span>
                        @endif
                      </div>
                    @endif

                    @if ($child->promoChips->isNotEmpty())
                      <div class="eq-mega__svc-promo-chips">
                        @foreach ($child->promoChips as $chip)
                          <span class="eq-mega__svc-promo-chip">{{ $chip }}</span>
                        @endforeach
                      </div>
                    @endif

                    @if ($child->promoQuoteText)
                      <div class="eq-mega__svc-promo-quote">
                        &ldquo;{{ $child->promoQuoteText }}&rdquo;
                        <div class="eq-mega__svc-promo-quote-author">{{ $child->promoQuoteAuthor }}</div>
                      </div>
                    @endif

                    <div class="eq-mega__svc-promo-points">
                      <div><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#ff6213" stroke-width="2.6"><path d="M20 6L9 17l-5-5" stroke-linecap="round" stroke-linejoin="round"/></svg> Respuesta técnica en 24 h</div>
                      <div><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#ff6213" stroke-width="2.6"><path d="M20 6L9 17l-5-5" stroke-linecap="round" stroke-linejoin="round"/></svg> Cotización sin costo</div>
                      <div><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#ff6213" stroke-width="2.6"><path d="M20 6L9 17l-5-5" stroke-linecap="round" stroke-linejoin="round"/></svg> Reporte y garantía por escrito</div>
                    </div>

                    <div class="eq-mega__svc-promo-actions">
                      <a href="{{ url($child->publicPath()) }}" class="eq-mega__svc-promo-btn eq-mega__svc-promo-btn--solid">Ver este servicio</a>
                      <a href="https://wa.me/{{ \App\Models\Setting::get('footer.phone_link', '5214494577320') }}?text={{ urlencode('Hola, me interesa cotizar el servicio: ' . $child->name . ' - ' . url($child->publicPath())) }}" target="_blank" rel="noopener" class="eq-mega__svc-promo-btn eq-mega__svc-promo-btn--outline">Cotizar</a>
                    </div>
                  </div>
                </div>
              </template>
            @endforeach
          @empty
            <div class="eq-mega__svc-promo-empty">Próximamente</div>
          @endforelse
        </div>
      </div>
    </nav>
  </div>

  {{-- MENÚ MÓVIL (< 900px): navegación por pantallas (estilo Samsung). Cada fila con flecha ›
       abre su propio nivel; "‹ volver" regresa un nivel. Estado: mnavPath en megaMenu(). --}}
  @php
      $mnavCustomer = Auth::guard('customer')->user();
      $mnavChev = '<svg class="eq-mnav__chev" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M9 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round"/></svg>';
      $mnavBack = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M15 5l-7 7 7 7" stroke-linecap="round" stroke-linejoin="round"/></svg>';
  @endphp
  <div id="eqMobileNav" class="eq-mnav" x-show="mobileNav" x-cloak @keydown.escape.window="closeMobileNav()" role="dialog" aria-label="Menú de navegación">

    {{-- Pantalla raíz --}}
    <div class="eq-mnav__screen" x-show="mnavScreen === 'root'">
      <button type="button" class="eq-mnav__searchpill" @click="toggleMobileSearch()">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3" stroke-linecap="round"/></svg>
        <span>Búsqueda</span>
      </button>

      <button type="button" class="eq-mnav__big" @click="mnavGo('cat')"><span>Categorías</span>{!! $mnavChev !!}</button>
      <button type="button" class="eq-mnav__big" @click="mnavGo('svc')"><span>Servicios</span>{!! $mnavChev !!}</button>
      @foreach ($headerMainItems as $item)
        <a href="{{ $item->resolved_url }}" target="{{ $item->target }}" class="eq-mnav__big" @click="closeMobileNav()"><span>{{ $item->title }}</span></a>
      @endforeach
      @if ($showAboutLink)
        <a href="{{ route('about') }}" class="eq-mnav__big" @click="closeMobileNav()" @if (request()->routeIs('about')) aria-current="page" @endif><span>Nosotros</span></a>
      @endif
      @if ($showFoldersLink)
        <a href="{{ route('folletos.index') }}" class="eq-mnav__big" @click="closeMobileNav()" @if (request()->routeIs('folletos.*')) aria-current="page" @endif><span>Folletos</span></a>
      @endif

      <div class="eq-mnav__secondary">
        @if ($mnavCustomer)
          @if (\App\Support\PortalContext::isOwner())
          <a href="{{ route('shop.account') }}" @click="closeMobileNav()">Mi perfil</a>
          <a href="{{ route('shop.account') }}#pedidos" @click="closeMobileNav()">Mis pedidos</a>
          <a href="{{ route('shop.account') }}#direcciones" @click="closeMobileNav()">Direcciones</a>
          <a href="{{ route('shop.account') }}#pagos" @click="closeMobileNav()">Métodos de pago</a>
          <a href="{{ route('shop.account') }}#favoritos" @click="closeMobileNav()">Favoritos</a>
          @endif
          @if ($mnavCustomer->portal_access)
            <a href="{{ route('customer.dashboard') }}" @click="closeMobileNav()">Portal de servicios</a>
          @endif
          <form method="POST" action="{{ route('shop.logout') }}">
            @csrf
            <button type="submit" class="eq-mnav__danger">Cerrar sesión</button>
          </form>
        @else
          <a href="{{ route('shop.login') }}" @click="closeMobileNav()">Iniciar sesión / Registrarme</a>
          <a href="#" @click="closeMobileNav()">Favoritos</a>
        @endif
        <a href="https://wa.me/{{ \App\Models\Setting::get('footer.phone_link', '5214494577320') }}" target="_blank" rel="noopener" class="eq-mnav__wa">WhatsApp</a>
      </div>
    </div>

    {{-- Categorías --}}
    <div class="eq-mnav__screen" x-show="mnavScreen === 'cat'" x-cloak>
      <button type="button" class="eq-mnav__back" @click="mnavBack()">{!! $mnavBack !!}<span>Menú</span></button>
      <h2 class="eq-mnav__title">Categorías</h2>
      @foreach ($megaMenuCategories as $category)
        @if ($category->children->isNotEmpty())
          <button type="button" class="eq-mnav__big" @click="mnavGo('cat-{{ $category->id }}')"><span>{{ $category->name }}</span>{!! $mnavChev !!}</button>
        @else
          <a href="{{ route('catalog.category', $category->slug) }}" class="eq-mnav__big" @click="closeMobileNav()"><span>{{ $category->name }}</span></a>
        @endif
      @endforeach
    </div>

    @foreach ($megaMenuCategories as $category)
      @if ($category->children->isNotEmpty())
        <div class="eq-mnav__screen" x-show="mnavScreen === 'cat-{{ $category->id }}'" x-cloak>
          <button type="button" class="eq-mnav__back" @click="mnavBack()">{!! $mnavBack !!}<span>Categorías</span></button>
          <h2 class="eq-mnav__title">{{ $category->name }}</h2>
          <a href="{{ route('catalog.category', $category->slug) }}" class="eq-mnav__all" @click="closeMobileNav()">Ver todo en {{ $category->name }}</a>
          @foreach ($category->children as $sub)
            @if ($sub->children->isNotEmpty())
              <button type="button" class="eq-mnav__item" @click="mnavGo('sub-{{ $sub->id }}')"><span>{{ $sub->name }}</span>{!! $mnavChev !!}</button>
            @else
              <a href="{{ route('catalog.category', $sub->slug) }}" class="eq-mnav__item" @click="closeMobileNav()"><span>{{ $sub->name }}</span></a>
            @endif
          @endforeach
        </div>

        @foreach ($category->children as $sub)
          @if ($sub->children->isNotEmpty())
            <div class="eq-mnav__screen" x-show="mnavScreen === 'sub-{{ $sub->id }}'" x-cloak>
              <button type="button" class="eq-mnav__back" @click="mnavBack()">{!! $mnavBack !!}<span>{{ $category->name }}</span></button>
              <h2 class="eq-mnav__title">{{ $sub->name }}</h2>
              <a href="{{ route('catalog.category', $sub->slug) }}" class="eq-mnav__all" @click="closeMobileNav()">Ver todo</a>
              @foreach ($sub->children as $child)
                <a href="{{ route('catalog.category', $child->slug) }}" class="eq-mnav__item" @click="closeMobileNav()"><span>{{ $child->name }}</span></a>
              @endforeach
            </div>
          @endif
        @endforeach
      @endif
    @endforeach

    {{-- Servicios --}}
    <div class="eq-mnav__screen" x-show="mnavScreen === 'svc'" x-cloak>
      <button type="button" class="eq-mnav__back" @click="mnavBack()">{!! $mnavBack !!}<span>Menú</span></button>
      <h2 class="eq-mnav__title">Servicios</h2>
      @forelse ($megaMenuServiceCategories as $category)
        <button type="button" class="eq-mnav__big" @click="mnavGo('svc-{{ $category->id }}')"><span>{{ $category->name }}</span>{!! $mnavChev !!}</button>
      @empty
        <p class="eq-mnav__empty">Próximamente</p>
      @endforelse
    </div>

    @foreach ($megaMenuServiceCategories as $category)
      <div class="eq-mnav__screen" x-show="mnavScreen === 'svc-{{ $category->id }}'" x-cloak>
        <button type="button" class="eq-mnav__back" @click="mnavBack()">{!! $mnavBack !!}<span>Servicios</span></button>
        <h2 class="eq-mnav__title">{{ $category->name }}</h2>
        <a href="{{ url($category->publicPath()) }}" class="eq-mnav__all" @click="closeMobileNav()">Ver todos los servicios</a>
        @foreach ($category->activeChildren as $child)
          <a href="{{ url($child->publicPath()) }}" class="eq-mnav__item" @click="closeMobileNav()"><span>{{ $child->name }}</span></a>
        @endforeach
      </div>
    @endforeach
  </div>
</header>
