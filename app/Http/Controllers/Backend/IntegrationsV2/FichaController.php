<?php

namespace App\Http\Controllers\Backend\IntegrationsV2;

use App\Http\Controllers\Backend\IntegrationController;
use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use App\Models\Setting;
use App\Models\Webhook;
use App\Models\WhatsappAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Integraciones v2 — Ficha (Ecommerce-integrations.dc.html). Mercado Pago y Correo SMTP se editan aquí; las demás
 * muestran su estado y se administran en su panel de la pantalla clásica. Escribe las mismas claves de `settings`
 * que IntegrationController, así que las dos pantallas siempre ven lo mismo.
 */
class FichaController extends Controller
{
    private const HISTORY = ['Historial', 'history'];

    private const SMTP_FIELDS = [
        'mail_host' => 'mail.host', 'mail_port' => 'mail.port', 'mail_encryption' => 'mail.encryption', 'mail_username' => 'mail.username',
        'mail_from_address' => 'mail.from_address', 'mail_from_name' => 'mail.from_name', 'mail_signature' => 'mail.signature',
        'mail_inbox_from_address' => 'mail.inbox.from_address', 'mail_inbox_from_name' => 'mail.inbox.from_name', 'mail_inbox_username' => 'mail.inbox.username',
    ];

    private const SMTP_SECRETS = ['mail_password' => 'mail.password', 'mail_inbox_password' => 'mail.inbox.password'];

    public function show(Request $request, string $slug)
    {
        return $this->page($slug, 'ver', $request);
    }

    public function edit(Request $request, string $slug)
    {
        if (! in_array($slug, IntegrationsCatalog::EDITABLE, true)) {
            return redirect()->to(IntegrationsCatalog::classicUrl($slug));
        }

        return $this->page($slug, 'editar', $request);
    }

    private function page(string $slug, string $mode, Request $request)
    {
        $tabs = match ($slug) {
            'mercadopago' => ['resumen' => ['Resumen', 'info'], 'tarjeta' => ['Tarjeta', 'card'], 'checkout-pro' => ['Checkout Pro', 'link'], 'webhook' => ['Webhook', 'globe']],
            'correo-smtp' => ['config' => ['Configuración', 'sliders']],
            'correo-imap' => ['config' => ['Buzón', 'mail']],
            'whatsapp-api', 'whatsapp-qr' => ['config' => ['Cuentas', 'mail']],
            'webhooks' => ['config' => ['Webhooks', 'link']],
            default => ['config' => ['Clientes de API', 'link']],
        } + ['historial' => self::HISTORY];
        $tab = (string) $request->query('tab', '');
        [$est, $detail] = IntegrationsCatalog::state($slug);

        $data = match ($slug) {
            'mercadopago' => $this->mercadoPagoData(),
            'correo-smtp' => ['smtp' => array_map(fn ($k) => (string) Setting::get($k), self::SMTP_FIELDS),
                'smtpHints' => array_map(fn ($k) => IntegrationsCatalog::hint(IntegrationsCatalog::secret($k)), self::SMTP_SECRETS)],
            'correo-imap' => ['mailbox' => $m = IntegrationsCatalog::mailbox(), 'mailboxStatus' => $m ? IntegrationsCatalog::mailboxStatus($m) : null],
            default => ['table' => $this->table($slug)],
        };

        return view('admin.integrations-v2.ficha.show', $data + [
            'slug' => $slug, 'item' => IntegrationsCatalog::ITEMS[$slug], 'mode' => $mode, 'tabs' => $tabs,
            'activeTab' => isset($tabs[$tab]) ? $tab : array_key_first($tabs),
            'status' => IntegrationsCatalog::STATUS[$est], 'detail' => $detail,
            'historyItems' => IntegrationsCatalog::history($slug),
            'editable' => in_array($slug, IntegrationsCatalog::EDITABLE, true),
            'canEdit' => (bool) auth()->user()?->hasPermission('settings', 'edit'),
            'classicUrl' => IntegrationsCatalog::classicUrl($slug),
        ]);
    }

