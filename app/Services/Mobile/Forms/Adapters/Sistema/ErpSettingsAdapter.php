<?php

namespace App\Services\Mobile\Forms\Adapters\Sistema;

use App\Http\Controllers\Backend\ErpSettingController;
use App\Models\QuoteTerm;
use App\Models\ServiceReportType;
use App\Models\ServiceType;
use App\Models\Setting;
use App\Services\Mobile\Forms\Adapters\Sistema\Records\ErpSettingsForm;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Configuración ERP (solo administradores), registro único 1
 * (Records\ErpSettingsForm), con los métodos de ErpSettingController:
 *
 * - Edición: claves erp.* existentes (`erp_values`) y el texto por defecto de
 *   términos del cotizador (`quote_terms`).
 * - Acciones: catálogos de tipos de servicio, tipos de reporte y términos de
 *   cotización (alta, edición, mover, borrado; el borrado desactiva si está en uso).
 *   En las acciones de edición, vacío / «Sin cambio» = conservar el valor actual.
 */
class ErpSettingsAdapter extends BaseAdapter
{
    use CallsPanelController;

    public function values(Model $record): array
    {
        return [
            'erp_values'  => $this->erpRows()->map(fn ($s) => ['key' => $s->key, 'value' => $s->value])->values()->all(),
            'quote_terms' => (string) (Setting::where('key', ErpSettingController::QUOTE_TERMS_KEY)->value('value') ?? ''),
        ];
    }

    private function erpRows()
    {
        return Setting::where('group_name', 'erp')
            ->where('key', '!=', ErpSettingController::QUOTE_TERMS_KEY)
            ->orderBy('key')->get(['key', 'value']);
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        throw new DomainException('La configuración ERP no se da de alta: edítala o usa sus acciones.');
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw new DomainException('La configuración ERP no se elimina.');
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        $controller = app(ErpSettingController::class);

        DB::transaction(function () use ($data, $ctx, $controller) {
            if (array_key_exists('erp_values', $data)) {
                if (! is_array($data['erp_values'])) {
                    throw ValidationException::withMessages(['erp_values' => 'Formato inválido.']);
                }
                $allowed = $this->erpRows()->pluck('key')->all();
                $values = [];
                foreach ($data['erp_values'] as $i => $row) {
                    $key = is_array($row) ? ($row['key'] ?? null) : null;
                    if (! is_string($key) || ! in_array($key, $allowed, true)) {
                        throw ValidationException::withMessages(["erp_values.$i.key" => 'Esa clave no existe en la configuración ERP.']);
                    }
                    $value = $row['value'] ?? '';
                    if (! is_scalar($value) && $value !== null) {
                        throw ValidationException::withMessages(["erp_values.$i.value" => 'El valor debe ser texto.']);
                    }
                    $values[$key] = (string) $value;
                }
                if ($values) {
                    $controller->update($this->panelRequest($ctx, ['values' => $values], 'PUT'));
                }
            }

            if (array_key_exists('quote_terms', $data)) {
                $controller->updateQuoteTerms($this->panelRequest($ctx, ['quote_terms' => $data['quote_terms']], 'PUT'));
            }
        });

        return $record->newQuery()->whereKey($record->getKey())->first() ?? $record;
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        $c = app(ErpSettingController::class);

        $response = DB::transaction(fn () => match ($action) {
            'service_type_create' => $c->storeServiceType($this->panelRequest($ctx, ['name' => $data['name'] ?? null])),
            'service_type_update' => $this->updateServiceType($c, $data, $ctx),
            'service_type_delete' => $c->destroyServiceType($this->find(ServiceType::class, $data, 'service_type_id')),

            'report_type_create' => $c->storeServiceReportType($this->panelRequest($ctx, [
                'key' => $data['key'] ?? null, 'label' => $data['label'] ?? null, 'form_behavior' => $data['form_behavior'] ?? null,
            ])),
            'report_type_update' => $this->updateReportType($c, $data, $ctx),
            'report_type_delete' => $c->destroyServiceReportType($this->find(ServiceReportType::class, $data, 'service_report_type_id')),

            'quote_term_create' => $c->storeQuoteTerm($this->panelRequest($ctx, [
                'title' => $data['title'] ?? null, 'body' => $data['body'] ?? null, 'applies_to' => $data['applies_to'] ?? null,
                'sort_order' => $data['sort_order'] ?? null,
                'is_default' => (bool) ($data['is_default'] ?? false), 'is_active' => (bool) ($data['is_active'] ?? true),
            ])),
            'quote_term_update' => $this->updateQuoteTerm($c, $data, $ctx),
            'quote_term_move'   => $c->moveQuoteTerm(
                $this->panelRequest($ctx, ['direction' => $data['direction'] ?? null]),
                $this->find(QuoteTerm::class, $data, 'quote_term_id')
            ),
            'quote_term_delete' => $c->destroyQuoteTerm($this->find(QuoteTerm::class, $data, 'quote_term_id')),

            default => null,
        });

        if ($response === null) {
            return parent::action($action, $record, $data, $ctx);
        }

        // Mensaje del panel (p. ej. «está en uso; se desactivó en lugar de eliminarse»).
        $message = $this->flash($response, 'success');
        if ($message) {
            $this->warnings[] = $message;
        }
        $this->result = ['ok' => true, 'message' => $message];

        return $record;
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return $record instanceof ErpSettingsForm;
    }

