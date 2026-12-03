<?php

namespace App\Services\Mobile\Forms\Adapters\Ventas;

use App\Models\Lead;
use App\Models\LeadNote;
use App\Models\Pipeline;
use App\Models\PipelineStage;
use App\Models\Task;
use App\Services\LeadService;
use App\Services\Mobile\Forms\BaseAdapter;
use App\Services\Mobile\Forms\WriteContext;
use App\Support\LeadStages;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Bandeja de leads. Mismas reglas que LeadInboxController (store/update/updateContact/assign/
 * convert/storeNote), LeadTaskController y LeadStageController, llamando a LeadService y LeadStages.
 * WhatsApp y correo no se exponen (solo en el panel / con su propia pantalla).
 */
class LeadInboxAdapter extends BaseAdapter
{
    /** Campo del formulario → columna del lead. */
    private const CONTACT = [
        'name' => 'contact_name', 'company' => 'contact_company', 'phone' => 'contact_phone',
        'whatsapp' => 'contact_whatsapp', 'email' => 'contact_email', 'website' => 'contact_website',
    ];

    public function __construct(private LeadService $leads)
    {
    }

    public function values(Model $record): array
    {
        /** @var Lead $record */
        $out = [];
        foreach (self::CONTACT as $key => $column) {
            $out[$key] = $record->getAttribute($column);
        }
        $out['source'] = $record->source;
        $out['notes'] = $record->notes;
        $out['status'] = $record->status; // para visible_when
        $out['assigned_to'] = $record->assigned_to;
        $out['pipeline_stage_id'] = $record->pipeline_stage_id;

        return $out;
    }

    /** Alta manual: LeadService::capture (deduplica contra un lead abierto del mismo contacto). */
    public function create(array $data, WriteContext $ctx): Model
    {
        $data['source'] ??= 'manual';
        $validated = Validator::make($data, [
            'name'     => 'nullable|string|max:150',
            'phone'    => 'nullable|string|max:40',
            'email'    => 'nullable|email|max:150',
            'source'   => 'required|in:' . implode(',', array_keys(Lead::SOURCES)),
            'notes'    => 'nullable|string|max:2000',
            'company'  => 'nullable|string|max:150',
            'whatsapp' => 'nullable|string|max:40',
            'website'  => 'nullable|string|max:255',
        ], [], ['name' => 'contacto', 'phone' => 'teléfono', 'email' => 'correo', 'source' => 'canal'])->validate();

        if (empty($validated['phone']) && empty($validated['email'])) {
            throw ValidationException::withMessages(['phone' => 'Captura al menos un teléfono o un correo.']);
        }

        return DB::transaction(function () use ($validated, $ctx) {
            $lead = $this->leads->capture([
                'name'   => $validated['name'] ?? null,
                'phone'  => $validated['phone'] ?? null,
                'email'  => $validated['email'] ?? null,
                'source' => $validated['source'],
                'notes'  => $validated['notes'] ?? null,
                'at'     => $ctx->occurredAt,
            ]);

            // Empresa, WhatsApp y sitio: solo donde el lead (nuevo o el que ya existía) no los tiene.
            $extra = [];
            foreach (['company', 'whatsapp', 'website'] as $key) {
                if (filled($validated[$key] ?? null) && blank($lead->getAttribute(self::CONTACT[$key]))) {
                    $extra[$key] = $validated[$key];
                }
            }
            if ($extra) {
                $this->leads->updateContact($lead, $extra);
            }

            return $lead->fresh();
        });
    }

    /** Editar contacto (LeadService::updateContact: normaliza E.164 y https://) y notas. */
    public function update(Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Lead $record */
        $validated = Validator::make($data, [
            'name'     => 'nullable|string|max:150',
            'company'  => 'nullable|string|max:150',
            'phone'    => 'nullable|string|max:40',
            'whatsapp' => 'nullable|string|max:40',
            'email'    => 'nullable|string|max:150',
            'website'  => 'nullable|string|max:255',
            'notes'    => 'nullable|string|max:5000',
        ])->validate();

        return DB::transaction(function () use ($record, $validated) {
            $contact = array_intersect_key($validated, self::CONTACT);
            if ($contact) {
                $this->leads->updateContact($record, $contact);
            }
            if (array_key_exists('notes', $validated)) {
                $record->notes = $validated['notes'];
                $record->save();
            }

            return $record->fresh();
        });
    }

    public function delete(Model $record, WriteContext $ctx): void
    {
        throw new NotFoundHttpException('Los leads no se eliminan desde la app.');
    }

