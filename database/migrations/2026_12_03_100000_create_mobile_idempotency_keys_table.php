<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Idempotencia genérica de las escrituras de la app móvil (middleware
 * `mobile.idempotent`, docs/api-movil-escrituras.md § 4). La llave única
 * `key` sirve también de candado: el primer INSERT reserva la clave y las
 * peticiones simultáneas con la misma clave reciben 409 retry_after.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->string('key', 100)->unique();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('method', 10);
            $table->string('path', 255);
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->longText('response_body')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_idempotency_keys');
    }
};
