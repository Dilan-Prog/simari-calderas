<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bloqueo completo de edición de la ficha v2 (fase 6). Un producto, un dueño.
 * Vence a los 2 min sin latido (pestaña cerrada) o a los 30 min sin actividad del usuario.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_locks', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->primary();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('acquired_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->timestamp('activity_at')->nullable();
            $table->string('tab', 40)->nullable();
            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_locks');
    }
};