    private function mercadoPagoData(): array
    {
        $mp = IntegrationsCatalog::mp();
        $hooks = IntegrationsCatalog::mpWebhookState($mp);
        $method = IntegrationsCatalog::mpMethodActive();
        $pending = [];
        foreach ($mp as $role => $r) {
            if (! $r['ready']) {
                $pending[] = [$r['name'] . ': falta ' . implode(' y ', $r['missing']), 'No se ofrece en la tienda', 'warn'];
            }
        }
        foreach ($hooks as $role => $h) {
            if ($h[1] !== 'ok' && $mp[$role]['ready']) {
                $pending[] = [$mp[$role]['name'] . ': falta la firma del webhook', $h[0], $h[1]];
            }
        }
        if (! $method) {
            $pending[] = ['Falta activar Mercado Pago en Métodos de Pago', 'Sin un método activo para la tienda en línea no se muestra', 'warn'];
        }

        // De las secretas solo sale la pista; el valor no llega a la vista.
        $apps = [];
        foreach ($mp as $role => $r) {
            $apps[$role] = collect($r)->except(['sets', 'token', 'webhook_secret'])->all() + [
                'webhook' => $hooks[$role], 'webhook_hint' => IntegrationsCatalog::hint($r['webhook_secret']),
                'visible' => $r['ready'] && $method,
                'sets' => array_map(fn ($s) => ['public_key' => $s['public_key'], 'token_hint' => IntegrationsCatalog::hint($s['access_token'])], $r['sets']),
            ];
        }

        return ['apps' => $apps, 'pending' => $pending, 'webhookUrl' => route('webhooks.mercadopago')];
    }

    // ── Guardar ───────────────────────────────────────────────────────────────

    public function update(Request $request, string $slug): JsonResponse
    {
        abort_unless(in_array($slug, IntegrationsCatalog::EDITABLE, true), 404);
        $changed = $slug === 'mercadopago' ? $this->saveMercadoPago($request) : $this->saveSmtp($request);
        if ($changed) {
            IntegrationsCatalog::log($slug, 'Cambió ' . implode(', ', $changed));
        }

        return response()->json(['ok' => true, 'changed' => count($changed), 'url' => route('admin.integrations-v2.show', $slug),
            'message' => $changed ? 'Se guardó ' . IntegrationsCatalog::ITEMS[$slug][1] : 'No había cambios por guardar']);
    }

