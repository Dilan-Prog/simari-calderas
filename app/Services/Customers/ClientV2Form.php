<?php

namespace App\Services\Customers;

use App\Models\AdVisit;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Rules\EmailNotPortalMember;
use App\Services\LeadService;
use App\Support\ClientCatalogs;
use App\Support\TrafficChannel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Formulario de Clientes v2 (Crear / Editar de la ficha SAP). Usa las claves del diseño
 * (VentasCRM-clients.dc.html, `M.form`) y sus reglas y mensajes literales (`M.validate`, spec §6.2).
 *
 * Solo lo usa la ficha v2. La vista clásica (ClientManageController), la API y la app móvil
 * (ClientAdapter) siguen con su propia validación, sin cambios (decisión D8).
 *
 * Mapeo a la BD: name → first_name (1.ª palabra) + last_name (resto), wa → whatsapp, doc '' si viene
 * vacío (columna NOT NULL), tags → customer_tag. Direcciones: se actualizan EN SU LUGAR por etiqueta
 * (fiscal: label='fiscal', is_default; envío: label='envio' solo si «Misma que fiscal» está apagado).
 */
class ClientV2Form
{
    /** Campo del diseño → pestaña (para el aviso «No se guardó…» y los contadores rojos). */
    public const TAB_OF = [
        'name' => 'general', 'company' => 'general', 'email' => 'general', 'phone' => 'general', 'wa' => 'general', 'web' => 'general',
        'rfc' => 'general', 'tipo' => 'general', 'doc' => 'general', 'src' => 'general', 'channel' => 'general',
        'status' => 'general', 'tags' => 'general', 'notes' => 'general',
        'fStreet' => 'direcciones', 'fCity' => 'direcciones', 'fState' => 'direcciones', 'fZip' => 'direcciones', 'fCountry' => 'direcciones',
        'same' => 'direcciones', 'sStreet' => 'direcciones', 'sCity' => 'direcciones', 'sZip' => 'direcciones', 'sRef' => 'direcciones',
    ];

    /** Valores del diseño (activo/inactivo/suspendido) → valores reales de la BD. */
    private const STATUS_IN = ['activo' => 'active', 'inactivo' => 'inactive', 'suspendido' => 'suspended'];

    public const MSG_CONFLICT = 'Otro usuario guardó este cliente mientras lo editabas. Recarga la ficha para ver sus cambios y vuelve a aplicar los tuyos.';

    /** Valores del formulario para la ficha (Ver / Editar) o vacíos para Crear (`M.form(null)`). */
    public static function values(?Customer $c): array
    {
        if (!$c || !$c->exists) {
            return [
                'name' => '', 'company' => '', 'email' => '', 'phone' => '', 'wa' => '', 'web' => '', 'rfc' => '', 'tipo' => '', 'doc' => '',
                'src' => '', 'channel' => '', 'notes' => '', 'status' => 'active', 'tags' => [], 'fStreet' => '', 'fCity' => '', 'fState' => '',
                'fZip' => '', 'fCountry' => 'México', 'same' => true, 'sStreet' => '', 'sCity' => '', 'sZip' => '', 'sRef' => '',
            ];
        }
        $addresses = $c->relationLoaded('customer_addresses') ? $c->customer_addresses : $c->customer_addresses()->get();
        $fiscal = self::fiscalOf($addresses);
        $envio = $addresses->firstWhere('label', 'envio');
        $tags = $c->relationLoaded('tags') ? $c->tags : $c->tags()->get();

        return [
            'name' => $c->fullName(),
            'company' => (string) $c->company,
            'email' => (string) $c->email,
            'phone' => (string) $c->phone,
            'wa' => (string) ($c->whatsapp ?? ''),
            'web' => (string) $c->website,
            'rfc' => (string) $c->rfc,
            'tipo' => (string) $c->tipo_persona,
            'doc' => (string) $c->document_type,
            'src' => ClientCatalogs::sourceKey($c->source),
            'channel' => (string) $c->channel,
            'notes' => (string) $c->notes,
            'status' => (string) $c->status,
            'tags' => $tags->map(fn ($t) => ['id' => (string) $t->id, 'label' => $t->name])->values()->all(),
            'fStreet' => (string) ($fiscal->address_line1 ?? ''),
            'fCity' => (string) ($fiscal->city ?? ''),
            'fState' => (string) ($fiscal->state ?? ''),
            'fZip' => (string) ($fiscal->postal_code ?? ''),
            'fCountry' => (string) ($fiscal->country ?? 'México'),
            'same' => $envio === null,
            'sStreet' => (string) ($envio->address_line1 ?? ''),
            'sCity' => (string) ($envio->city ?? ''),
            'sZip' => (string) ($envio->postal_code ?? ''),
            'sRef' => (string) ($envio->reference ?? ''),
        ];
    }

