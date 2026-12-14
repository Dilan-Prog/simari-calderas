<?php

namespace App\Http\Controllers\Backend\FunnelV2;

use App\Http\Controllers\Controller;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappAccount;
use App\Services\LeadMailService;
use App\Support\SapFunnelUi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Embudo de Venta · Configuración — vista SAP (v2), Embudo-configuracion.dc.html.
 *
 * Mismas claves y servicios que la configuración clásica (FunnelSettingsController), para que las dos pantallas
 * queden siempre en sincronía:
 *  - WhatsApp para atender: Setting funnel.whatsapp_account_id (solo cuentas activas).
 *  - Correo para responder: mail.inbox.from_address / from_name / username / password (cifrada) y LeadMailService.
 *  - Pipeline y etapas: solo lectura, el embudo de WhatsApp predeterminado (el mismo que abre FunnelBoard).
 *  - Roles y visibilidad: solo lectura, roles con sales-funnel ver / editar.
 *  - «Tiempos de respuesta y Requieren atención»: se guarda en funnel.sla.* y lo usa el tablero v2 (48 h por omisión).
 * Contrato: side-session-notes/contratos-audiencias-config-embudo-sap.md (CFG).
 */
class SettingsController extends Controller
{
    public const SLA_UNANSWERED = 'funnel.sla.unanswered_hours';
    public const SLA_RED = 'funnel.sla.red_hours';
    public const SLA_RULES = 'funnel.sla.rules';
    /** Aprobado 13 dic 2026: un solo umbral de 48 h para «Sin responder» y para el rojo. */
    public const DEFAULT_HOURS = 48;
    public const LAST_SAVED = 'funnel.settings.last_saved';
    public const LAST_TEST = 'funnel.settings.last_mail_test';

    /** Reglas de «Requieren atención» (clave => [nombre, detalle]); por omisión cuentan las dos de hoy. */
    public const RULES = [
        'sinresp' => ['Sin responder', 'pasó el tiempo de arriba sin contestar'],
        'vencidas' => ['Tareas vencidas', 'del lead o del negocio'],
        'ventana' => ['Ventana de 24 h por cerrar', 'API: quedan menos de 2 h'],
        'sin_responsable' => ['Sin responsable', 'lead o chat sin asignar'],
    ];
    public const DEFAULT_RULES = ['sinresp', 'vencidas'];

    public function edit(Request $request, LeadMailService $mail)
    {
        $user = $request->user();
        $can = fn (string $m, string $a = 'view') => $user && $user->hasPermission($m, $a);

        $accounts = WhatsappAccount::active()->orderBy('name')->get();
        $savedAccountId = (int) Setting::get('funnel.whatsapp_account_id');
        $savedAccount = $accounts->firstWhere('id', $savedAccountId);
        if (! $savedAccount) {
            $savedAccountId = 0; // la guardada ya no está activa: el embudo usa la primera activa.
        }

        $sender = $mail->sender();
        $domain = Str::after((string) config('mail.from.address'), '@');
        $pipeline = Pipeline::query()->whatsapp()->orderBy('name')->get();
        $pipeline = $pipeline->firstWhere('is_default', true) ?? $pipeline->first();

        $state = [
            'wa' => $savedAccountId,
            'from' => (string) Setting::get('mail.inbox.from_address'),
            'name' => (string) Setting::get('mail.inbox.from_name'),
            'user' => (string) Setting::get('mail.inbox.username'),
            'slaH' => (string) $this->slaHours(),
            'slaRed' => (string) $this->redHours(),
            'rules' => $this->rules(),
        ];

        $boardUrl = SapFunnelUi::enabled($user) ? route('admin.funnel-v2.index') : route('admin.whatsapp-funnel.index');
        $links = [
            'board' => $boardUrl,
            'waAccounts' => $can('whatsapp') && Route::has('admin.whatsapp-accounts.index') ? route('admin.whatsapp-accounts.index') : null,
            'mailAccounts' => $can('settings') && Route::has('admin.integrations.index') ? route('admin.integrations.index') : null,
            'roles' => $can('roles') && Route::has('admin.roles.index') ? route('admin.roles.index') : null,
            'pipelines' => $can('pipeline') && Route::has('admin.pipelines.index') ? route('admin.pipelines.index') : null,
            'classic' => route('admin.whatsapp-funnel.settings'),
        ];

        $config = [
            'state' => $state,
            'hasPass' => filled(Setting::get('mail.inbox.password')),
            'defaultFrom' => (string) config('mail.from.address'),
            'suggestion' => $domain !== '' ? 'administracion@' . $domain : null,
            'accounts' => $accounts->map(fn (WhatsappAccount $a) => [
                'id' => $a->id, 'name' => $a->name, 'type' => $a->isQr() ? 'qr' : 'api', 'send' => $a->canSend(),
            ])->values()->all(),
            'rules' => array_keys(self::RULES),
            'urls' => [
                'update' => route('admin.funnel-v2.settings.update'),
                'testMail' => route('admin.funnel-v2.settings.test-mail'),
                'board' => $boardUrl,
            ],
            'savedAt' => $this->lastSaved(),
        ];

        return view('admin.funnel-v2.settings.edit', [
            'config' => $config,
            'state' => $state,
            'accounts' => $accounts,
            'savedAccount' => $savedAccount,
            'sender' => $sender,
            'usesDefault' => (bool) $sender['uses_default'],
            'hasPass' => $config['hasPass'],
            'suggestion' => $config['suggestion'],
            'smtpProblem' => $mail->smtpProblem(),
            'lastTest' => $this->lastTest(),
            'pipeline' => $pipeline,
            'stages' => $this->stages($pipeline),
            'perms' => $this->permissionRows(),
            'agents' => $this->agents(),
            'rules' => self::RULES,
            'links' => $links,
            'savedAt' => $config['savedAt'],
            'okBanner' => session('funnel_settings_ok'),
        ]);
    }

