<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Favoritos y Recientes del header SAP (por usuario). item_key = clave del registro config/admin_nav.php.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_nav_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 10); // fav | recent
            $table->string('item_key', 150);
            $table->timestamp('used_at')->nullable();
            $table->unique(['user_id', 'kind', 'item_key']);
            $table->index(['user_id', 'kind', 'used_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_nav_items');
    }
};