    /**
     * Precarga de «Copiar» (`M.copy`): todo igual, empresa + « (copia)», RFC y correo vacíos.
     * Las etiquetas y las direcciones se copian; contactos, portal e historial no.
     */
    public static function copyValues(Customer $from): array
    {
        $v = self::values($from);
        $v['company'] = $v['company'] !== '' ? trim($v['company'] . ' (copia)') : '';
        $v['rfc'] = '';
        $v['email'] = '';
        $v['channel'] = '';

        return $v;
    }

    /** Valida con las reglas y mensajes del diseño. Lanza ValidationException (422). */
    public function validate(array $input, ?Customer $customer = null): array
    {
        $data = $this->normalize($input);

        $emailRules = ['nullable', 'string', 'max:150', 'regex:/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i',
            Rule::unique('customers', 'email')->ignore($customer?->id), new EmailNotPortalMember()];

        $v = Validator::make($data, [
            'name' => ['required', 'string', 'max:200'],
            'company' => ['nullable', 'string', 'max:150'],
            'email' => $emailRules,
            // Regla única de alta (Clientes, Cotizaciones y bandejas): solo el nombre es indispensable.
            // Teléfono, correo y empresa son opcionales; si se escriben, deben ser válidos.
            'phone' => ['nullable', 'string', 'max:30', function ($a, $value, $fail) {
                if (strlen(preg_replace('/\D/', '', (string) $value)) < 10) {
                    $fail('El teléfono debe tener 10 dígitos.');
                }
            }],
            'wa' => ['nullable', 'string', 'max:30'],
            'web' => ['nullable', 'string', 'max:240', function ($a, $value, $fail) {
                if (! LeadService::normalizeWebsite($value)) {
                    $fail('El sitio web no parece una dirección válida (ej. www.empresa.com).');
                }
            }],
            'rfc' => ['nullable', 'string', 'regex:/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}$/iu'],
            'tipo' => ['nullable', Rule::in(array_keys(ClientCatalogs::TIPO_PERSONA))],
            'doc' => ['nullable', Rule::in(array_keys(ClientCatalogs::DOCUMENT))],
            'src' => ['required', Rule::in(array_keys(ClientCatalogs::sources()))],
            'channel' => ['nullable', Rule::in(array_keys(TrafficChannel::all()))],
            'status' => ['required', Rule::in(array_keys(ClientCatalogs::STATUS))],
            'tags' => ['array'],
            'tags.*' => ['integer', 'exists:tags,id'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'fStreet' => ['nullable', 'string', 'max:255'],
            'fCity' => ['nullable', 'string', 'max:100'],
            'fState' => ['nullable', 'string', 'max:100'],
            'fZip' => ['nullable', 'regex:/^\d{5}$/'],
            'fCountry' => ['nullable', 'string', 'max:100'],
            'same' => ['boolean'],
            'sStreet' => ['nullable', 'string', 'max:255'],
            'sCity' => ['nullable', 'string', 'max:100'],
            'sZip' => ['nullable', 'string', 'max:20'],
            'sRef' => ['nullable', 'string', 'max:255'],
        ], [
            'name.required' => 'El nombre completo es obligatorio.',
            'email.regex' => 'El correo no es válido: falta el dominio completo (ej. @empresa.com.mx).',
            'email.unique' => 'Este correo ya pertenece a otro cliente. Usa otro correo.',
            'rfc.regex' => 'El RFC debe tener 12 (moral) o 13 (física) caracteres.',
            'src.required' => 'Indica cómo nos conoció el cliente.',
            'src.in' => 'Indica cómo nos conoció el cliente.',
            'channel.in' => 'Elige una opción de «Llegó por».',
            'fZip.regex' => 'El código postal fiscal debe tener 5 dígitos.',
            'status.required' => 'Estado del cliente es obligatorio.',
            'status.in' => 'Estado del cliente es obligatorio.',
            'tipo.in' => 'Elige un tipo de persona de la lista.',
            'doc.in' => 'Elige un tipo de documento de la lista.',
            'tags.*.exists' => 'Una de las etiquetas ya no existe.',
            'max' => 'Este campo admite como máximo :max caracteres.',
        ]);

        $validated = $v->validate();

        return array_merge($data, $validated);
    }

    /** Crea el cliente (Crear / Guardar y crear otro). */
    public function create(array $input): Customer
    {
        $d = $this->validate($input);

        return DB::transaction(function () use ($d) {
            $c = new Customer();
            $this->fill($c, $d);
            $c->password_hash = null; // sin acceso al portal hasta que se otorgue (igual que el alta clásica)
            $c->portal_access = false;
            $c->save();
            $c->tags()->sync($d['tags'] ?? []);
            $this->saveAddresses($c, $d);

            return $c->fresh(['customer_addresses', 'tags']);
        });
    }

    /**
     * Guarda los cambios de Editar. $expectedUpdatedAt = updated_at que la ficha cargó (bloqueo optimista):
     * si otro usuario guardó en medio, 409 con el mensaje del diseño.
     */
    public function update(Customer $c, array $input, ?string $expectedUpdatedAt): Customer
    {
        if ($expectedUpdatedAt !== null && $expectedUpdatedAt !== '' && $c->updated_at
            && \Illuminate\Support\Carbon::parse($expectedUpdatedAt)->timestamp !== $c->updated_at->timestamp) {
            abort(response()->json(['message' => self::MSG_CONFLICT, 'conflict' => true], 409));
        }

        $d = $this->validate($input, $c);

        return DB::transaction(function () use ($c, $d) {
            $this->fill($c, $d);
            $c->save();
            $c->tags()->sync($d['tags'] ?? []);
            $this->saveAddresses($c, $d);

            return $c->fresh(['customer_addresses', 'tags']);
        });
    }

    // ── Internos ───────────────────────────────────────────────────────────

    private function normalize(array $in): array
    {
        $s = fn ($k) => is_scalar($in[$k] ?? null) ? trim((string) $in[$k]) : '';
        $status = $s('status');
        $status = self::STATUS_IN[$status] ?? $status;
        $src = $s('src');
        if ($src === 'campana') {
            $src = 'campaña'; // el diseño usa «campana»; la BD guarda «campaña»
        }
        $tags = $in['tags'] ?? [];
        if (is_string($tags)) {
            $tags = $tags === '' ? [] : explode(',', $tags);
        }
        $tags = array_values(array_unique(array_filter(array_map(fn ($t) => is_array($t) ? ($t['id'] ?? null) : $t, (array) $tags), fn ($t) => $t !== null && $t !== '')));
        $same = $in['same'] ?? true;
        $same = filter_var($same, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;

        return [
            'name' => preg_replace('/\s+/u', ' ', $s('name')),
            'company' => $s('company'),
            'email' => mb_strtolower($s('email')),
            'phone' => $s('phone'),
            'wa' => $s('wa'),
            'web' => array_key_exists('web', $in) ? $s('web') : null, // null = no se mandó: no se toca
            'rfc' => mb_strtoupper($s('rfc')),
            'tipo' => $s('tipo'),
            'doc' => $s('doc'),
            'src' => $src,
            'channel' => array_key_exists('channel', $in) ? $s('channel') : null, // null = no se mandó: no se toca
            'status' => $status,
            'tags' => array_map(fn ($t) => is_numeric($t) ? (int) $t : $t, $tags),
            'notes' => $s('notes'),
            'fStreet' => $s('fStreet'), 'fCity' => $s('fCity'), 'fState' => $s('fState'), 'fZip' => $s('fZip'),
            'fCountry' => $s('fCountry') !== '' ? $s('fCountry') : 'México',
            'same' => $same,
            'sStreet' => $s('sStreet'), 'sCity' => $s('sCity'), 'sZip' => $s('sZip'), 'sRef' => $s('sRef'),
        ];
    }

    private function fill(Customer $c, array $d): void
    {
        $parts = explode(' ', $d['name'], 2);
        $c->first_name = $parts[0];
        $c->last_name = $parts[1] ?? '';
        $c->company = $d['company'] ?? '';
        $c->email = $d['email'] !== '' ? $d['email'] : null;
        $c->phone = $d['phone'] ?? ''; // NOT NULL
        $c->whatsapp = $d['wa'] !== '' ? $d['wa'] : null;
        if (($d['web'] ?? null) !== null) {
            $c->website = LeadService::normalizeWebsite($d['web']);
        }
        $c->rfc = $d['rfc'] !== '' ? $d['rfc'] : null;
        $c->tipo_persona = $d['tipo'] !== '' ? $d['tipo'] : null;
        $c->document_type = $d['doc'] ?? ''; // NOT NULL
        $c->source = $d['src'];
        if (($d['channel'] ?? null) !== null && AdVisit::supportsChannel()) {
            TrafficChannel::correct($c, $d['channel']);
        }
        $c->status = $d['status'];
        $c->notes = $d['notes'] !== '' ? $d['notes'] : null;
    }

    /** Direcciones en su lugar: nunca borra ni recrea la fiscal (sus ids se conservan). */
    private function saveAddresses(Customer $c, array $d): void
    {
        $all = $c->customer_addresses()->get();
        $fiscal = self::fiscalOf($all);
        $recipient = $c->fullName();

        $hasFiscal = $d['fStreet'] !== '' || $d['fCity'] !== '' || $d['fState'] !== '' || $d['fZip'] !== '';
        if ($fiscal || $hasFiscal) {
            $fiscal = $fiscal ?: new CustomerAddress(['customer_id' => $c->id]);
            $fiscal->fill([
                'label' => 'fiscal',
                'recipient_name' => $fiscal->recipient_name ?: $recipient,
                'phone' => $fiscal->phone ?: $c->phone,
                'address_line1' => $d['fStreet'],
                'city' => $d['fCity'] !== '' ? $d['fCity'] : null,
                'state' => $d['fState'] !== '' ? $d['fState'] : null,
                'postal_code' => $d['fZip'] !== '' ? $d['fZip'] : null,
                'country' => $d['fCountry'],
                'is_default' => true,
            ]);
            $fiscal->customer_id = $c->id;
            $fiscal->save();
            // Solo una predeterminada: la fiscal.
            CustomerAddress::where('customer_id', $c->id)->where('id', '!=', $fiscal->id)->where('is_default', true)->update(['is_default' => false]);
        }

        $envio = $all->firstWhere('label', 'envio');
        if ($d['same'] || ($d['sStreet'] === '' && $d['sCity'] === '' && $d['sZip'] === '' && $d['sRef'] === '')) {
            if ($envio) {
                $envio->delete();
            }

            return;
        }

        $envio = $envio ?: new CustomerAddress();
        $envio->fill([
            'label' => 'envio',
            'recipient_name' => $envio->recipient_name ?: $recipient,
            'phone' => $envio->phone ?: $c->phone,
            'address_line1' => $d['sStreet'],
            'city' => $d['sCity'] !== '' ? $d['sCity'] : null,
            'state' => $d['fState'] !== '' ? $d['fState'] : null, // el diseño no tiene estado de envío: se usa el fiscal
            'postal_code' => $d['sZip'] !== '' ? $d['sZip'] : null,
            'country' => $d['fCountry'],
            'reference' => $d['sRef'] !== '' ? $d['sRef'] : null,
            'is_default' => false,
        ]);
        $envio->customer_id = $c->id;
        $envio->save();
    }

    /** La fiscal: label='fiscal'; si no hay, la predeterminada que no sea de envío (datos del alta vieja). */
    private static function fiscalOf($addresses): ?CustomerAddress
    {
        return $addresses->firstWhere('label', 'fiscal')
            ?? $addresses->first(fn ($a) => $a->is_default && ($a->label === null || $a->label === ''));
    }
}
