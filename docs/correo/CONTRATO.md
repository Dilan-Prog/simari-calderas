# Gestión de correos — contrato entre módulos

Cliente de correo IMAP/SMTP dentro del sistema (reemplaza Outlook). Un buzón de
Hostinger por ahora (`email_accounts`), todas sus carpetas, todos los correos.

## Datos (ya creados)
- Migración: `database/migrations/2026_12_07_100000_create_email_client_tables.php`
- Modelos en `app/Models/Mail/`: `EmailAccount`, `EmailFolder` (ROLE_LABELS/ROLE_ORDER),
  `EmailThread` (CATEGORIES, `normalizeSubject()`, `refreshAggregates()`),
  `EmailMessage` (`cleanMessageId`, `hashMessageId`, `setMessageIdValue`),
  `EmailAttachment` (DIR = mail-attachments, `fullPath()`), `EmailLabel`, `EmailRule`.

## Servicios (namespace `App\Services\Mail`) y dueños

### Sincronización (agente CORE)
- `ImapConnector::client(EmailAccount): \Webklex\PHPIMAP\Client` (conectado).
- `ImapConnector::test(EmailAccount|array $cfg): array{ok:bool, message:string, folders:array<{path,name,role}>, smtp_ok:bool, smtp_message:string}`
  (acepta un arreglo con los datos del formulario para probar ANTES de guardar).
- `FolderRoleDetector::detect(string $path, array $attributes): string` (inbox|sent|drafts|trash|spam|archive|custom; atributos SPECIAL-USE + nombres comunes INBOX.Sent, Enviados, Drafts, Borradores, Trash, Papelera, Junk, Spam, Archive).
- `MailSyncService::syncAccount(EmailAccount, int $maxPerFolder = 200): array` → `{folders:int, imported:int, updated:int, errors:string[]}`;
  `syncFolders(EmailAccount): Collection<EmailFolder>`; `syncFolder(EmailFolder, int $max): array`.
  Incremental por UID (uidvalidity/last_uid); importa primero lo más reciente; nunca marca como leído (PEEK);
  refresca flags (\Seen, \Flagged, \Answered, \Draft, \Deleted) de los últimos N y detecta borrados; actualiza total_count/unread_count.
- `MessageImporter::importRaw(EmailAccount, ?EmailFolder, string $rawMime, ?int $uid = null, array $flags = []): EmailMessage`
  (MIME completo → mensaje + adjuntos + hilo + rebote + contacto + reglas; idempotente por (folder, uid) y por message_id_hash dentro de la cuenta).
- `AttachmentStore::put(string $contents, string $filename, int $messageId): string` (ruta relativa bajo `mail-attachments/Y/m/{id}/`), `AttachmentStore::get(EmailAttachment): ?string`.
- `ThreadResolver::resolve(EmailMessage): EmailThread`.
- `BounceDetector::inspect(EmailMessage, string $raw): void`.
- `ContactMatcher::match(string $email): array{customer_id:?int, supplier_id:?int, lead_id:?int, category:?string}` y `ContactMatcher::search(string $q, int $limit=10): array<{email,name,type:cliente|proveedor|lead|contacto, id, company}>` (para autocompletar destinatarios).
- `MailRuleEngine::apply(EmailMessage, EmailThread): array` (acciones aplicadas; incluye `ignore_intake`).
- `LeadIntakeBridge::handle(EmailMessage, EmailThread): void` — solo si `account.intake_mode === 'system'` y el correo es de entrada nuevo: usa `LeadService::captureFromEmail` como hoy hace N8N.
- Comando `php artisan mail:sync {--account=} {--max=200} {--full}`; programado cada minuto (withoutOverlapping) en `app/Console/Kernel.php`.

### Envío y acciones sobre IMAP (agente ENVÍO)
- `MailSender::send(EmailAccount, array $data, User $user): EmailMessage`
  `$data = {to:[{email,name}], cc:[], bcc:[], subject, html, text?, in_reply_to_message_id?:int (EmailMessage.id), forward_of_message_id?:int, attachments:UploadedFile[], keep_attachment_ids?:int[] (reenviar adjuntos existentes), draft_id?:int, thread_id?:int, quote_ids?:int[]}`
  SMTP con las credenciales del buzón; Message-ID/In-Reply-To/References correctos; firma del buzón; guarda ANTES de enviar (send_status queued→sent|failed); luego IMAP APPEND a la carpeta Enviados con \Seen; si había borrador lo elimina.
- `MailDraftService::save(EmailAccount, array $data, User, ?EmailMessage $draft = null): EmailMessage` (local + APPEND a Borradores con \Draft; reemplaza la versión anterior) y `discard(EmailMessage)`.
- `ImapActions`: `markRead(EmailMessage|EmailThread, bool)`, `star(…, bool)`, `move(EmailMessage|EmailThread, EmailFolder)`, `trash(…)`, `restore(…)`, `deleteForever(…)`, `emptyFolder(EmailFolder)` — aplican en BD y en IMAP (STORE / MOVE o COPY+EXPUNGE). Tolerantes a fallos de red: si IMAP falla se registra y se reintenta en la siguiente sincronización.

### Pantallas (agente UI) — permiso `emails` (view/create/edit/delete)
- Menú «Gestión de correos» arriba de «Conversiones a Google». Rutas `admin.emails.*` bajo `/admin/correos`.
- Cliente de 3 paneles: carpetas con conteos (total y no leídos), lista de conversaciones, lectura (HTML limpio en iframe aislado), redactar/responder/reenviar con autocompletado de clientes/proveedores/leads (`ContactMatcher::search`) y datos del cliente.

### Configuración (agente INTEGRACIONES) — permiso `settings`
- Integraciones → Correo → «Buzón (IMAP)»: alta/edición, Probar conexión, Sincronizar ahora, estado y errores, modo de recepción (N8N/Sistema), días a importar.
- Etiquetas y Reglas (CRUD).
