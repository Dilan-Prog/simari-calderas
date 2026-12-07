<?php

namespace App\Http\Controllers\Backend\Integrations;

use App\Models\Customer;
use App\Models\Mail\EmailAccount;
use App\Models\Mail\EmailFolder;
use App\Models\Mail\EmailLabel;
use App\Models\Mail\EmailRule;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Mail\LegacyInboxSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * Integraciones > «Correo (buzón IMAP)» > Buzón: alta/edición del buzón que
 * sincroniza la Gestión de correos, Probar conexión (con los datos del
 * formulario, sin guardar), Sincronizar ahora y estado de la sincronización.
 *
 * Los servicios de sincronización (App\Services\Mail\ImapConnector y
 * MailSyncService) los provee el módulo CORE; se resuelven por el contenedor
 * para poder reemplazarlos en pruebas y se protegen si aún no existen.
 */
class MailAccountController extends MailSettingsController
{
    public const CONNECTOR = 'App\\Services\\Mail\\ImapConnector';

    public const SYNC_SERVICE = 'App\\Services\\Mail\\MailSyncService';

    public const IMPORT_DAYS = ['all' => 'Todo el historial', '30' => 'Últimos 30 días', '90' => 'Últimos 90 días', '365' => 'Último año (365 días)'];

    public const ENCRYPTIONS = ['ssl' => 'SSL', 'tls' => 'TLS / STARTTLS', 'none' => 'Sin cifrado'];

    // ------------------------------------------------------------------
    // Datos del panel (los usa el parcial _mail_account_panel)
    // ------------------------------------------------------------------

    /** Todo lo que necesita el panel; tolerante a que falten las tablas. */
    public static function panelData(): array
    {
        if (! Schema::hasTable('email_accounts')) {
            return ['ready' => false];
        }

        $account = EmailAccount::query()->orderBy('id')->first();
        $labels = EmailLabel::query()->withCount('threads')->orderBy('sort_order')->orderBy('name')->get();
        $rules = EmailRule::query()->orderBy('priority')->orderBy('id')->get();

        // Nombres de clientes/proveedores ligados por reglas (para mostrar en la lista y el formulario).
        $customerIds = [];
        $supplierIds = [];
        foreach ($rules as $rule) {
            foreach ((array) $rule->actions as $a) {
                if (($a['type'] ?? null) === 'link_customer' && ! empty($a['value'])) {
                    $customerIds[] = (int) $a['value'];
                }
                if (($a['type'] ?? null) === 'link_supplier' && ! empty($a['value'])) {
                    $supplierIds[] = (int) $a['value'];
                }
            }
        }

        return [
            'ready'        => true,
            'account'      => $account,
            'status'       => $account ? static::statusFor($account) : null,
            'defaults'     => $account ? null : LegacyInboxSettings::defaults(),
            'legacyReady'  => ! $account && LegacyInboxSettings::available(),
            'users'        => User::query()->where('status', 'active')->orderBy('first_name')->get(['id', 'first_name', 'last_name']),
            'labels'       => $labels,
            'rules'        => $rules,
            'customerNames' => static::customerNames($customerIds),
            'supplierNames' => static::supplierNames($supplierIds),
            'syncAvailable' => class_exists(self::SYNC_SERVICE) || app()->bound(self::SYNC_SERVICE),
        ];
    }

    public static function customerNames(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        return Customer::query()->whereIn('id', array_unique($ids))->get(['id', 'first_name', 'last_name', 'company', 'email'])
            ->mapWithKeys(fn ($c) => [$c->id => static::customerLabel($c)])->all();
    }

    public static function supplierNames(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        return Supplier::query()->whereIn('id', array_unique($ids))->get(['id', 'company_name', 'contact_name', 'email'])
            ->mapWithKeys(fn ($s) => [$s->id => static::supplierLabel($s)])->all();
    }

    public static function customerLabel($c): string
    {
        $name = trim(($c->first_name ?? '') . ' ' . ($c->last_name ?? ''));
        $parts = array_filter([$c->company ?: null, $name ?: null, $c->email ?: null]);

        return implode(' · ', $parts) ?: ('Cliente #' . $c->id);
    }

