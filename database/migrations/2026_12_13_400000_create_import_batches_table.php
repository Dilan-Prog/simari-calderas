<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Productos v2 · fase 6: «Deshacer importación» (15 min). Una fila por importación real (no simulación).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('mode', 10);
            $table->string('file_name')->nullable();
            // {product_id: updated_at justo después de crearlo}
            $table->json('created_ids')->nullable();
            // {product_id: {old: {columna: valor anterior}, after: updated_at tras importar}}
            $table->json('updated_snapshot')->nullable();
            $table->unsignedInteger('rows_created')->default(0);
            $table->unsignedInteger('rows_updated')->default(0);
            $table->timestamp('created_at')->nullable()->index();
            $table->timestamp('undone_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
    }
};
