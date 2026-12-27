<?php

namespace App\Http\Controllers\Backend\HomeSectionsV2;

use App\Http\Controllers\Backend\HomeSectionController;
use App\Models\HomeSection;
use App\Support\LinkTarget;
use Illuminate\Http\Request;

/**
 * Guardado de Inicio - Secciones v2: es el controlador clásico (misma validación, asignación a producto y confirmación al
 * borrar) con un solo cambio: lo que no se tocó en la ficha se queda EXACTAMENTE como estaba. El clásico rearma toda la
 * configuración en cada guardado (tipos de dato, claves que no conoce, enlaces antiguos `link_url`…); aquí se compara lo
 * recibido contra lo que la ficha mostraba y solo se escriben las claves que cambiaron.
 */
class ClassicSections extends HomeSectionController
{
    /** Enlace nuevo → campo antiguo de URL suelta: si cambia el enlace, cambian los dos. */
    private const LEGACY_URL = ['link' => 'link_url', 'banner_link' => 'banner_link_url'];

    /** Sección de la que se copia (Copiar): también conserva su configuración intacta. */
    public ?HomeSection $source = null;

    /** Para $from: su origen de productos actual se acepta aunque ya no se ofrezca (p. ej. «Más vendidos»). */
    public static function for(?HomeSection $from): self
    {
        $self = app(self::class);
        $self->source = $from;
        if ($now = $from?->config['source'] ?? null) {
            $self->sources[] = $now;
            $self->productPageSources[] = $now;
        }

        return $self;
    }

    public static function types(?string $page): array
    {
        return (new self())->allowedTypesFor($page);
    }

    public static function sources(?string $page): array
    {
        $self = new self();

        return $page === 'product' || self::isProductBlockPage($page) ? $self->productPageSources : $self->sources;
    }

    /** Configuración que resulta de los campos del formulario. */
    public function configFrom(Request $request, string $type): ?array
    {
        return $this->buildConfig($request, $type);
    }

    /** ¿La configuración que llega es distinta de la que mostraba la ficha de $from? */
    public function changed(Request $request, ?HomeSection $from): bool
    {
        $type = (string) $request->input('type');

        return ! $from || $from->type !== $type || ! self::same($this->buildConfig($request, $type), $this->shown($type, $from->config));
    }

    /** Lo que el clásico guardaría si se manda la ficha tal como se abrió. */
    private function shown(string $type, ?array $config): ?array
    {
        return $this->buildConfig(Request::create('/', 'POST', self::clean(self::payload($type, $config ?? []))), $type);
    }

    protected function fillSection(HomeSection $section, Request $request): void
    {
        $from = $section->exists ? $section : $this->source;
        $was = $from ? ['type' => $from->type, 'config' => $from->config, 'link' => $from->heading_link, 'title' => $from->title, 'name' => $from->name] : null;

        parent::fillSection($section, $request);
        // El nombre interno sirve en cualquier página (el clásico solo lo guarda en las de producto).
        $section->name = trim((string) $request->input('name', '')) ?: null;
        if (! $was) {
            return;
        }
        foreach (['title', 'name'] as $k) {
            if (self::same($section->{$k}, $was[$k])) {
                $section->{$k} = $was[$k];
            }
        }
        if (self::same($section->heading_link, LinkTarget::normalize($was['link']))) {
            $section->heading_link = $was['link'];
        }
        if ($was['type'] === $section->type) {
            $section->config = self::merge($was['config'], $this->shown($section->type, $was['config']) ?? [], $section->config ?? []);
        }
    }

    private static function merge(?array $orig, array $shown, array $new): ?array
    {
        $out = $orig ?? [];
        foreach ($new as $k => $v) {
            if (self::same($v, $shown[$k] ?? null)) {
                continue;
            }
            if ($k === 'left' || $k === 'right') {
                $out[$k] = self::merge((array) ($orig[$k] ?? []), (array) ($shown[$k] ?? []), (array) $v);
                continue;
            }
            $out[$k] = $v;
            if (isset(self::LEGACY_URL[$k])) {
                $out[self::LEGACY_URL[$k]] = $new[self::LEGACY_URL[$k]] ?? null;
            }
        }

        return $orig === null && ! $out ? null : $out;
    }

