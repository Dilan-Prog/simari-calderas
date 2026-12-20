<?php

namespace Tests\Feature\ProductsV2;

use App\Models\Brand;
use App\Models\ProductDocument;
use App\Models\ProductImage;
use App\Models\Products;
use App\Models\Role;
use App\Models\User;
use App\Support\UploadPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesProductBlockFixtures;
use Tests\TestCase;

/**
 * Imágenes y documentos compartidos entre productos (20 dic 2026): «Elegir existente» en la galería, «Usar
 * existente» en la Documentación técnica (una ficha técnica en N productos) y el archivo solo se borra del disco
 * cuando ya ningún producto lo usa.
 */
class SharedMediaTest extends TestCase
{
    use RefreshDatabase;
    use CreatesProductBlockFixtures;

    private function admin(): User
    {
        $role = Role::create(['name_role' => 'Administrador', 'name_role_es' => 'Administrador']);

        return User::create([
            'first_name' => 'Admin', 'last_name' => 'Test', 'position' => 'Administrador',
            'phone' => '5555555555', 'email' => 'admin-' . uniqid() . '@example.com',
            'password' => bcrypt('password'), 'status' => 'active',
            'rfc' => 'XAXX010101000', 'role_id' => $role->id,
        ]);
    }

    private function payload(Products $p, array $over = []): array
    {
        $brand = $p->brand_id ?: Brand::create(['name' => 'Marca ' . uniqid(), 'slug' => 'marca-' . uniqid(), 'is_active' => true])->id;

        return array_merge(['name' => $p->name, 'sku' => $p->sku, 'category_id' => $p->category_id, 'brand_id' => $brand, 'price' => 100], $over);
    }

    private function docFile(string $name): string
    {
        $rel = 'product-documents/' . $name;
        $dir = UploadPath::full('product-documents');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents(UploadPath::full($rel), '%PDF-1.4 prueba');

        return $rel;
    }

    public function test_elegir_imagen_existente_liga_el_mismo_archivo(): void
    {
        $admin = $this->admin();
        $a = $this->makeProduct(['name' => 'Producto 1', 'slug' => 'producto-1-' . uniqid()]);
        $b = $this->makeProduct(['name' => 'Producto 2', 'slug' => 'producto-2-' . uniqid()]);
        $img = ProductImage::create(['product_id' => $a->id, 'image_url' => 'products/compartida.jpg', 'sort_order' => 0]);

        $this->actingAs($admin)->put(route('admin.products.update', $b->id), $this->payload($b, [
            'existing_image_ids' => [$img->id], 'image_source_order' => ['existing'], 'image_alts' => ['Foto compartida'],
        ]))->assertSessionHasNoErrors();

        $copy = ProductImage::where('product_id', $b->id)->first();
        $this->assertNotNull($copy);
        $this->assertSame('products/compartida.jpg', $copy->image_url);
        $this->assertSame('Foto compartida', $copy->alt_text);

        // La biblioteca la lista una sola vez, usada en 2 productos.
        $lib = $this->actingAs($admin)->getJson(route('admin.products.images.library'))->assertOk()->json('data');
        $this->assertCount(1, $lib);
        $this->assertSame(2, $lib[0]['used_count']);
    }

    public function test_usar_documento_existente_en_varios_productos_y_borrado_seguro(): void
    {
        $admin = $this->admin();
        $a = $this->makeProduct(['name' => 'Producto 3', 'slug' => 'producto-3-' . uniqid()]);
        $b = $this->makeProduct(['name' => 'Producto 4', 'slug' => 'producto-4-' . uniqid()]);
        $c = $this->makeProduct(['name' => 'Producto 5', 'slug' => 'producto-5-' . uniqid()]);
        $path = $this->docFile('ficha-' . uniqid() . '.pdf');
        $src = ProductDocument::create(['product_id' => $a->id, 'type' => 'ficha', 'path' => $path, 'original_name' => 'Ficha REU.pdf', 'created_at' => now()]);

        // La biblioteca de documentos (ayuda F4) trae el archivo con su producto.
        $r = $this->actingAs($admin)->getJson(route('admin.products.documents.library'))->assertOk();
        $this->assertSame((string) $src->id, $r->json('rows.0.id'));
        $this->assertSame('Ficha REU.pdf', $r->json('rows.0.label'));
        $this->assertSame('Ficha Técnica', $r->json('rows.0.type'));

        // Se liga a B como ficha técnica y a C como catálogo: mismo archivo.
        $this->actingAs($admin)->put(route('admin.products.update', $b->id), $this->payload($b, ['doc_existing' => ['doc_ficha' => $src->id]]))->assertSessionHasNoErrors();
        $this->actingAs($admin)->put(route('admin.products.update', $c->id), $this->payload($c, ['doc_existing' => ['doc_catalogo' => $src->id]]))->assertSessionHasNoErrors();
        $this->assertSame($path, $b->documents()->where('type', 'ficha')->value('path'));
        $this->assertSame($path, $c->documents()->where('type', 'catalogo')->value('path'));
        $this->assertSame(3, (int) $this->actingAs($admin)->getJson(route('admin.products.documents.library'))->json('rows.0.used'));

        // Un id que no existe se rechaza.
        $this->actingAs($admin)->put(route('admin.products.update', $b->id), $this->payload($b, ['doc_existing' => ['doc_manual' => 999999]]))
            ->assertSessionHasErrors('doc_existing.doc_manual');

        // Subir otra ficha a B reemplaza su renglón pero NO borra el archivo (A y C lo siguen usando).
        $this->actingAs($admin)->put(route('admin.products.update', $b->id), $this->payload($b, [
            'doc_ficha' => \Illuminate\Http\UploadedFile::fake()->create('nueva.pdf', 10, 'application/pdf'),
        ]))->assertSessionHasNoErrors();
        $this->assertNotSame($path, $b->documents()->where('type', 'ficha')->value('path'));
        $this->assertFileExists(UploadPath::full($path));
        @unlink(UploadPath::full((string) $b->documents()->where('type', 'ficha')->value('path')));
        @unlink(UploadPath::full($path));
    }
}