    private function updateServiceType(ErpSettingController $c, array $data, WriteContext $ctx)
    {
        $type = $this->find(ServiceType::class, $data, 'service_type_id');

        return $c->updateServiceType($this->panelRequest($ctx, [
            'name'      => filled($data['name'] ?? null) ? $data['name'] : $type->name,
            'is_active' => $this->state($data['state'] ?? 'keep', (bool) $type->is_active),
        ], 'PUT'), $type);
    }

    private function updateReportType(ErpSettingController $c, array $data, WriteContext $ctx)
    {
        $type = $this->find(ServiceReportType::class, $data, 'service_report_type_id');

        return $c->updateServiceReportType($this->panelRequest($ctx, [
            'label'     => filled($data['label'] ?? null) ? $data['label'] : $type->label,
            'is_active' => $this->state($data['state'] ?? 'keep', (bool) $type->is_active),
        ], 'PUT'), $type);
    }

    private function updateQuoteTerm(ErpSettingController $c, array $data, WriteContext $ctx)
    {
        $term = $this->find(QuoteTerm::class, $data, 'quote_term_id');
        $default = (string) ($data['default_state'] ?? 'keep');

        return $c->updateQuoteTerm($this->panelRequest($ctx, [
            'title'      => filled($data['title'] ?? null) ? $data['title'] : $term->title,
            'body'       => filled($data['body'] ?? null) ? $data['body'] : $term->body,
            'applies_to' => filled($data['applies_to'] ?? null) ? $data['applies_to'] : $term->applies_to,
            'sort_order' => filled($data['sort_order'] ?? null) ? $data['sort_order'] : $term->sort_order,
            'is_default' => $default === 'keep' ? (bool) $term->is_default : $default === '1',
            'is_active'  => $this->state($data['state'] ?? 'keep', (bool) $term->is_active),
        ], 'PUT'), $term);
    }

    /** «Sin cambio» / Activo / Inactivo → booleano para el panel. */
    private function state(mixed $state, bool $current): bool
    {
        return match ((string) $state) {
            'active'   => true,
            'inactive' => false,
            default    => $current,
        };
    }

    /** Registro del catálogo elegido en la acción (422 si no existe). */
    private function find(string $class, array $data, string $field): Model
    {
        /** @var Model $model */
        $model = new $class();
        Validator::make($data, [$field => ['required', 'integer', 'exists:' . $model->getTable() . ',id']])->validate();

        return $class::findOrFail((int) $data[$field]);
    }
}