    /** Iguales para quien captura: sin contar espacios de las orillas, saltos de línea ni si un número viene como texto. */
    public static function same(mixed $a, mixed $b): bool
    {
        return self::norm($a) === self::norm($b);
    }

    private static function norm(mixed $v): mixed
    {
        if (is_array($v)) {
            if (! array_is_list($v)) {
                ksort($v);
            }

            return array_map([self::class, 'norm'], $v);
        }
        if (is_bool($v)) {
            return $v ? '1' : '0';
        }

        return preg_replace('/^[\s\x{FEFF}\x{200B}\x{00A0}]+|[\s\x{FEFF}\x{200B}\x{00A0}]+$/u', '', str_replace(["\r\n", "\r"], "\n", (string) $v)) ?? (string) $v;
    }

    /** Como los middleware de la web: sin espacios en las orillas y lo vacío es null. */
    private static function clean(array $data): array
    {
        return array_map(fn ($v) => is_array($v) ? self::clean($v) : (is_string($v) ? (($t = trim($v)) === '' ? null : $t) : $v), $data);
    }

    /** Campos del formulario que muestra la ficha para una configuración guardada (los mismos nombres del editor clásico). */
    public static function payload(string $type, array $c): array
    {
        $products = fn (string $p) => [
            $p . 'source' => $c['source'] ?? 'featured', $p . 'category_id' => $c['category_id'] ?? null, $p . 'brand_id' => $c['brand_id'] ?? null,
            $p . 'collection_id' => $c['collection_id'] ?? null, $p . 'tag' => $c['tag'] ?? null, $p . 'exclude_current' => ($c['exclude_current'] ?? true) ? '1' : '0',
            $p . 'product_ids' => array_values((array) ($c['product_ids'] ?? [])), $p . 'limit' => $c['limit'] ?? null,
        ];
        $banner = fn (string $p, array $b) => [$p . 'image_url' => $b['image_url'] ?? null, $p . 'alt' => $b['alt'] ?? null, $p . 'link' => self::link($b['link'] ?? null, $b['link_url'] ?? null)];

        return match ($type) {
            'product_carousel' => $products('') + ['eyebrow' => $c['eyebrow'] ?? null],
            'product_carousel_banner' => $products('pcb_') + $banner('pcb_banner_', [
                'image_url' => $c['banner_image_url'] ?? null, 'alt' => $c['banner_alt'] ?? null, 'link' => $c['banner_link'] ?? null, 'link_url' => $c['banner_link_url'] ?? null]),
            'banner' => $banner('banner_', $c),
            'dual_banner' => $banner('left_', (array) ($c['left'] ?? [])) + $banner('right_', (array) ($c['right'] ?? [])),
            'card_carousel' => ['card_items' => array_map(fn ($i) => ['image_url' => $i['image_url'] ?? null, 'text' => $i['text'] ?? null, 'link' => self::link($i['link'] ?? null)], array_values((array) ($c['items'] ?? [])))],
            'category_grid' => ['category_ids' => array_values((array) ($c['category_ids'] ?? []))],
            'html_block' => ['html' => $c['html'] ?? null],
            'faq' => ['faq_description' => $c['description'] ?? null],
            'pool_calculator' => ['pc_source' => $c['source'] ?? 'collection', 'pc_collection_id' => $c['collection_id'] ?? null, 'pc_product_ids' => array_values((array) ($c['product_ids'] ?? []))],
            default => [],
        };
    }

    /** Destino como lo captura el selector de enlaces ({type,id,url,new_tab}); una URL antigua suelta es «URL personalizada». */
    public static function link(?array $link, ?string $legacy = null): array
    {
        $v = ! empty($link['type']) ? LinkTarget::normalize($link) : ($legacy ? LinkTarget::normalize(['type' => 'custom', 'url' => $legacy]) : null);

        return $v ? ['type' => $v['type'], 'id' => $v['id'], 'url' => $v['url'], 'new_tab' => $v['new_tab'] ? '1' : '0'] : ['type' => ''];
    }
}