    public function action(string $action, Model $record, array $data, WriteContext $ctx): Model
    {
        /** @var Lead $record */
        return match ($action) {
            'add_note'        => $this->addNote($record, $data, $ctx),
            'add_task'        => $this->addTask($record, $data, $ctx),
            'assign'          => $this->assignTo($record, $data),
            'change_stage'    => $this->changeStage($record, $data),
            'convert_to_deal' => $this->convertToDeal($record, $ctx),
            'add_as_customer' => $this->addAsCustomer($record, $ctx),
            default           => parent::action($action, $record, $data, $ctx),
        };
    }

    public function actionEnabled(string $action, Model $record): bool
    {
        /** @var Lead $record */
        return match ($action) {
            'convert_to_deal' => ! $record->deal_id,
            'add_as_customer' => ! $record->customer_id,
            default           => true,
        };
    }

    private function addNote(Lead $lead, array $data, WriteContext $ctx): Lead
    {
        $validated = Validator::make($data, ['body' => 'required|string|max:2000'], [], ['body' => 'nota'])->validate();

        DB::transaction(function () use ($lead, $validated, $ctx) {
            $note = new LeadNote(['lead_id' => $lead->id, 'user_id' => $ctx->user->id, 'body' => $validated['body']]);
            $note->created_at = $ctx->occurredAt; // hora real en que se escribió
            $note->save();
            $lead->forceFill(['last_activity_at' => $ctx->occurredAt])->save();
            LeadService::clearReplyPending($lead);
        });

        return $lead->fresh();
    }

    private function addTask(Lead $lead, array $data, WriteContext $ctx): Lead
    {
        $validated = Validator::make($data, [
            'title'       => 'required|string|max:255',
            'description' => 'nullable|string',
            'type'        => 'nullable|in:' . implode(',', array_keys(Task::TYPES)),
            'priority'    => 'nullable|in:' . implode(',', array_keys(Task::PRIORITIES)),
            'due_at'      => 'nullable|date',
            'assigned_to' => 'required|integer|exists:users,id',
        ], [], ['title' => 'tarea', 'assigned_to' => 'responsable', 'due_at' => 'vencimiento'])->validate();

        DB::transaction(function () use ($lead, $validated, $ctx) {
            $task = Task::create([
                'taskable_type' => Lead::class,
                'taskable_id'   => $lead->id,
                'status'        => 'open',
            ] + $validated);
            $task->logEvent('created', 'Tarea creada desde la bandeja de leads (app móvil)', $ctx->user->id);
            $lead->forceFill(['last_activity_at' => $ctx->occurredAt])->save();
        });

        return $lead->fresh();
    }

    private function assignTo(Lead $lead, array $data): Lead
    {
        $validated = Validator::make($data, ['assigned_to' => 'nullable|integer|exists:users,id'], [], ['assigned_to' => 'responsable'])->validate();

        return $this->leads->assign($lead, $validated['assigned_to'] ?? null)->fresh();
    }

    private function changeStage(Lead $lead, array $data): Lead
    {
        $validated = Validator::make($data, ['pipeline_stage_id' => 'required|integer|exists:pipeline_stages,id'], [], ['pipeline_stage_id' => 'etapa'])->validate();
        $stage = PipelineStage::with('pipeline')->findOrFail($validated['pipeline_stage_id']);
        if ($stage->pipeline?->channel !== Pipeline::CHANNEL_WHATSAPP) {
            throw ValidationException::withMessages(['pipeline_stage_id' => 'Esa etapa no pertenece al Embudo de Venta.']);
        }

        LeadStages::move($lead, $stage);

        return $lead->fresh();
    }

    /** «Convertir → negocio» del panel. Más estricto: pide también deals,create. */
    private function convertToDeal(Lead $lead, WriteContext $ctx): Lead
    {
        if (! $ctx->user->hasPermission('deals', 'create')) {
            throw new AccessDeniedHttpException('No tienes permiso para crear negocios.');
        }

        DB::transaction(function () use ($lead, $ctx) {
            $deal = $this->leads->convertToDeal($lead, $ctx->user);
            if (! $deal) {
                throw new DomainException('No hay un pipeline de Negocios activo con etapas para crear el negocio.');
            }
            $this->leads->changeStatus($lead->fresh(), 'calificado');
        });

        return $lead->fresh();
    }

    /** «Convertir → cliente» del panel (crea el cliente con los datos del lead o devuelve el ligado). */
    private function addAsCustomer(Lead $lead, WriteContext $ctx): Lead
    {
        if (! $ctx->user->hasPermission('clients', 'create')) {
            throw new AccessDeniedHttpException('No tienes permiso para crear clientes.');
        }
        $this->leads->convertToCustomer($lead);

        return $lead->fresh();
    }
}