    public static function supplierLabel($s): string
    {
        $parts = array_filter([$s->company_name ?: null, $s->contact_name ?: null, $s->email ?: null]);

        return implode(' · ', $parts) ?: ('Proveedor #' . $s->id);
    }

    /** Estado de la sincronización: carpetas con conteos y avance de la importación inicial. */
    public static function statusFor(EmailAccount $account): array
    {
        $folders = EmailFolder::query()->where('account_id', $account->id)
            ->orderBy('sort_order')->orderBy('name')->get();

        $importedByFolder = $account->messages()->getQuery()
            ->selectRaw('folder_id, COUNT(*) as c')->groupBy('folder_id')->pluck('c', 'folder_id');

        $imported = (int) $account->messages()->count();
        $serverTotal = (int) $folders->where('is_selectable', true)->sum('total_count');
        $progress = $serverTotal > 0 ? min(100, (int) floor($imported * 100 / $serverTotal)) : ($imported > 0 ? 100 : 0);

        return [
            'last_synced_at'       => $account->last_synced_at?->toIso8601String(),
            'last_synced_human'    => $account->last_synced_at
                ? $account->last_synced_at->timezone(config('app.timezone'))->format('d/m/Y H:i') . ' (' . $account->last_synced_at->diffForHumans() . ')'
                : null,
            'last_error'           => $account->last_error,
            'imported'             => $imported,
            'server_total'         => $serverTotal,
            'progress'             => $progress,
            'threads'              => (int) $account->threads()->count(),
            'folders'              => $folders->map(fn (EmailFolder $f) => [
                'id'         => $f->id,
                'path'       => $f->path,
                'name'       => $f->displayName(),
                'role'       => $f->role,
                'role_label' => EmailFolder::ROLE_LABELS[$f->role] ?? 'Personalizada',
                'total'      => (int) $f->total_count,
                'unread'     => (int) $f->unread_count,
                'imported'   => (int) ($importedByFolder[$f->id] ?? 0),
                'synced_at'  => $f->synced_at?->timezone(config('app.timezone'))->format('d/m/Y H:i'),
            ])->values()->all(),
        ];
    }

    // ------------------------------------------------------------------
    // Acciones
    // ------------------------------------------------------------------

    public function store(Request $request): RedirectResponse
    {
        if (EmailAccount::query()->exists()) {
            return $this->backToMailPanel($request, 'buzon')
                ->with('error', 'Ya hay un buzón configurado; edítalo en lugar de crear otro.');
        }

        // Contraseña vacía en el alta = usar la guardada del buzón de leads (si existe).
        if (! $request->filled('password') && ($legacy = LegacyInboxSettings::password()) !== null) {
            $request->merge(['password' => $legacy]);
        }

        $data = $this->validated($request, null);
        EmailAccount::create($data);

        return $this->backToMailPanel($request, 'buzon')->with('success', 'Buzón de correo guardado.');
    }

    public function update(Request $request, EmailAccount $account): RedirectResponse
    {
        $data = $this->validated($request, $account);
        if (! filled($data['password'] ?? null)) {
            unset($data['password']);           // vacío = conservar la guardada
        }
        $account->update($data);

        return $this->backToMailPanel($request, 'buzon')->with('success', 'Buzón de correo actualizado.');
    }

    /** "Usar los datos del buzón de leads": crea el buzón desde mail.inbox.* (idempotente). */
    public function importLegacy(Request $request): RedirectResponse
    {
        $result = LegacyInboxSettings::import();
        $flash = $result['status'] === 'created' ? 'success' : 'error';

        return $this->backToMailPanel($request, 'buzon')->with($flash, $result['message']);
    }

