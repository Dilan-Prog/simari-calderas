<?php

namespace App\Http\Controllers\Backend\Integrations;

use App\Models\Customer;
use App\Models\Mail\EmailLabel;
use App\Models\Mail\EmailMessage;
use App\Models\Mail\EmailRule;
use App\Models\Mail\EmailThread;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Integraciones > «Correo (buzón IMAP)» > Reglas: CRUD de EmailRule.
 *
 * Formato guardado (lo interpreta App\Services\Mail\MailRuleEngine):
 *  - conditions: [{field: EmailRule::FIELDS, op: EmailRule::OPS, value: string}] (se cumplen TODAS)
 *  - actions:    [{type: EmailRule::ACTIONS, value}] donde value es:
 *      label → id de EmailLabel (int) · category → clave de EmailThread::CATEGORIES ·
 *      assign → id de User (int) · link_customer → id de Customer (int) ·
 *      link_supplier → id de Supplier (int) · mark_read|star|ignore_intake → null
 */
class MailRuleController extends MailSettingsController
{
    public const ENGINE = 'App\\Services\\Mail\\MailRuleEngine';

    public const APPLY_LIMIT = 2000;

    /** Acciones sin valor. */
    public const FLAG_ACTIONS = ['mark_read', 'star', 'ignore_intake'];

    /** Sugerencias que se ofrecen en la pantalla (NO se crean solas). */
    public static function suggestions(): array
    {
        return [
            [
                'name'            => 'Notificaciones automáticas (no-reply)',
                'description'     => 'Correos de sistemas (no-reply, notificaciones) se clasifican como Notificación, se marcan leídos y no crean leads.',
                'priority'        => 10,
                'stop_processing' => true,
                'conditions'      => [['field' => 'from', 'op' => 'contains', 'value' => 'no-reply']],
                'actions'         => [
                    ['type' => 'category', 'value' => 'notificacion'],
                    ['type' => 'mark_read', 'value' => null],
                    ['type' => 'ignore_intake', 'value' => null],
                ],
            ],
            [
                'name'            => 'Facturas y bancos',
                'description'     => 'Correos con "factura" en el asunto se clasifican como Banco / facturación y no crean leads.',
                'priority'        => 20,
                'stop_processing' => false,
                'conditions'      => [['field' => 'subject', 'op' => 'contains', 'value' => 'factura']],
                'actions'         => [
                    ['type' => 'category', 'value' => 'banco'],
                    ['type' => 'ignore_intake', 'value' => null],
                ],
            ],
            [
                'name'            => 'Correos internos del equipo',
                'description'     => 'Lo que mandan compañeros desde el dominio de la empresa se clasifica como Interno y no crea leads.',
                'priority'        => 30,
                'stop_processing' => false,
                'conditions'      => [['field' => 'from_domain', 'op' => 'equals', 'value' => 'equitermindustries.com.mx']],
                'actions'         => [
                    ['type' => 'category', 'value' => 'interno'],
                    ['type' => 'ignore_intake', 'value' => null],
                ],
            ],
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        EmailRule::create($this->validated($request));

        return $this->backToMailPanel($request, 'reglas')->with('success', 'Regla creada.');
    }

    public function update(Request $request, EmailRule $rule): RedirectResponse
    {
        $rule->update($this->validated($request));

        return $this->backToMailPanel($request, 'reglas')->with('success', 'Regla actualizada.');
    }

    public function destroy(Request $request, EmailRule $rule): RedirectResponse
    {
        $rule->delete();

        return $this->backToMailPanel($request, 'reglas')->with('success', 'Regla eliminada.');
    }

    public function toggle(Request $request, EmailRule $rule): JsonResponse|RedirectResponse
    {
        $rule->update(['is_active' => $request->has('is_active') ? $request->boolean('is_active') : ! $rule->is_active]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'is_active' => $rule->is_active]);
        }

