<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Plantilla de especificaciones por categoría (fase 6). Las obligatorias solo avisan, nunca bloquean. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_spec_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->constrained('product_categories')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('unit', 30)->nullable();
            $table->boolean('is_required')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['category_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_spec_templates');
    }
};
