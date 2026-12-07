<?php

namespace App\Services\Mobile\Forms\Adapters\Servicio;

use App\Http\Controllers\Backend\ClientManageController;
use App\Models\Customer;
use App\Rules\EmailNotPortalMember;
use App\Services\Mobile\Forms\FieldRules;
use App\Services\Mobile\Forms\WriteContext;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Clientes: alta y edición de datos básicos + dirección, activar/desactivar y borrado
 * (solo con conexión).
 *
 * Reglas = Backend\ClientManageController::store/update/updateStatus/destroy (la lógica
 * vive en el controlador, que responde redirect/JSON; aquí se repite tal cual):
 * nombre solo letras, empresa y notas alfanuméricas, correo único y que no sea de un
 * usuario del portal (EmailNotPortalMember), «Sin correo» y «RFC genérico» mandan sobre
 * el texto, document_type vacío = ''. Sin contraseña ni acceso al portal (eso es del panel).
 */
class ClientAdapter extends ServicioAdapter
{
    private const LETTERS = '/^[a-zA-ZÀ-ÿ\s]+$/';

    private const ALNUM = '/^[a-zA-ZÀ-ÿ0-9\s]+$/';

    private const STATUS = ['activate' => 'active', 'deactivate' => 'inactive'];

    public function modelClass(): string
    {
        return Customer::class;
    }

    public function rules(?Model $record = null): array
    {
        return [
            'full_name'      => ['required', 'string', 'max:200', 'regex:' . self::LETTERS],
            'company'        => ['nullable', 'string', 'max:150', 'regex:' . self::ALNUM],
            'email'          => ['nullable', 'email', 'max:150', 'unique:customers,email' . ($record ? ',' . $record->getKey() : ''), new EmailNotPortalMember()],
            'phone'          => ['nullable', 'string', 'max:30'],
            'rfc'            => ['nullable', 'string', 'max:20'],
            'tipo_persona'   => ['nullable', 'in:fisica,moral'],
            'sin_correo'     => ['nullable', 'boolean'],
            'rfc_generic'    => ['nullable', 'boolean'],
            'document_type'  => ['nullable', 'in:ine,pasaporte,curp,cfdi'],
            'source'         => ['required', 'in:web,whatsapp,admin,correo,campaña,referido'],
            'status'         => ['required', 'in:active,inactive,suspended'],
            'address_line1'  => ['nullable', 'string', 'max:255'],
            'address_line2'  => ['nullable', 'string', 'max:255'],
            'same_as_fiscal' => ['nullable', 'boolean'],
            'city'           => ['nullable', 'string', 'max:100'],
            'state'          => ['nullable', 'string', 'max:100'],
            'postal_code'    => ['nullable', 'string', 'max:20'],
            'country'        => ['nullable', 'string', 'max:100'],
            'reference'      => ['nullable', 'string', 'max:255'],
            'notes'          => ['nullable', 'string', 'regex:' . self::ALNUM],
        ];
    }

    public function validate(array $data, ?Model $record = null): array
    {
        return Validator::make($data, $this->rules($record), $this->messages(), FieldRules::attributes($this->fields()))->validate();
    }

    public function create(array $data, WriteContext $ctx): Model
    {
        $v = $this->validate($data);

        return DB::transaction(function () use ($v, $data) {
            $customer = new Customer();
            $this->fillCustomer($customer, $v);
            // Sin acceso al portal hasta que se otorgue desde el panel.
            $customer->password_hash = null;
            $customer->save();

            $this->saveAddresses($customer, $v, $data);

            return $customer->fresh();
        });
    }

    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Customer $record */
        $this->ensureVersion($record, $ctx);
        $v = $this->validate($data, $record);

