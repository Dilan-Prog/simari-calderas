<?php

namespace App\Services\Mobile\Forms\Adapters\Sistema;

use App\Http\Controllers\Backend\IntegrationController;
use App\Http\Controllers\Backend\SettingController;
use App\Models\Setting;
use App\Services\Mobile\Forms\Adapters\Sistema\Records\SettingsForm;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Configuración del sitio e integraciones (solo administradores). Cada
 * «registro» es un formulario fijo (Records\SettingsForm):
 *
 *  1 sitio       → SettingController::update (claves de negocio y catálogo; las
 *                  mismas validaciones y descartes del panel)
 *  2 smtp        → IntegrationController::update (+ acción test_mail)
 *  3 mercadopago → IntegrationController::updateMercadoPago
 *
 * Los secretos (contraseñas SMTP, access tokens y webhook secret de Mercado
 * Pago) nunca se devuelven: solo `has_value`; vacío = conservar (regla del panel).
 */
class SettingsAdapter extends BaseAdapter
{
    use CallsPanelController;

    /** Claves de Configuración del sitio con campo propio (clave del campo = clave con "__"). */
    public const SITIO_TYPED = [
        'ecommerce.iva_rate', 'ecommerce.usd_to_mxn_rate', 'ecommerce.cash_discount_percent',
        'pool_calculator.tarifa_kwh', 'pool_calculator.cop_nominal', 'pool_calculator.horas_operacion_dia',
    ];

    /** Campos del formulario SMTP => clave en settings (IntegrationController::$mailKeys). */
    public const SMTP_FIELDS = [
        'mail_host' => 'mail.host', 'mail_port' => 'mail.port', 'mail_username' => 'mail.username',
        'mail_encryption' => 'mail.encryption', 'mail_from_address' => 'mail.from_address',
        'mail_from_name' => 'mail.from_name', 'mail_signature' => 'mail.signature',
        'mail_inbox_from_address' => 'mail.inbox.from_address', 'mail_inbox_from_name' => 'mail.inbox.from_name',
        'mail_inbox_username' => 'mail.inbox.username',
    ];

    public const SMTP_SECRETS = ['mail_password' => 'mail.password', 'mail_inbox_password' => 'mail.inbox.password'];

    /** Aplicaciones de Mercado Pago (IntegrationController::$mercadoPagoRoles). */
    public const MP_ROLES = ['api', 'checkout_pro'];

    public const MP_PLAIN = ['sandbox_public_key', 'live_public_key'];

    public const MP_SECRETS = ['sandbox_access_token', 'live_access_token', 'webhook_secret'];

    /** Grupos que no son de «Sitio y tienda» (tienen su propio formulario o módulo). */
    private const OTHER_GROUPS = ['integraciones', 'erp'];

    // ── Lectura ─────────────────────────────────────────────────────────────

    public function values(Model $record): array
    {
        /** @var SettingsForm $record */
        $form = $record->formKey();

        return ['form' => $form] + match ($form) {
            'sitio'       => $this->sitioValues(),
            'smtp'        => $this->smtpValues(),
            'mercadopago' => $this->mercadoPagoValues(),
            default       => [],
        };
    }

    /** Valores crudos de la tabla (sin la memoización por petición de Setting::get). */
    private function raw(array $keys): array
    {
        return Setting::whereIn('key', $keys)->pluck('value', 'key')->all();
    }

    private function sitioKeys(): array
    {
        return array_merge(self::SITIO_TYPED, array_keys(SettingController::CATALOG_FIELDS));
    }

    private function sitioValues(): array
    {
        $raw = $this->raw($this->sitioKeys());
        $out = [];
        foreach (self::SITIO_TYPED as $key) {
            $out[self::field($key)] = isset($raw[$key]) && is_numeric($raw[$key]) ? (float) $raw[$key] : ($raw[$key] ?? null);
        }
        foreach (SettingController::CATALOG_FIELDS as $key => $spec) {
            $value = $raw[$key] ?? null;
            $out[self::field($key)] = match ($spec['type']) {
                'int'     => $value === null ? null : (int) $value,
                'decimal' => $value === null ? null : (float) $value,
                'bool'    => $value === null ? null : $value === '1',
                default   => $value,
            };
        }
        $out['otros'] = $this->otherRows()->map(fn ($s) => ['key' => $s->key, 'value' => $s->value])->values()->all();

        return $out;
    }