        return $this->backToMailPanel($request, 'reglas')
            ->with('success', $rule->is_active ? 'Regla activada.' : 'Regla desactivada.');
    }

    /** Vuelve a correr las reglas activas sobre los últimos correos importados. */
    public function applyExisting(Request $request): JsonResponse|RedirectResponse
    {
        $engine = null;
        if (app()->bound(self::ENGINE) || class_exists(self::ENGINE)) {
            try {
                $engine = app(self::ENGINE);
            } catch (\Throwable $e) {
                $engine = null;
            }
        }

        if (! $engine) {
            $msg = 'El motor de reglas aún no está instalado; no se aplicó nada.';

            return $request->expectsJson()
                ? response()->json(['ok' => false, 'message' => $msg], 503)
                : $this->backToMailPanel($request, 'reglas')->with('error', $msg);
        }

        @set_time_limit(600);

        $processed = 0;
        $matched = 0;
        $errors = 0;
        EmailMessage::query()->whereNotNull('thread_id')->orderByDesc('id')->limit(self::APPLY_LIMIT)
            ->get()->chunk(200)->each(function ($chunk) use ($engine, &$processed, &$matched, &$errors) {
                $threads = EmailThread::query()->whereIn('id', $chunk->pluck('thread_id')->unique())->get()->keyBy('id');
                foreach ($chunk as $message) {
                    $thread = $threads[$message->thread_id] ?? null;
                    if (! $thread) {
                        continue;
                    }
                    $processed++;
                    try {
                        $applied = (array) $engine->apply($message, $thread);
                        // MailRuleEngine devuelve {rules:int[], applied:[], ...}: cuenta si alguna regla coincidió.
                        if (array_key_exists('rules', $applied) ? ! empty($applied['rules']) : ! empty($applied)) {
                            $matched++;
                        }
                    } catch (\Throwable $e) {
                        $errors++;
                        Log::warning('mail rules apply failed', ['message' => $message->id, 'error' => $e->getMessage()]);
                    }
                }
            });

        $msg = "Reglas aplicadas a {$processed} correo(s): {$matched} con alguna acción"
            . ($errors ? ", {$errors} con error" : '') . '.';

        return $request->expectsJson()
            ? response()->json(['ok' => $errors === 0, 'message' => $msg, 'processed' => $processed, 'matched' => $matched, 'errors' => $errors])
            : $this->backToMailPanel($request, 'reglas')->with('success', $msg);
    }

    /** Búsqueda de clientes/proveedores para las acciones "Ligar a…". */
    public function lookup(Request $request): JsonResponse
    {
        $type = $request->query('type');
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 2 || ! in_array($type, ['customer', 'supplier'], true)) {
            return response()->json([]);
        }
        $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';

        if ($type === 'customer') {
            $rows = Customer::query()
                ->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                    ->orWhere('company', 'like', $like)->orWhere('email', 'like', $like))
                ->orderBy('company')->limit(15)->get(['id', 'first_name', 'last_name', 'company', 'email'])
                ->map(fn ($c) => ['id' => $c->id, 'label' => MailAccountController::customerLabel($c)]);
        } else {
            $rows = Supplier::query()
                ->where(fn ($w) => $w->where('company_name', 'like', $like)->orWhere('contact_name', 'like', $like)
                    ->orWhere('email', 'like', $like))
                ->orderBy('company_name')->limit(15)->get(['id', 'company_name', 'contact_name', 'email'])
                ->map(fn ($s) => ['id' => $s->id, 'label' => MailAccountController::supplierLabel($s)]);
        }

        return response()->json($rows->values());
    }

    protected function validated(Request $request): array
    {
        $validator = validator($request->all(), [
            'name'                => ['required', 'string', 'max:120'],
            'priority'            => ['nullable', 'integer', 'between:0,65535'],
            'is_active'           => ['nullable', 'boolean'],
            'stop_processing'     => ['nullable', 'boolean'],
            'conditions'          => ['required', 'array', 'min:1', 'max:20'],
            'conditions.*.field'  => ['required', Rule::in(array_keys(EmailRule::FIELDS))],
            'conditions.*.op'     => ['required', Rule::in(array_keys(EmailRule::OPS))],
            'conditions.*.value'  => ['required', 'string', 'max:255'],
            'actions'             => ['required', 'array', 'min:1', 'max:20'],
            'actions.*.type'      => ['required', Rule::in(array_keys(EmailRule::ACTIONS))],
            'actions.*.value'     => ['nullable'],
        ], [
            'name.required'               => 'Escribe el nombre de la regla.',
            'name.max'                    => 'El nombre de la regla no debe tener más de 120 caracteres.',
            'priority.*'                  => 'La prioridad debe ser un número entre 0 y 65535.',
            'conditions.required'         => 'Agrega al menos una condición.',
            'conditions.min'              => 'Agrega al menos una condición.',
            'conditions.max'              => 'Máximo 20 condiciones por regla.',
            'conditions.*.field.required' => 'Elige el campo de cada condición.',
            'conditions.*.field.in'       => 'Hay una condición con un campo no válido.',
            'conditions.*.op.required'    => 'Elige el operador de cada condición.',
            'conditions.*.op.in'          => 'Hay una condición con un operador no válido.',
            'conditions.*.value.required' => 'Escribe el valor de cada condición.',
            'conditions.*.value.max'      => 'El valor de una condición no debe tener más de 255 caracteres.',
            'actions.required'            => 'Agrega al menos una acción.',
            'actions.min'                 => 'Agrega al menos una acción.',
            'actions.max'                 => 'Máximo 20 acciones por regla.',
            'actions.*.type.required'     => 'Elige el tipo de cada acción.',
            'actions.*.type.in'           => 'Hay una acción no válida.',
        ]);

        $validator->after(function (Validator $v) use ($request) {
            foreach ((array) $request->input('actions', []) as $i => $action) {
                $type = $action['type'] ?? null;
                $value = $action['value'] ?? null;
                $n = $i + 1;
                $ok = match ($type) {
                    'label'         => is_numeric($value) && EmailLabel::whereKey((int) $value)->exists(),
                    'category'      => is_string($value) && array_key_exists($value, EmailThread::CATEGORIES),
                    'assign'        => is_numeric($value) && User::whereKey((int) $value)->exists(),
                    'link_customer' => is_numeric($value) && Customer::whereKey((int) $value)->exists(),
                    'link_supplier' => is_numeric($value) && Supplier::whereKey((int) $value)->exists(),
                    default         => true,
                };
                if (! $ok) {
                    $what = [
                        'label' => 'una etiqueta', 'category' => 'una categoría', 'assign' => 'un usuario',
                        'link_customer' => 'un cliente', 'link_supplier' => 'un proveedor',
                    ][$type] ?? 'un valor';
                    $v->errors()->add("actions.{$i}.value", "En la acción {$n} elige {$what} de la lista.");
                }
            }
        });

        $data = $validator->validate();

        return [
            'name'            => trim($data['name']),
            'priority'        => (int) ($data['priority'] ?? 100),
            'is_active'       => $request->boolean('is_active'),
            'stop_processing' => $request->boolean('stop_processing'),
            'conditions'      => collect($data['conditions'])->map(fn ($c) => [
                'field' => $c['field'],
                'op'    => $c['op'],
                'value' => trim((string) $c['value']),
            ])->values()->all(),
            'actions'         => collect($data['actions'])->map(function ($a) {
                $type = $a['type'];
                $value = $a['value'] ?? null;

                return [
                    'type'  => $type,
                    'value' => match (true) {
                        in_array($type, self::FLAG_ACTIONS, true) => null,
                        $type === 'category'                      => (string) $value,
                        default                                   => (int) $value,
                    },
                ];
            })->values()->all(),
        ];
    }
}
