<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Blog: completa las tablas de abril con lo que usan el panel y /blog. Solo agrega; idempotente.
     *  - blog_post_products: productos relacionados, con orden.
     *  - blog_post_daily_views: visitas por día (solo el conteo, ningún dato del visitante).
     *  - blog_posts: texto ALT de la portada, total de visitas, índice de publicación y papelera.
     * deleted_at va al final a propósito: BlogPost::ready() la usa como señal de que la migración terminó.
     */
    public function up(): void
    {
        if (! Schema::hasTable('blog_post_products')) {
            Schema::create('blog_post_products', function (Blueprint $table) {
                $table->foreignId('post_id')->constrained('blog_posts')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->unsignedInteger('sort_order')->default(0);
                $table->primary(['post_id', 'product_id']);
            });
        }
        if (! Schema::hasTable('blog_post_daily_views')) {
            Schema::create('blog_post_daily_views', function (Blueprint $table) {
                $table->foreignId('post_id')->constrained('blog_posts')->cascadeOnDelete();
                $table->date('day');
                $table->unsignedInteger('views')->default(0);
                $table->primary(['post_id', 'day']);
            });
        }
        if (! Schema::hasColumn('blog_posts', 'cover_image_alt')) {
            Schema::table('blog_posts', fn (Blueprint $table) => $table->string('cover_image_alt', 255)->nullable()->after('cover_image_url'));
        }
        if (! Schema::hasColumn('blog_posts', 'views_count')) {
            Schema::table('blog_posts', fn (Blueprint $table) => $table->unsignedInteger('views_count')->default(0)->after('published_at'));
        }
        if (! Schema::hasColumn('blog_posts', 'deleted_at')) {
            Schema::table('blog_posts', function (Blueprint $table) {
                $table->softDeletes();
                $table->index(['status', 'published_at'], 'blog_posts_status_published_index');
            });
        }

        // Permisos del módulo «blog» (crear, editar, eliminar): solo el catálogo; no se asignan a ningún rol.
        if (Schema::hasTable('permissions')) {
            Permission::syncFromConfig();
        }
    }

    public function down(): void
    {
        // Las filas de permiso son catálogo; se dejan. Al quitar la papelera, lo que estaba en ella volvería a verse: pasa a borrador.
        if (Schema::hasColumn('blog_posts', 'deleted_at')) {
            \Illuminate\Support\Facades\DB::table('blog_posts')->whereNotNull('deleted_at')->update(['status' => 'draft']);
            Schema::table('blog_posts', function (Blueprint $table) {
                $table->dropIndex('blog_posts_status_published_index');
                $table->dropSoftDeletes();
            });
        }
        foreach (['views_count', 'cover_image_alt'] as $col) {
            if (Schema::hasColumn('blog_posts', $col)) {
                Schema::table('blog_posts', fn (Blueprint $table) => $table->dropColumn($col));
            }
        }
        Schema::dropIfExists('blog_post_daily_views');
        Schema::dropIfExists('blog_post_products');
    }
};
