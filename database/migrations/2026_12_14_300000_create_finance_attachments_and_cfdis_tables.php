<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finanzas v2 — piezas compartidas por Cuentas por Cobrar y Cuentas por Pagar (solo tablas nuevas):
 *  - finance_attachments: archivos privados ligados a un documento (polimórfico: receivable, payable, payment…):
 *    comprobantes de cobro/pago, XML y PDF del CFDI. Se guardan fuera de /media (PrivateUploadPath).
 *  - finance_cfdis: datos del CFDI (factura) de un documento, uno por documento.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('finance_attachments')) {
            Schema::create('finance_attachments', function (Blueprint $table) {
                $table->id();
                $table->string('attachable_type', 30);          // receivable | payable | payment
                $table->unsignedBigInteger('attachable_id');
                $table->string('kind', 20)->default('comprobante'); // comprobante | cfdi_xml | cfdi_pdf | otro
                $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete(); // cobro/pago ligado (📎)
                $table->string('path');                          // relativo a PrivateUploadPath::base()
                $table->string('original_name', 200);
                $table->string('mime', 100)->nullable();
                $table->string('extension', 10)->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->json('meta')->nullable();                // p. ej. datos leídos del XML del CFDI
                $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['attachable_type', 'attachable_id']);
                $table->index('kind');
            });
        }

        if (! Schema::hasTable('finance_cfdis')) {
            Schema::create('finance_cfdis', function (Blueprint $table) {
                $table->id();
                $table->string('cfdiable_type', 30);             // receivable | payable
                $table->unsignedBigInteger('cfdiable_id');
                $table->string('uuid', 36)->nullable();
                $table->string('series', 25)->nullable();
                $table->string('folio', 40)->nullable();
                $table->date('issue_date')->nullable();
                $table->string('issuer_rfc', 13)->nullable();
                $table->string('issuer_name', 250)->nullable();
                $table->string('receiver_rfc', 13)->nullable();
                $table->string('receiver_name', 250)->nullable();
                $table->string('cfdi_use', 5)->nullable();      // Uso CFDI (G03, I08…)
                $table->string('payment_method', 3)->nullable(); // PUE | PPD
                $table->string('payment_form', 3)->nullable();   // 01, 03, 99…
                $table->string('currency', 3)->nullable();
                $table->decimal('total', 14, 2)->nullable();
                $table->foreignId('xml_attachment_id')->nullable()->constrained('finance_attachments')->nullOnDelete();
                $table->foreignId('pdf_attachment_id')->nullable()->constrained('finance_attachments')->nullOnDelete();
                $table->timestamps();

                $table->unique(['cfdiable_type', 'cfdiable_id']);
                $table->index('uuid');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_cfdis');
        Schema::dropIfExists('finance_attachments');
    }
};