    /** Claves de «Otras claves»: las que el panel muestra en Configuración del sitio sin campo propio. */
    private function otherRows()
    {
        return Setting::query()
            ->where(fn ($q) => $q->whereNull('group_name')->orWhereNotIn('group_name', self::OTHER_GROUPS))
            ->whereNotIn('key', $this->sitioKeys())
            ->where('key', 'not like', 'mail.%')
            ->where('key', 'not like', 'mercadopago.%')
            ->orderBy('group_name')->orderBy('key')
            ->get(['key', 'value']);
    }

    private function smtpValues(): array
    {
        $raw = $this->raw(array_merge(array_values(self::SMTP_FIELDS), array_values(self::SMTP_SECRETS)));
        $out = [];
        foreach (self::SMTP_FIELDS as $field => $key) {
            $out[$field] = $field === 'mail_port' && isset($raw[$key]) ? (int) $raw[$key] : ($raw[$key] ?? null);
        }
        foreach (self::SMTP_SECRETS as $field => $key) {
            $out[$field] = ['has_value' => filled($raw[$key] ?? null)];
        }

        return $out;
    }

    private function mercadoPagoValues(): array
    {
        $keys = [];
        foreach (self::MP_ROLES as $role) {
            foreach (array_merge(['mode'], self::MP_PLAIN, self::MP_SECRETS) as $k) {
                $keys[] = "mercadopago.{$role}.{$k}";
            }
        }
        $raw = $this->raw($keys);
        $out = [];
        foreach (self::MP_ROLES as $role) {
            $mode = $raw["mercadopago.{$role}.mode"] ?? 'sandbox';
            $out["mp_{$role}_mode"] = in_array($mode, ['sandbox', 'live'], true) ? $mode : 'sandbox';
            foreach (self::MP_PLAIN as $k) {
                $out["mp_{$role}_{$k}"] = $raw["mercadopago.{$role}.{$k}"] ?? null;
            }
            foreach (self::MP_SECRETS as $k) {
                $out["mp_{$role}_{$k}"] = ['has_value' => filled($raw["mercadopago.{$role}.{$k}"] ?? null)];
            }
        }

        return $out;
    }

    // ── Escritura ───────────────────────────────────────────────────────────

    public function create(array $data, WriteContext $ctx): Model
    {
        throw new DomainException('La configuración no se da de alta: edita uno de sus formularios.');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw new DomainException('La configuración no se elimina.');
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var SettingsForm $record */
        DB::transaction(fn () => match ($record->formKey()) {
            'sitio'       => $this->updateSitio($data, $ctx),
            'smtp'        => $this->updateSmtp($data, $ctx),
            'mercadopago' => $this->updateMercadoPago($data, $ctx),
            default       => throw new DomainException('Formulario de configuración desconocido.'),
        });

        return $record->newQuery()->whereKey($record->getKey())->first() ?? $record;
    }

