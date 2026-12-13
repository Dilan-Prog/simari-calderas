<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Productos v2 · fase 6: historial de exportaciones; el archivo se guarda 7 días en storage/app/exports.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('export_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('export_templates')->nullOnDelete();
            $table->string('format', 10);
            $table->string('file_name')->nullable();
            $table->json('columns');
            $table->json('filters')->nullable();
            $table->unsignedInteger('rows')->default(0);
            $table->string('file_path')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_runs');
    }
};
