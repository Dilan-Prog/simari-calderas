<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reseñas de productos (Ecommerce › Reseñas de productos, 21 dic 2026). Solo tablas nuevas:
 *  - review_requests: enlace único /r/{token} por pedido (tienda o requisición), vence a los 90 días.
 *  - product_reviews: una reseña por producto y pedido («Compra verificada»); nada se publica sin aprobación.
 *  - review_photos: hasta 4 fotos por reseña, fuera de public/ (UploadPath, carpeta review-photos).
 *  - review_events: historial (pidió la reseña, el cliente envió, publicó, rechazó, ocultó, respondió).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('review_requests')) {
            Schema::create('review_requests', function (Blueprint $t) {
                $t->id();
                $t->string('token', 40)->unique();
                $t->string('order_type', 10);                   // store (Ecommerce › Órdenes) | sales (Ventas › Requisiciones)
                $t->unsignedBigInteger('order_id');
                $t->unsignedBigInteger('customer_id')->nullable();
                $t->string('contact_name', 150)->nullable();
                $t->string('contact_email', 190)->nullable();
                $t->string('contact_phone', 40)->nullable();
                $t->json('product_ids')->nullable();            // productos a calificar elegidos en «Pedir reseña»
                $t->string('template', 30)->nullable();
                $t->text('message')->nullable();
                $t->string('channel', 20)->nullable();          // whatsapp | correo | copiar (último usado)
                $t->unsignedInteger('sent_count')->default(0);
                $t->unsignedBigInteger('created_by_user_id')->nullable();
                $t->timestamp('expires_at')->nullable();
                $t->timestamp('last_sent_at')->nullable();
                $t->timestamp('opened_at')->nullable();
                $t->timestamps();
                $t->index(['order_type', 'order_id']);
            });
        }

        if (! Schema::hasTable('product_reviews')) {
            Schema::create('product_reviews', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('product_id')->index();
                $t->string('order_type', 10);
                $t->unsignedBigInteger('order_id');
                $t->unsignedBigInteger('order_item_id')->nullable();
                $t->unsignedBigInteger('review_request_id')->nullable()->index();
                $t->unsignedBigInteger('customer_id')->nullable()->index();
                $t->string('origin', 10)->default('enlace');    // enlace | cuenta
                $t->unsignedTinyInteger('rating');
                $t->string('title', 120)->nullable();
                $t->text('body')->nullable();
                $t->string('display_name', 60);
                $t->timestamp('consent_at')->nullable();
                $t->string('status', 12)->default('pendiente')->index();   // pendiente | publicada | rechazada | oculta
                $t->string('status_reason', 30)->nullable();               // motivo (rechazar / ocultar)
                $t->text('reply')->nullable();                             // «Respuesta de Equiterm Industries»
                $t->timestamp('replied_at')->nullable();
                $t->unsignedBigInteger('replied_by_user_id')->nullable();
                $t->timestamp('published_at')->nullable();
                $t->timestamp('moderated_at')->nullable();
                $t->unsignedBigInteger('moderated_by_user_id')->nullable();
                $t->string('submitted_ip', 45)->nullable();
                $t->timestamps();
                $t->unique(['order_type', 'order_id', 'product_id'], 'product_reviews_order_product_unique');
                $t->index(['product_id', 'status']);
            });
        }

        if (! Schema::hasTable('review_photos')) {
            Schema::create('review_photos', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('product_review_id')->index();
                $t->string('path', 255);
                $t->string('original_name', 190)->nullable();
                $t->unsignedInteger('size')->default(0);
                $t->unsignedTinyInteger('sort')->default(0);
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('review_events')) {
            Schema::create('review_events', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('product_review_id')->nullable()->index();
                $t->unsignedBigInteger('review_request_id')->nullable()->index();
                $t->string('event', 30);
                $t->string('detail', 255)->nullable();
                $t->unsignedBigInteger('user_id')->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('review_events');
        Schema::dropIfExists('review_photos');
        Schema::dropIfExists('product_reviews');
        Schema::dropIfExists('review_requests');
    }
};
