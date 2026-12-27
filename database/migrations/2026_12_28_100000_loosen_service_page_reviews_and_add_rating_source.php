<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rating y reseñas de las páginas de servicio:
 *  - una reseña puede quedar «sin servicio» (service_page_id nulo): borrar la página ya no la borra.
 *  - service_pages.rating_source: 'auto' (sale de las reseñas de encuesta visibles) o 'manual' (promedio escrito a mano).
 *
 * Las páginas que ya existen no cambian en el sitio: las que muestran cifras escritas a mano, y las que no muestran
 * promedio pero ya tienen reseñas de cliente visibles (en automático empezarían a mostrarlo), quedan en 'manual'.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_page_reviews', fn (Blueprint $t) => $t->dropForeign(['service_page_id']));
        Schema::table('service_page_reviews', fn (Blueprint $t) => $t->unsignedBigInteger('service_page_id')->nullable()->change());
        Schema::table('service_page_reviews', fn (Blueprint $t) => $t->foreign('service_page_id')->references('id')->on('service_pages')->nullOnDelete());

        Schema::table('service_pages', fn (Blueprint $t) => $t->string('rating_source', 10)->default('auto')->after('faqs'));

        DB::table('service_pages')
            ->where(fn ($q) => $q->whereNotNull('rating_average_displayed')
                ->orWhereNotNull('rating_total_rated')
                ->orWhereNotNull('rating_distribution')
                ->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('service_page_reviews')
                    ->whereColumn('service_page_reviews.service_page_id', 'service_pages.id')
                    ->where('is_visible', true)
                    ->where(fn ($s) => $s->whereNotNull('service_rating_id')->orWhere('source', 'client'))))
            ->update(['rating_source' => 'manual']);
    }

    public function down(): void
    {
        Schema::table('service_pages', fn (Blueprint $t) => $t->dropColumn('rating_source'));

        Schema::table('service_page_reviews', fn (Blueprint $t) => $t->dropForeign(['service_page_id']));
        // Con reseñas sin servicio la columna se queda nullable: volverla obligatoria exigiría borrarlas.
        if (! DB::table('service_page_reviews')->whereNull('service_page_id')->exists()) {
            Schema::table('service_page_reviews', fn (Blueprint $t) => $t->unsignedBigInteger('service_page_id')->nullable(false)->change());
        }
        Schema::table('service_page_reviews', fn (Blueprint $t) => $t->foreign('service_page_id')->references('id')->on('service_pages')->cascadeOnDelete());
    }
};