    /** Guardar (mismas reglas que FunnelSettingsController@update) + los tiempos de «Requieren atención». */
    public function update(Request $request)
    {
        $data = $request->validate([
            'whatsapp_account_id' => ['nullable', 'integer', 'exists:whatsapp_accounts,id'],
            'mail_from_address' => ['nullable', 'email', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:255'],
            'mail_username' => ['nullable', 'string', 'max:190'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'clear_mailbox' => ['nullable', 'boolean'],
            'sla_unanswered_hours' => ['sometimes', 'required', 'integer', 'min:1', 'max:168'],
            'sla_red_hours' => ['sometimes', 'required', 'integer', 'min:1', 'max:168', 'gte:sla_unanswered_hours'],
            'sla_rules' => ['sometimes', 'array', 'min:1'],
            'sla_rules.*' => ['string', 'in:' . implode(',', array_keys(self::RULES))],
        ], [
            'mail_from_address.email' => 'Escribe un correo válido.',
            'sla_unanswered_hours.*' => 'Usa un número entero de horas entre 1 y 168.',
            'sla_red_hours.gte' => 'Debe ser igual o mayor que «Sin responder».',
            'sla_red_hours.*' => 'Usa un número entero de horas entre 1 y 168.',
            'sla_rules.min' => 'Elige al menos una regla; si no, el indicador siempre marcará 0.',
            'sla_rules.required' => 'Elige al menos una regla; si no, el indicador siempre marcará 0.',
        ]);

        // WhatsApp: solo una cuenta activa puede quedar como preferida.
        $accountId = $data['whatsapp_account_id'] ?? null;
        if ($accountId && ! WhatsappAccount::active()->whereKey($accountId)->exists()) {
            throw ValidationException::withMessages(['whatsapp_account_id' => 'Esa cuenta de WhatsApp está inactiva.']);
        }

        // Correo: se valida todo antes de escribir nada.
        $clear = $request->boolean('clear_mailbox');
        $address = trim((string) ($data['mail_from_address'] ?? ''));
        if (! $clear && $address !== '' && ! filled(Setting::get('mail.inbox.password')) && ! filled($data['mail_password'] ?? null)) {
            throw ValidationException::withMessages(['mail_password' => 'Captura la contraseña del buzón (la que se usa para entrar a ese correo).']);
        }

        $this->save('funnel.whatsapp_account_id', $accountId ? (string) $accountId : null);

        $message = 'Configuración del embudo guardada.';
        if ($clear) {
            foreach (['from_address', 'from_name', 'username', 'password'] as $k) {
                $this->save('mail.inbox.' . $k, null);
            }
            $message = 'Listo: las respuestas volverán a salir del remitente general del sistema.';
        } elseif ($address !== '') {
            $this->save('mail.inbox.from_address', $address);
            $this->save('mail.inbox.from_name', $data['mail_from_name'] ?? null);
            $this->save('mail.inbox.username', trim((string) ($data['mail_username'] ?? '')) ?: $address);
            if (filled($data['mail_password'] ?? null)) {
                $this->save('mail.inbox.password', Crypt::encryptString($data['mail_password']));
            }
        }

        if (array_key_exists('sla_unanswered_hours', $data)) {
            $this->save(self::SLA_UNANSWERED, (string) (int) $data['sla_unanswered_hours'], 'crm');
        }
        if (array_key_exists('sla_red_hours', $data)) {
            $this->save(self::SLA_RED, (string) (int) $data['sla_red_hours'], 'crm');
        }
        if (array_key_exists('sla_rules', $data)) {
            $rules = array_values(array_intersect(array_keys(self::RULES), (array) $data['sla_rules']));
            $this->save(self::SLA_RULES, json_encode($rules), 'crm');
        }

        $this->save(self::LAST_SAVED, json_encode(['at' => now()->toIso8601String(), 'by' => $request->user()?->id]), 'crm');

        if ($request->expectsJson()) {
            // La pantalla recarga para pintar todo con lo guardado; el aviso verde viaja en la sesión.
            session()->flash('funnel_settings_ok', $message);

            return response()->json(['success' => true, 'message' => $message]);
        }

        return redirect()->route('admin.funnel-v2.settings.edit')->with('funnel_settings_ok', $message);
    }

    /** «Probar el correo»: manda una prueba con el remitente GUARDADO (igual que FunnelSettingsController@testMail). */
    public function testMail(Request $request, LeadMailService $mail): JsonResponse
    {
        $data = $request->validate(['test_to' => ['required', 'email', 'max:190']], [
            'test_to.required' => 'Escribe a qué correo mandar la prueba.',
            'test_to.email' => 'Ese correo no es válido.',
        ]);

        if ($problem = $mail->smtpProblem()) {
            return response()->json(['success' => false, 'message' => $problem], 422);
        }

        $sender = $mail->sender();

        try {
            $mailer = $sender['mailbox'] ? $mail->inboxMailer($sender['mailbox']) : Mail::mailer();
            $mailer->raw(
                'Este es un correo de prueba del Embudo de Venta. Si lo recibes, las respuestas a tus clientes saldrán desde ' . $sender['address'] . '.',
                function ($m) use ($data, $sender) {
                    $m->to($data['test_to'])->subject('Prueba de correo · Embudo de Venta')->from($sender['address'], $sender['name']);
                }
            );
        } catch (\Throwable $e) {
            report($e);
            $msg = 'No se pudo enviar la prueba: ' . Str::limit(trim($e->getMessage()), 200);
            $this->save(self::LAST_TEST, json_encode(['at' => now()->toIso8601String(), 'to' => $data['test_to'], 'from' => $sender['address'], 'ok' => false]), 'crm');

            return response()->json(['success' => false, 'message' => $msg, 'last' => $this->lastTest()], 422);
        }

        $this->save(self::LAST_TEST, json_encode(['at' => now()->toIso8601String(), 'to' => $data['test_to'], 'from' => $sender['address'], 'ok' => true]), 'crm');

        return response()->json([
            'success' => true,
            'message' => 'Prueba enviada a ' . $data['test_to'] . ' desde ' . $sender['address'] . '.',
            'last' => $this->lastTest(),
        ]);
    }

    // ───────────────────────── lecturas ─────────────────────────

    public static function slaHours(): int
    {
        $v = (int) Setting::get(self::SLA_UNANSWERED, self::DEFAULT_HOURS);

        return $v >= 1 && $v <= 168 ? $v : self::DEFAULT_HOURS;
    }

    public static function redHours(): int
    {
        $v = (int) Setting::get(self::SLA_RED, self::DEFAULT_HOURS);

        return $v >= 1 && $v <= 168 ? $v : self::DEFAULT_HOURS;
    }

    /** @return array<string, bool> */
    public static function rules(): array
    {
        $raw = Setting::get(self::SLA_RULES);
        $on = is_string($raw) && $raw !== '' ? (array) json_decode($raw, true) : self::DEFAULT_RULES;

        return collect(array_keys(self::RULES))->mapWithKeys(fn ($k) => [$k => in_array($k, $on, true)])->all();
    }

    /** «hoy 16:40 por Mariana R.» del último guardado desde esta pantalla, o null. */
    private function lastSaved(): ?string
    {
        $raw = json_decode((string) Setting::get(self::LAST_SAVED), true);
        if (! is_array($raw) || empty($raw['at'])) {
            return null;
        }
        $who = ! empty($raw['by']) ? User::find($raw['by']) : null;

        return $this->when(Carbon::parse($raw['at'])) . ($who ? ' por ' . $this->shortName($who) : '');
    }

    /** @return array{t: string, ok: bool}|null */
    private function lastTest(): ?array
    {
        $raw = json_decode((string) Setting::get(self::LAST_TEST), true);
        if (! is_array($raw) || empty($raw['at'])) {
            return null;
        }
        $ok = (bool) ($raw['ok'] ?? false);

        return [
            'ok' => $ok,
            't' => 'Última prueba: ' . ($ok ? 'enviada ' : 'falló ') . $this->when(Carbon::parse($raw['at'])) . ' a ' . ($raw['to'] ?? '—') . ' desde ' . ($raw['from'] ?? '—'),
        ];
    }

    private function when(Carbon $at): string
    {
        $at = $at->copy()->setTimezone(config('app.timezone'));
        if ($at->isToday()) {
            return 'hoy ' . $at->format('H:i');
        }
        if ($at->isYesterday()) {
            return 'ayer ' . $at->format('H:i');
        }

        return $at->format('d/m/Y H:i');
    }

    private function shortName(User $u): string
    {
        $first = trim((string) $u->first_name);
        $last = trim((string) $u->last_name);

        return trim($first . ($last !== '' ? ' ' . mb_substr($last, 0, 1) . '.' : '')) ?: (string) $u->email;
    }

    /** Etapas del embudo predeterminado, con el color de columna del tablero (BoardPresenter). */
    private function stages(?Pipeline $pipeline): Collection
    {
        if (! $pipeline) {
            return collect();
        }
        $i = 0;

        return PipelineStage::where('pipeline_id', $pipeline->id)->orderBy('order')->get()->map(function (PipelineStage $s) use (&$i) {
            $won = (bool) $s->is_won;
            $lost = (bool) $s->is_lost;

            return [
                'n' => $s->name,
                'p' => $s->probability !== null ? (int) $s->probability . '%' : '—',
                't' => $won ? 'Ganada (cierra)' : ($lost ? 'Perdida (cierra)' : 'Abierta'),
                'ac' => $won ? BoardPresenter::WON : ($lost ? BoardPresenter::LOST : BoardPresenter::PALETTE[$i++ % count(BoardPresenter::PALETTE)]),
            ];
        });
    }

    /** Roles que hoy tienen cada permiso del embudo (el administrador siempre los tiene). */
    private function permissionRows(): array
    {
        $roles = Role::with('permissions:id,module,action')->orderBy('name_role')->get();
        $names = function (string $module, string $action) use ($roles): string {
            $list = $roles->filter(fn (Role $r) => $r->isAdmin()
                || $r->permissions->contains(fn ($p) => $p->module === $module && $p->action === $action))
                ->map(fn (Role $r) => $r->name_role_es ?: $r->name_role)->unique()->values();

            return $list->isEmpty() ? '—' : $list->implode(', ');
        };

        return [
            ['n' => 'Embudo de Venta › Ver', 'd' => 'Abre el tablero, las conversaciones y la ficha del lead.', 'r' => $names('sales-funnel', 'view')],
            ['n' => 'Embudo de Venta › Editar', 'd' => 'Abre esta configuración y la muestra en el menú, debajo del embudo.', 'r' => $names('sales-funnel', 'edit')],
            ['n' => 'Embudo de Venta (vista SAP) › Ver', 'd' => 'Abre la vista nueva del tablero y de esta configuración.', 'r' => $names('sales-funnel-v2', 'view')],
        ];
    }

    /** Agentes con acceso al tablero (para la tabla «Qué canales ve cada agente», propuesta: solo lectura). */
    private function agents(): Collection
    {
        $roleIds = Role::with('permissions:id,module,action')->get()
            ->filter(fn (Role $r) => $r->isAdmin() || $r->permissions->contains(fn ($p) => $p->module === 'sales-funnel' && $p->action === 'view'))
            ->pluck('id');
        $palette = [['#ffedd5', '#c2410c'], ['#e8effd', '#1d4ed8'], ['#e6f4ea', '#15803d'], ['#f1ebfd', '#6d28d9']];

        return User::whereIn('role_id', $roleIds)->where('status', 'active')->orderBy('first_name')->limit(30)->get()
            ->values()->map(function (User $u, int $i) use ($palette) {
                $ini = mb_strtoupper(mb_substr(trim((string) $u->first_name), 0, 1) . mb_substr(trim((string) $u->last_name), 0, 1)) ?: '·';

                return ['n' => $this->shortName($u), 'ini' => $ini, 'bg' => $palette[$i % 4][0], 'fg' => $palette[$i % 4][1]];
            });
    }

    private function save(string $key, ?string $value, string $group = 'integraciones'): void
    {
        Setting::updateOrCreate(['key' => $key], [
            'value' => $value,
            'type' => 'string',
            'group_name' => $group,
            'is_public' => false,
            'updated_by_user_id' => auth()->id(),
        ]);
        // Limpia la memoización estática de Setting::get() (mismo valor, misma fila).
        Setting::set($key, $value, auth()->id());
    }
}
