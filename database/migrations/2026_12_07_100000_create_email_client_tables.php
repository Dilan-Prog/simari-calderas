<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gestión de correos: cliente IMAP/SMTP dentro del sistema (como Outlook).
 *
 * - email_accounts: buzón (Hostinger) con credenciales IMAP/SMTP cifradas.
 * - email_folders: carpetas del buzón (Entrada, Enviados, Borradores, Papelera,
 *   Spam, Archivo y personalizadas) con su estado de sincronización por UID.
 * - email_threads: conversaciones (hilos por Message-ID / In-Reply-To /
 *   References), ligadas a lead / cliente / proveedor y clasificadas.
 * - email_messages: cada correo (entrada o salida), con texto y HTML completos.
 * - email_attachments: adjuntos guardados fuera de public (UploadPath privado).
 * - email_labels + email_label_thread: clasificación (etiquetas).
 * - email_rules: reglas configurables (condiciones → acciones).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_accounts', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('email', 190)->unique();
            $t->string('from_name', 120)->nullable();
            $t->string('username', 190);
            $t->text('password');                       // cifrada (cast encrypted)
            $t->string('imap_host', 190)->default('imap.hostinger.com');
            $t->unsignedSmallInteger('imap_port')->default(993);
            $t->string('imap_encryption', 10)->default('ssl'); // ssl|tls|none
            $t->string('smtp_host', 190)->default('smtp.hostinger.com');
            $t->unsignedSmallInteger('smtp_port')->default(465);
            $t->string('smtp_encryption', 10)->default('ssl');
            $t->text('signature_html')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('sync_enabled')->default(true);
            // 'system' = el sistema crea leads/tareas al recibir; 'n8n' = N8N sigue
            // haciéndolo (el sistema solo sincroniza y muestra, sin duplicar leads).
            $t->string('intake_mode', 10)->default('n8n');
            // Primera sincronización: cuántos días hacia atrás importar (null = todo).
            $t->unsignedInteger('import_days')->nullable();
            $t->foreignId('default_assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('last_synced_at')->nullable();
            $t->text('last_error')->nullable();
            $t->timestamps();
        });

        Schema::create('email_folders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained('email_accounts')->cascadeOnDelete();
            $t->string('path', 255);                    // ruta IMAP completa (INBOX.Sent)
            $t->string('name', 190);                    // nombre visible
            $t->string('role', 20)->default('custom');  // inbox|sent|drafts|trash|spam|archive|custom
            $t->string('delimiter', 4)->nullable();
            $t->unsignedBigInteger('uidvalidity')->nullable();
            $t->unsignedBigInteger('last_uid')->default(0);
            $t->unsignedInteger('total_count')->default(0);
            $t->unsignedInteger('unread_count')->default(0);
            $t->boolean('is_selectable')->default(true);
            $t->boolean('is_subscribed')->default(true);
            $t->unsignedSmallInteger('sort_order')->default(100);
            $t->timestamp('synced_at')->nullable();
            $t->timestamps();
            $t->unique(['account_id', 'path']);
            $t->index(['account_id', 'role']);
        });

        Schema::create('email_threads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained('email_accounts')->cascadeOnDelete();
            $t->string('subject', 500)->nullable();
            $t->string('normalized_subject', 255)->nullable();
            $t->json('participants')->nullable();       // [{email,name}]
            $t->string('snippet', 300)->nullable();
            $t->timestamp('last_message_at')->nullable();
            $t->unsignedInteger('message_count')->default(0);
            $t->unsignedInteger('unread_count')->default(0);
            $t->boolean('has_attachments')->default(false);
            $t->boolean('is_starred')->default(false);
            $t->string('status', 12)->default('open');  // open|closed
            // Clasificación principal: cliente|proveedor|lead|interno|banco|spam|otro (libre).
            $t->string('category', 30)->nullable();
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedBigInteger('lead_id')->nullable()->index();
            $t->unsignedBigInteger('customer_id')->nullable()->index();
            $t->unsignedBigInteger('supplier_id')->nullable()->index();
            $t->timestamps();
            $t->index(['account_id', 'last_message_at']);
            $t->index(['account_id', 'normalized_subject']);
        });

        Schema::create('email_messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('account_id')->constrained('email_accounts')->cascadeOnDelete();
            $t->foreignId('folder_id')->nullable()->constrained('email_folders')->nullOnDelete();
            $t->foreignId('thread_id')->nullable()->constrained('email_threads')->nullOnDelete();
            $t->unsignedBigInteger('uid')->nullable();  // UID IMAP dentro de folder_id
            $t->string('message_id', 500)->nullable();  // sin <>
            $t->char('message_id_hash', 40)->nullable()->index(); // sha1(lower(message_id))
            $t->string('in_reply_to', 500)->nullable();
            $t->text('references')->nullable();         // ids separados por espacio
            $t->string('from_email', 190)->nullable()->index();
            $t->string('from_name', 190)->nullable();
            $t->json('to')->nullable();                 // [{email,name}]
            $t->json('cc')->nullable();
            $t->json('bcc')->nullable();
            $t->json('reply_to')->nullable();
            $t->string('subject', 500)->nullable();
            $t->longText('text_body')->nullable();
            $t->longText('html_body')->nullable();      // crudo; se limpia al mostrar
            $t->string('snippet', 300)->nullable();
            $t->timestamp('sent_at')->nullable()->index(); // fecha del encabezado Date
            $t->string('direction', 3)->default('in');  // in|out
            $t->boolean('is_read')->default(false);
            $t->boolean('is_starred')->default(false);
            $t->boolean('is_answered')->default(false);
            $t->boolean('is_draft')->default(false);
            $t->boolean('is_deleted')->default(false);  // \Deleted / movido a papelera local
            $t->boolean('has_attachments')->default(false);
            $t->unsignedInteger('size')->nullable();
            // Rebotes (DSN): destinatario y estado reportados.
            $t->boolean('is_bounce')->default(false);
            $t->string('bounce_recipient', 190)->nullable();
            $t->string('bounce_status', 60)->nullable();
            // Envío desde el sistema: queued|sent|failed (null = sincronizado del buzón).
            $t->string('send_status', 10)->nullable();
            $t->text('send_error')->nullable();
            $t->foreignId('sent_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['folder_id', 'uid']);
            $t->index(['thread_id', 'sent_at']);
            $t->index(['folder_id', 'is_deleted', 'sent_at']);
        });

        Schema::create('email_attachments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('message_id')->constrained('email_messages')->cascadeOnDelete();
            $t->string('filename', 255);
            $t->string('mime', 120)->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->string('content_id', 255)->nullable();  // imágenes incrustadas (cid:)
            $t->boolean('is_inline')->default(false);
            $t->string('path', 500)->nullable();        // relativo a UploadPath (privado)
            $t->timestamps();
        });

        Schema::create('email_labels', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60)->unique();
            $t->string('color', 9)->default('#6b7280');
            $t->unsignedSmallInteger('sort_order')->default(100);
            $t->timestamps();
        });

        Schema::create('email_label_thread', function (Blueprint $t) {
            $t->foreignId('label_id')->constrained('email_labels')->cascadeOnDelete();
            $t->foreignId('thread_id')->constrained('email_threads')->cascadeOnDelete();
            $t->primary(['label_id', 'thread_id']);
        });

        Schema::create('email_rules', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->boolean('is_active')->default(true);
            $t->unsignedSmallInteger('priority')->default(100);
            $t->boolean('stop_processing')->default(false);
            // [{field: from|from_domain|to|subject|body, op: contains|equals|ends_with, value}]
            $t->json('conditions');
            // [{type: label|category|assign|ignore_intake|mark_read|star|link_customer|link_supplier, value}]
            $t->json('actions');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_rules');
        Schema::dropIfExists('email_label_thread');
        Schema::dropIfExists('email_labels');
        Schema::dropIfExists('email_attachments');
        Schema::dropIfExists('email_messages');
        Schema::dropIfExists('email_threads');
        Schema::dropIfExists('email_folders');
        Schema::dropIfExists('email_accounts');
    }
};