    /** Probar conexión con los valores del formulario (sin guardar). */
    public function test(Request $request): JsonResponse
    {
        $data = $this->validateConnection($request);

        $account = $request->filled('account_id') ? EmailAccount::find($request->integer('account_id')) : null;
        if (! filled($data['password'] ?? null)) {
            $data['password'] = $account ? $account->password : LegacyInboxSettings::password();
        }
        if (! filled($data['password'] ?? null)) {
            return response()->json(['ok' => false, 'message' => 'Escribe la contraseña del buzón para probar la conexión.', 'folders' => [], 'smtp_ok' => false, 'smtp_message' => 'Sin probar.'], 422);
        }

        $connector = $this->service(self::CONNECTOR);
        if (! $connector) {
            return response()->json(['ok' => false, 'message' => 'El módulo de sincronización de correo aún no está instalado.', 'folders' => [], 'smtp_ok' => false, 'smtp_message' => 'Sin probar.'], 503);
        }

        try {
            $result = (array) $connector->test($data);
        } catch (\Throwable $e) {
            Log::warning('mail-account test failed', ['error' => $e->getMessage()]);
            $result = ['ok' => false, 'message' => 'No se pudo conectar: ' . $e->getMessage(), 'folders' => [], 'smtp_ok' => false, 'smtp_message' => 'Sin probar.'];
        }

        $folders = collect($result['folders'] ?? [])->map(function ($f) {
            $f = (array) $f;
            $role = $f['role'] ?? 'custom';

            return [
                'path'       => $f['path'] ?? ($f['name'] ?? ''),
                'name'       => $f['name'] ?? ($f['path'] ?? ''),
                'role'       => $role,
                'role_label' => EmailFolder::ROLE_LABELS[$role] ?? 'Personalizada',
            ];
        })->values()->all();

        return response()->json([
            'ok'           => (bool) ($result['ok'] ?? false),
            'message'      => (string) ($result['message'] ?? ''),
            'folders'      => $folders,
            'smtp_ok'      => (bool) ($result['smtp_ok'] ?? false),
            'smtp_message' => (string) ($result['smtp_message'] ?? ''),
        ]);
    }

