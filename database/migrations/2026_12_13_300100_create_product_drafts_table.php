<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Borrador como versión aparte (fase 6): cambios guardados sin tocar lo publicado. Uno abierto por producto y usuario. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->json('payload');
            $table->timestamp('base_updated_at')->nullable();
            $table->timestamps();
            $table->unique(['product_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_drafts');
    }
};