    private function updateSitio(array $data, WriteContext $ctx): void
    {
        $values = [];
        foreach ($this->sitioKeys() as $key) {
            $field = self::field($key);
            if (! array_key_exists($field, $data)) {
                continue;
            }
            $value = $data[$field];
            if (is_bool($value)) {
                $value = $value ? '1' : '0';
            }
            $values[$key] = $value === null ? '' : $value;
        }

        // «Otras claves»: solo las que el panel muestra en esta pantalla. Nunca
        // claves de integraciones/erp (SettingController::update aceptaría
        // cualquier clave existente y guardaría una contraseña en claro).
        if (array_key_exists('otros', $data)) {
            if (! is_array($data['otros'])) {
                throw ValidationException::withMessages(['otros' => 'Formato inválido.']);
            }
            $allowed = $this->otherRows()->pluck('key')->all();
            foreach ($data['otros'] as $i => $row) {
                $key = is_array($row) ? ($row['key'] ?? null) : null;
                if (! is_string($key) || ! in_array($key, $allowed, true)) {
                    throw ValidationException::withMessages(["otros.$i.key" => 'Esa clave no existe en Configuración del sitio.']);
                }
                $value = $row['value'] ?? '';
                if (! is_scalar($value) && $value !== null) {
                    throw ValidationException::withMessages(["otros.$i.value" => 'El valor debe ser texto.']);
                }
                $values[$key] = (string) $value;
            }
        }

        if ($values === []) {
            return;
        }
        app(SettingController::class)->update($this->panelRequest($ctx, ['values' => $values], 'PUT'));

        // El panel descarta en silencio los valores fuera de rango de estas
        // claves (IVA, tipo de cambio, calculadora…): se avisa en `warnings`.
        $saved = $this->raw(self::SITIO_TYPED);
        foreach (self::SITIO_TYPED as $key) {
            if (! array_key_exists($key, $values) || ! array_key_exists($key, $saved)) {
                continue;
            }
            $sent = $values[$key];
            $same = is_numeric($sent) && is_numeric($saved[$key])
                ? (float) $sent === (float) $saved[$key]
                : (string) $sent === (string) $saved[$key];
            if (! $same) {
                $this->warnings[] = "No se guardó «{$key}»: valor no válido; se conserva {$saved[$key]}.";
            }
        }
    }

    private function updateSmtp(array $data, WriteContext $ctx): void
    {
        $current = $this->smtpValues();
        $input = [];
        foreach (array_keys(self::SMTP_FIELDS) as $field) {
            // Lo que no venga se conserva (el panel guarda null en lo omitido).
            $input[$field] = array_key_exists($field, $data) ? $data[$field] : $current[$field];
        }
        foreach (array_keys(self::SMTP_SECRETS) as $field) {
            $input[$field] = filled($data[$field] ?? null) ? $data[$field] : null; // vacío = conservar
        }

        app(IntegrationController::class)->update($this->panelRequest($ctx, $input, 'PUT'));
    }

    private function updateMercadoPago(array $data, WriteContext $ctx): void
    {
        $current = $this->mercadoPagoValues();
        $input = [];
        foreach (self::MP_ROLES as $role) {
            $row = ['mode' => $data["mp_{$role}_mode"] ?? $current["mp_{$role}_mode"]];
            foreach (self::MP_PLAIN as $k) {
                $f = "mp_{$role}_{$k}";
                $row[$k] = array_key_exists($f, $data) ? $data[$f] : $current[$f];
            }
            foreach (self::MP_SECRETS as $k) {
                $f = "mp_{$role}_{$k}";
                $row[$k] = filled($data[$f] ?? null) ? $data[$f] : null; // vacío = conservar
            }
            $input['mercadopago'][$role] = $row;
        }

        app(IntegrationController::class)->updateMercadoPago($this->panelRequest($ctx, $input, 'PUT'));
    }

    // ── Acciones ────────────────────────────────────────────────────────────

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var SettingsForm $record */
        if ($action !== 'test_mail' || $record->formKey() !== 'smtp') {
            return parent::action($action, $record, $data, $ctx);
        }

        // Mismo envío que «Probar correo» del panel (con lo ya guardado).
        $response = app(IntegrationController::class)->sendTestMail(
            $this->panelRequest($ctx, ['test_email' => $data['test_email'] ?? null])
        );
        if ($error = $this->flash($response, 'mail_test_error')) {
            throw new DomainException($error);
        }
        $message = $this->flash($response, 'mail_test_success') ?? 'Correo de prueba enviado.';
        $this->result = ['ok' => true, 'message' => $message];
        $this->warnings[] = $message;

        return $record;
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return $action === 'test_mail' && $record instanceof SettingsForm && $record->formKey() === 'smtp';
    }

    /** Clave de settings → clave de campo de la app ("catalog.new_days" → "catalog__new_days"). */
    public static function field(string $key): string
    {
        return str_replace('.', '__', $key);
    }
}