    /** Sincronizar ahora (hasta 100 correos por carpeta). */
    public function sync(Request $request, EmailAccount $account): JsonResponse
    {
        $service = $this->service(self::SYNC_SERVICE);
        if (! $service) {
            return response()->json(['ok' => false, 'message' => 'El módulo de sincronización de correo aún no está instalado.'], 503);
        }

        @set_time_limit(300);

        try {
            $summary = (array) $service->syncAccount($account, 100);
        } catch (\Throwable $e) {
            Log::error('mail-account sync failed', ['account' => $account->id, 'error' => $e->getMessage()]);
            $account->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 2000)])->save();

            return response()->json([
                'ok'      => false,
                'message' => 'La sincronización falló: ' . $e->getMessage(),
                'status'  => static::statusFor($account->fresh()),
            ], 500);
        }

        $errors = array_values((array) ($summary['errors'] ?? []));
        $msg = sprintf(
            'Sincronización terminada: %d carpeta(s), %d correo(s) nuevo(s), %d actualizado(s)%s.',
            (int) ($summary['folders'] ?? 0),
            (int) ($summary['imported'] ?? 0),
            (int) ($summary['updated'] ?? 0),
            $errors ? ', ' . count($errors) . ' error(es)' : ''
        );

        return response()->json([
            'ok'       => empty($errors),
            'message'  => $msg,
            'summary'  => [
                'folders'  => (int) ($summary['folders'] ?? 0),
                'imported' => (int) ($summary['imported'] ?? 0),
                'updated'  => (int) ($summary['updated'] ?? 0),
                'errors'   => $errors,
            ],
            'status'   => static::statusFor($account->fresh()),
        ]);
    }

    /** Estado (JSON) para refrescar la tarjeta sin recargar. */
    public function status(EmailAccount $account): JsonResponse
    {
        return response()->json(static::statusFor($account));
    }

    // ------------------------------------------------------------------
    // Validación
    // ------------------------------------------------------------------

    protected function attributeNames(): array
    {
        return [
            'name'                => 'nombre del buzón',
            'email'               => 'correo',
            'from_name'           => 'nombre del remitente',
            'username'            => 'usuario',
            'password'            => 'contraseña',
            'imap_host'           => 'servidor IMAP',
            'imap_port'           => 'puerto IMAP',
            'imap_encryption'     => 'cifrado IMAP',
            'smtp_host'           => 'servidor SMTP',
            'smtp_port'           => 'puerto SMTP',
            'smtp_encryption'     => 'cifrado SMTP',
            'signature_html'      => 'firma',
            'default_assignee_id' => 'responsable por defecto',
            'intake_mode'         => 'modo de recepción',
            'import_days'         => 'historial a importar',
            'sync_enabled'        => 'sincronización activa',
        ];
    }

    protected function messages(): array
    {
        return [
            'required'     => 'El campo :attribute es obligatorio.',
            'email'        => 'El :attribute no es un correo válido.',
            'unique'       => 'Ya existe un buzón con ese :attribute.',
            'integer'      => 'El :attribute debe ser un número.',
            'between'      => 'El :attribute debe estar entre :min y :max.',
            'max'          => 'El :attribute no debe tener más de :max caracteres.',
            'in'           => 'El valor de :attribute no es válido.',
            'exists'       => 'El :attribute seleccionado no existe.',
            'boolean'      => 'El valor de :attribute no es válido.',
        ];
    }

    protected function connectionRules(bool $passwordRequired): array
    {
        $enc = Rule::in(array_keys(self::ENCRYPTIONS));

        return [
            'email'           => ['required', 'email', 'max:190'],
            'username'        => ['required', 'string', 'max:190'],
            'password'        => [$passwordRequired ? 'required' : 'nullable', 'string', 'max:255'],
            'imap_host'       => ['required', 'string', 'max:190'],
            'imap_port'       => ['required', 'integer', 'between:1,65535'],
            'imap_encryption' => ['required', $enc],
            'smtp_host'       => ['required', 'string', 'max:190'],
            'smtp_port'       => ['required', 'integer', 'between:1,65535'],
            'smtp_encryption' => ['required', $enc],
        ];
    }

    protected function validateConnection(Request $request): array
    {
        $data = $request->validate(array_merge($this->connectionRules(false), [
            'from_name' => ['nullable', 'string', 'max:120'],
        ]), $this->messages(), $this->attributeNames());

        $data['imap_port'] = (int) $data['imap_port'];
        $data['smtp_port'] = (int) $data['smtp_port'];

        return $data;
    }

    protected function validated(Request $request, ?EmailAccount $account): array
    {
        $rules = array_merge($this->connectionRules($account === null), [
            'name'                => ['required', 'string', 'max:120'],
            'from_name'           => ['nullable', 'string', 'max:120'],
            'signature_html'      => ['nullable', 'string', 'max:20000'],
            'default_assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'intake_mode'         => ['required', Rule::in(['n8n', 'system'])],
            'import_days'         => ['nullable', Rule::in(array_keys(self::IMPORT_DAYS))],
            'sync_enabled'        => ['nullable', 'boolean'],
        ]);
        $rules['email'][] = Rule::unique('email_accounts', 'email')->ignore($account?->id);

        $data = $request->validate($rules, $this->messages(), $this->attributeNames());

        $days = $data['import_days'] ?? 'all';
        $data['import_days'] = ($days === null || $days === 'all') ? null : (int) $days;
        $data['sync_enabled'] = $request->boolean('sync_enabled');
        $data['imap_port'] = (int) $data['imap_port'];
        $data['smtp_port'] = (int) $data['smtp_port'];
        $data['signature_html'] = filled($data['signature_html'] ?? null) ? $data['signature_html'] : null;

        return $data;
    }

    /** Resuelve un servicio de CORE por el contenedor (null si aún no existe). */
    protected function service(string $class): ?object
    {
        if (! app()->bound($class) && ! class_exists($class)) {
            return null;
        }

        try {
            return app($class);
        } catch (\Throwable $e) {
            Log::warning('mail service unavailable', ['class' => $class, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