    /** @return list<string> qué cambió, sin valores */
    private function saveMercadoPago(Request $request): array
    {
        $rules = [];
        foreach (array_keys(IntegrationsCatalog::MP_ROLES) as $role) {
            $rules += [$role => ['required', 'array'], "{$role}.mode" => ['required', Rule::in(['sandbox', 'live'])]];
            foreach (['sandbox_public_key', 'sandbox_access_token', 'live_public_key', 'live_access_token', 'webhook_secret'] as $f) {
                $rules["{$role}.{$f}"] = ['nullable', 'string', 'max:255'];
            }
        }
        $data = $request->validate($rules, ['*.mode.*' => 'Elige Pruebas o Producción.', 'max' => 'Máximo 255 caracteres.']);

        $labels = ['mode' => 'modo', 'sandbox_public_key' => 'Public Key de prueba', 'live_public_key' => 'Public Key de producción',
            'sandbox_access_token' => 'Access Token de prueba', 'live_access_token' => 'Access Token de producción', 'webhook_secret' => 'firma del webhook'];
        $writes = $changed = $errors = [];
        foreach (IntegrationsCatalog::MP_ROLES as $role => [$name]) {
            $now = IntegrationsCatalog::mpRole($role);
            $in = array_map(fn ($v) => trim((string) $v), $data[$role]);
            $mode = $in['mode'];
            $touched = [];
            if ($mode !== $now['mode']) {
                $touched['mode'] = $mode;
            }
            foreach (['sandbox', 'live'] as $m) {
                if (($in["{$m}_public_key"] ?? '') !== $now['sets'][$m]['public_key']) {
                    $touched["{$m}_public_key"] = $in["{$m}_public_key"] ?? '';
                }
            }
            foreach (['sandbox_access_token', 'live_access_token', 'webhook_secret'] as $f) { // vacío = conservar
                if (($in[$f] ?? '') !== '') {
                    $touched[$f] = $in[$f];
                }
            }
            if (! $touched) {
                continue; // no se tocó: que esté incompleta no impide guardar la otra
            }

            $pk = ($in["{$mode}_public_key"] ?? '') ?: IntegrationsCatalog::mpEnv($role, 'public_key');
            $tk = ($in["{$mode}_access_token"] ?? '') ?: $now['sets'][$mode]['access_token'] ?: IntegrationsCatalog::mpEnv($role, 'access_token');
            if ($role === 'api' && filled($tk) && blank($pk)) {
                $errors["{$role}.{$mode}_public_key"] = "{$name}: falta la Public Key; sin ella la tienda no muestra el pago con tarjeta.";
            } elseif (blank($tk) && (filled($pk) || $mode === 'live')) {
                $errors["{$role}.{$mode}_access_token"] = "{$name}: falta el Access Token " . ($mode === 'live' ? 'de producción' : 'de prueba') . '; sin él no se puede cobrar.';
            }
            foreach (['live_public_key', 'live_access_token'] as $f) {
                if (str_starts_with($touched[$f] ?? '', 'TEST-')) {
                    $errors["{$role}.{$f}"] = "{$name}: esta clave es de prueba (empieza con TEST-); va en «Claves de prueba».";
                }
            }

            foreach ($touched as $f => $value) {
                $secret = in_array($f, ['sandbox_access_token', 'live_access_token', 'webhook_secret'], true);
                $writes["mercadopago.{$role}.{$f}"] = $secret ? Crypt::encryptString($value) : ($value !== '' ? $value : null);
                $changed[] = $labels[$f] . ' de ' . $name . ($f === 'mode' ? ' a ' . ($value === 'live' ? 'Producción' : 'Pruebas') : '');
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        foreach ($writes as $key => $value) {
            $this->put($key, $value);
        }

        return $changed;
    }

    /** @return list<string> */
    private function saveSmtp(Request $request): array
    {
        $data = $request->validate([
            'mail_host' => ['required', 'string', 'max:255'],
            'mail_port' => ['required', 'integer', 'between:1,65535'],
            'mail_encryption' => ['required', Rule::in(['ssl', 'tls', 'none'])],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_from_address' => ['required', 'email', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:255'],
            'mail_signature' => ['nullable', 'string', 'max:1000'],
            'mail_inbox_from_address' => ['nullable', 'email', 'max:255'],
            'mail_inbox_from_name' => ['nullable', 'string', 'max:255'],
            'mail_inbox_username' => ['nullable', 'string', 'max:190'],
            'mail_inbox_password' => ['nullable', 'string', 'max:255'],
        ], [
            'mail_host.required' => 'Escribe el servidor SMTP.',
            'mail_port.*' => 'El puerto debe ser un número de 1 a 65535.',
            'mail_encryption.*' => 'Elige el cifrado.',
            'mail_from_address.*' => 'Escribe un correo remitente válido.',
            'mail_inbox_from_address.*' => 'Escribe un correo válido.',
            'max' => 'El texto es demasiado largo.',
        ]);
        $labels = ['mail_host' => 'servidor', 'mail_port' => 'puerto', 'mail_encryption' => 'cifrado', 'mail_username' => 'usuario',
            'mail_from_address' => 'correo remitente', 'mail_from_name' => 'nombre del remitente', 'mail_signature' => 'firma',
            'mail_inbox_from_address' => 'remitente de la bandeja', 'mail_inbox_from_name' => 'nombre de la bandeja', 'mail_inbox_username' => 'usuario de la bandeja',
            'mail_password' => 'contraseña', 'mail_inbox_password' => 'contraseña de la bandeja'];
        $changed = [];
        foreach (self::SMTP_FIELDS as $f => $key) {
            if ((string) ($data[$f] ?? '') !== (string) Setting::get($key)) {
                $this->put($key, filled($data[$f] ?? null) ? $data[$f] : null, $f === 'mail_port' ? 'integer' : 'string');
                $changed[] = $labels[$f];
            }
        }
        foreach (self::SMTP_SECRETS as $f => $key) {
            if (filled($data[$f] ?? null)) {
                $this->put($key, Crypt::encryptString($data[$f]));
                $changed[] = $labels[$f];
            }
        }

        return $changed;
    }

    /** Quitar claves guardadas de Mercado Pago (la clásica no podía: vacío = conservar). */
    public function clearKeys(Request $request): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(array_keys(IntegrationsCatalog::MP_ROLES))],
            'which' => ['required', Rule::in(['sandbox', 'live', 'webhook'])],
        ]);
        $keys = $data['which'] === 'webhook' ? ['webhook_secret'] : [$data['which'] . '_public_key', $data['which'] . '_access_token'];
        foreach ($keys as $k) {
            $this->put("mercadopago.{$data['role']}.{$k}", null);
        }
        $what = ['sandbox' => 'las claves de prueba', 'live' => 'las claves de producción', 'webhook' => 'la firma del webhook'][$data['which']]
            . ' de ' . IntegrationsCatalog::MP_ROLES[$data['role']][0];
        IntegrationsCatalog::log('mercadopago', 'Quitó ' . $what);

        return response()->json(['ok' => true, 'message' => 'Se quitaron ' . $what]);
    }

    private function put(string $key, $value, string $type = 'string'): void
    {
        Setting::updateOrCreate(['key' => $key], ['value' => $value, 'type' => $type, 'group_name' => 'integraciones',
            'is_public' => false, 'updated_by_user_id' => auth()->id()]);
    }

    // ── Probar ────────────────────────────────────────────────────────────────

    /** Prueba lo guardado, sin cobrar ni enviar nada. */
    public function test(Request $request, string $slug): JsonResponse
    {
        if ($slug === 'mercadopago') {
            $role = $request->validate(['role' => ['required', Rule::in(array_keys(IntegrationsCatalog::MP_ROLES))]])['role'];

            return $this->testMercadoPago($role);
        }
        abort_unless($slug === 'correo-smtp', 404);
        try {
            config(['mail.mailers.smtp.timeout' => 10]);
            Mail::purge('smtp');
            $transport = Mail::mailer('smtp')->getSymfonyTransport();
            $transport->start();
            $transport->stop();
        } catch (\Throwable $e) {
            Log::warning('integrations smtp test failed', ['error' => $e->getMessage()]);

            return $this->result(false, 'No se pudo entrar al servidor de correo: revisa servidor, puerto, cifrado, usuario y contraseña.');
        }

        return $this->result(true, 'Conexión correcta: el servidor aceptó el usuario y la contraseña.');
    }

    private function testMercadoPago(string $role): JsonResponse
    {
        $app = IntegrationsCatalog::mpRole($role);
        if (blank($app['token'])) {
            return $this->result(false, $app['name'] . ': no se puede probar, falta el Access Token.');
        }
        try {
            $res = Http::withToken($app['token'])->acceptJson()->timeout(10)->get('https://api.mercadopago.com/users/me');
        } catch (\Throwable) {
            return $this->result(false, 'No hubo respuesta de Mercado Pago. Intenta de nuevo en un momento.');
        }
        if (in_array($res->status(), [400, 401, 403], true)) {
            return $this->result(false, $app['name'] . ': Mercado Pago rechazó el Access Token de ' . mb_strtolower($app['mode_label']) . '.');
        }
        if (! $res->successful()) {
            return $this->result(false, 'Mercado Pago respondió con un error (' . $res->status() . '). Intenta de nuevo en un momento.');
        }
        if ($res->json('site_id') && $res->json('site_id') !== 'MLM') {
            return $this->result(false, $app['name'] . ': el Access Token es válido, pero la cuenta no es de México.');
        }
        $msg = $app['name'] . ': Mercado Pago aceptó el Access Token (' . mb_strtolower($app['mode_label']) . ').';

        return $app['missing']
            ? $this->result(false, $msg . ' Falta la Public Key.')
            : $this->result(true, $msg . ($role === 'api' ? ' La Public Key se comprueba al pagar.' : ''));
    }

    public function sendMail(Request $request): JsonResponse
    {
        $to = $request->validate(['test_email' => ['required', 'email']], ['test_email.*' => 'Escribe un correo válido.'])['test_email'];
        try {
            app(IntegrationController::class)->deliverTestMail($to);
        } catch (\Throwable $e) {
            Log::warning('integrations test mail failed', ['error' => $e->getMessage()]);

            return $this->result(false, 'No se pudo enviar el correo de prueba. Usa «Probar conexión» para revisar los datos.');
        }

        return $this->result(true, 'Correo de prueba enviado a ' . $to . '. Revisa la bandeja y el spam.');
    }

    private function result(bool $ok, string $message): JsonResponse
    {
        return response()->json(['ok' => $ok, 'message' => $message]);
    }

    // ── Tablas de solo lectura ────────────────────────────────────────────────

    private function table(string $slug): array
    {
        $chip = fn (bool $on, string $a, string $b) => ['v' => $on ? $a : $b, 'chip' => $on ? 'ok' : 'neu'];
        [$title, $columns, $rows] = match ($slug) {
            'whatsapp-api' => ['Cuentas de WhatsApp API', ['NOMBRE', 'NÚMERO', 'ESTADO'],
                WhatsappAccount::meta()->latest()->get()->map(fn ($a) => [['v' => $a->name, 'bold' => true], $a->phone_number ?: '—', $chip((bool) $a->is_active, 'Activa', 'Inactiva')])],
            'whatsapp-qr' => ['Números conectados con QR', ['NOMBRE', 'NÚMERO', 'SESIÓN', 'ESTADO'],
                WhatsappAccount::qr()->latest()->get()->map(fn ($a) => [['v' => $a->name, 'bold' => true], $a->phone_number ?: '—', $chip($a->isQrConnected(), 'Conectado', 'Desconectado'), $chip((bool) $a->is_active, 'Activo', 'Inactivo')])],
            // De la URL solo el servidor: la ruta de un webhook suele llevar su propia clave.
            'webhooks' => ['Webhooks registrados', ['NOMBRE', 'SERVIDOR', 'MÉTODO', 'CREDENCIAL'],
                Webhook::with('credential')->orderBy('name')->get()->map(fn ($w) => [['v' => $w->name, 'bold' => true], parse_url($w->url, PHP_URL_HOST) ?: '—', $w->method, $w->credential?->name ?: '—'])],
            default => ['Clientes de API', ['NOMBRE', 'TOKENS', 'ESTADO'],
                ApiClient::withCount('tokens')->latest()->get()->map(fn ($c) => [['v' => $c->name, 'bold' => true], (string) $c->tokens_count, $chip((bool) $c->is_active, 'Activo', 'Inactivo')])],
        };

        return ['id' => $slug, 'title' => $title, 'meta' => $rows->count() . ' en total', 'footTotals' => false,
            'columns' => array_map(fn ($c) => ['label' => $c], $columns),
            'rows' => $rows->map(fn ($cells) => ['cells' => $cells, 'url' => null])->all(),
            'action' => ['label' => 'Administrar', 'url' => IntegrationsCatalog::classicUrl($slug)]];
    }
}