        return DB::transaction(function () use ($record, $v, $data) {
            $this->fillCustomer($record, $v);
            $record->save();

            // El panel borra y recrea las direcciones en cada edición. Desde la app solo
            // se hace si el formulario trae la dirección (para no borrarlas por omisión).
            if (array_key_exists('address_line1', $data)) {
                $record->customer_addresses()->delete();
                $this->saveAddresses($record, $v, $data);
            }

            return $record->fresh();
        });
    }

    /** ClientManageController::destroy: bloqueado si tiene servicios o reportes. */
    public function delete(Model $record, WriteContext $ctx): void
    {
        /** @var Customer $customer */
        $customer = Customer::withCount(['services', 'serviceReports'])->findOrFail($record->getKey());

        $blocking = [];
        if (($customer->services_count ?? 0) > 0) {
            $blocking[] = $customer->services_count . ' orden(es) de servicio';
        }
        if (($customer->service_reports_count ?? 0) > 0) {
            $blocking[] = $customer->service_reports_count . ' reporte(s) de servicio';
        }
        if ($blocking) {
            throw new DomainException("El cliente {$customer->first_name} {$customer->last_name} no puede ser eliminado porque tiene " . implode(', ', $blocking) . ' asignados.');
        }

        DB::transaction(function () use ($customer) {
            $customer->customer_addresses()->delete();
            $customer->delete();
        });
    }

    /** Activar / desactivar (ClientManageController::updateStatus). */
    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        if (! isset(self::STATUS[$action])) {
            throw new NotFoundHttpException("Acción «{$action}» no disponible.");
        }
        /** @var Customer $record */
        $record->status = self::STATUS[$action];
        $record->save();

        return $record;
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        return isset(self::STATUS[$action]) && $record->status !== self::STATUS[$action];
    }

    public function values(Model $record): array
    {
        /** @var Customer $record */
        $addresses = $record->customer_addresses()->get();
        $fiscal = $addresses->firstWhere('label', 'fiscal') ?? $addresses->firstWhere('is_default', true) ?? $addresses->first();
        $envio = $addresses->firstWhere('label', 'envio');

        return [
            'full_name'      => trim($record->first_name . ' ' . $record->last_name),
            'company'        => $record->company,
            'sin_correo'     => blank($record->email),
            'email'          => $record->email,
            'phone'          => $record->phone,
            'tipo_persona'   => $record->tipo_persona,
            'rfc_generic'    => $record->rfc === ClientManageController::RFC_GENERICO,
            'rfc'            => $record->rfc,
            'document_type'  => $record->document_type ?: null,
            'source'         => $record->source,
            'status'         => $record->status,
            'address_line1'  => $fiscal?->address_line1,
            'same_as_fiscal' => $envio === null,
            'address_line2'  => $envio?->address_line1,
            'city'           => $fiscal?->city,
            'state'          => $fiscal?->state,
            'postal_code'    => $fiscal?->postal_code,
            'country'        => $fiscal?->country,
            'reference'      => $fiscal?->reference,
            'notes'          => $record->notes,
        ];
    }

    // ── Igual que store()/update() del panel ──────────────────────────────────

    private function fillCustomer(Customer $customer, array $v): void
    {
        $parts = explode(' ', trim($v['full_name']), 2);
        $customer->first_name = $parts[0];
        $customer->last_name = $parts[1] ?? '';
        $customer->company = $v['company'] ?? null;
        $customer->email = ! empty($v['sin_correo']) ? null : (filled($v['email'] ?? null) ? strtolower($v['email']) : null);
        $customer->phone = $v['phone'] ?? null;
        $customer->rfc = ! empty($v['rfc_generic']) ? ClientManageController::RFC_GENERICO : ($v['rfc'] ?? null);
        $customer->tipo_persona = $v['tipo_persona'] ?? null;
        $customer->document_type = $v['document_type'] ?? '';
        $customer->source = $v['source'];
        $customer->notes = $v['notes'] ?? null;
        $customer->status = $v['status'];
    }

    private function saveAddresses(Customer $customer, array $v, array $raw): void
    {
        if (blank($v['address_line1'] ?? null)) {
            return;
        }
        $recipient = $customer->first_name . ' ' . $customer->last_name;
        $base = [
            'recipient_name' => $recipient,
            'phone'          => $v['phone'] ?? null,
            'city'           => $v['city'] ?? null,
            'state'          => $v['state'] ?? null,
            'postal_code'    => $v['postal_code'] ?? null,
            'country'        => $v['country'] ?? 'México',
        ];

        $customer->customer_addresses()->create($base + [
            'label'         => 'fiscal',
            'address_line1' => $v['address_line1'],
            'address_line2' => $v['address_line1'],
            'reference'     => $v['reference'] ?? null,
            'is_default'    => true,
        ]);

        $sameAsFiscal = filter_var($raw['same_as_fiscal'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (! $sameAsFiscal && filled($v['address_line2'] ?? null)) {
            $customer->customer_addresses()->create($base + [
                'label'         => 'envio',
                'address_line1' => $v['address_line2'],
                'address_line2' => $v['address_line2'],
                'is_default'    => false,
            ]);
        }
    }
}
