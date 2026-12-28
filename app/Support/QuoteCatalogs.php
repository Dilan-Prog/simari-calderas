<?php

namespace App\Support;

use App\Http\Controllers\Frontend\Shop\CheckoutController;
use Illuminate\Validation\Rule;

/**
 * Catálogos fijos y campos nuevos de Cotizaciones v2 (diseño Cotizacion-crear/editar.dc.html, decisiones del
 * 13 dic 2026). Las claves son los valores que se guardan en `quotes`; las etiquetas son las del diseño.
 * Los catálogos del SAT de uso CFDI y régimen fiscal se reusan de CheckoutController (no se duplican).
 */
class QuoteCatalogs
{
    /**
     * status => [etiqueta, tono] (tonos de ClientCatalogs::TONES). Etiquetas con la nomenclatura de SAP ECC /
     * S/4HANA para la oferta (estatus global de tratamiento A/B/C, motivo de rechazo y fin de validez), desde el
     * 16 dic 2026. Las claves guardadas en quotes no cambian.
     *   draft → A «Abierta» (sin tratar: en captura, aún no va al cliente)
     *   sent → «Enviada» (se conserva: SAP no tiene estatus de enviada; en espera de respuesta)
     *   accepted → C «Tratada completamente» (aceptada: genera requisición / pedido)
     *   rejected → «Rechazada» (motivo de rechazo) · expired → «Validez vencida» (pasó «Válido hasta»)
     */
    public const STATUS = [
        'draft' => ['Abierta', 'neu'],
        'sent' => ['Enviada', 'info'],
        'accepted' => ['Tratada completamente', 'ok'],
        'rejected' => ['Rechazada', 'bad'],
        'expired' => ['Validez vencida', 'warn'],
    ];

    /**
     * Garantía (F4 del diseño). Desde el 16 dic 2026 el catálogo vive en quote_warranties (QuoteWarranty, se
     * administra desde la F4); esta lista es la semilla de esa tabla y el respaldo mientras no exista.
     * La regla de guardado (rules(): string max:60) acepta cualquier texto: nuevas garantías y las ya guardadas.
     */
    public const WARRANTIES = [
        '15 días' => '15 días',
        '1 mes' => '1 mes',
        '2 meses' => '2 meses',
        '3 meses' => '3 meses',
        '4 meses' => '4 meses',
        '5 meses' => '5 meses',
        '6 meses' => '6 meses',
        '7 meses' => '7 meses',
        '8 meses' => '8 meses',
        '9 meses' => '9 meses',
        '10 meses' => '10 meses',
        '11 meses' => '11 meses',
        '12 meses' => '12 meses',
        '13 meses' => '13 meses',
        '14 meses' => '14 meses',
        '15 meses' => '15 meses',
        '16 meses' => '16 meses',
        '17 meses' => '17 meses',
        '18 meses' => '18 meses',
        '19 meses' => '19 meses',
        '20 meses' => '20 meses',
        '21 meses' => '21 meses',
        '22 meses' => '22 meses',
        '23 meses' => '23 meses',
        '24 meses' => '24 meses',
        'Sin garantía' => 'Sin garantía',
    ];

    /**
     * Forma de pago (F4 del diseño): texto => anticipo % que implica. Desde el 16 dic 2026 el catálogo vive en
     * quote_payment_terms (QuotePaymentTerm, se administra desde la F4); esta lista son las estándar (antes chips
     * fijos), la semilla de esa tabla y el respaldo mientras no exista. La regla de guardado (rules(): string
     * max:500) acepta cualquier texto: nuevas formas de pago y las ya guardadas.
     */
    public const PAYMENT_TERMS = [
        '100 % anticipado' => 100,
        '50 % de anticipo y 50 % contra entrega' => 50,
        'Crédito a 30 días' => 0,
    ];

    /** Envío: método → [etiqueta, descripción]. Predeterminado: flete propio. */
    public const SHIPPING_METHODS = [
        'almacen' => ['Recoge en almacén', 'El cliente recoge en nuestro almacén'],
        'paqueteria' => ['Paquetería', 'Se envía por paquetería'],
        'flete' => ['Flete propio Equiterm', 'Entrega con unidad propia'],
        'recoleccion' => ['Recolección programada', 'Recolección agendada con el cliente'],
    ];

    public const CARRIERS = [
        'Paquetexpress' => 'Paquetexpress',
        'Estafeta' => 'Estafeta',
        'DHL Express' => 'DHL Express',
        'Castores' => 'Castores (carga)',
    ];

    /** Método de pago SAT. */
    public const SAT_PAYMENT_METHODS = [
        'PUE' => 'Pago en una sola exhibición',
        'PPD' => 'Pago en parcialidades o diferido',
    ];

    /** Forma de pago SAT (las del diseño). */
    public const SAT_PAYMENT_FORMS = [
        '01' => 'Efectivo',
        '02' => 'Cheque nominativo',
        '03' => 'Transferencia electrónica de fondos',
        '04' => 'Tarjeta de crédito',
        '28' => 'Tarjeta de débito',
        '99' => 'Por definir',
    ];

    /** Retención de ISR (%). */
    public const ISR_RATES = [
        '0' => 'Sin retención',
        '1.25' => '1.25 % · RESICO persona moral',
    ];

    public static function statusChip(?string $s): array
    {
        return self::STATUS[$s] ?? [($s ?: '—'), 'neu'];
    }

    /** @return array<string,string> código => descripción */
    public static function cfdiUses(): array
    {
        return SapCatalog::map('cfdi-uses');
    }

    /** @return array<string,string> código => descripción */
    public static function taxRegimes(): array
    {
        return SapCatalog::map('tax-regimes');
    }

    /*
     * Catálogos editables desde la lupa F4 (19 dic 2026, App\Support\SapCatalog). Las constantes de arriba son
     * ahora solo las opciones estándar con que se siembra cada catálogo; la app lee estos métodos.
     */

    /** @return array<string,string> */
    public static function satPaymentMethods(): array
    {
        return SapCatalog::map('sat-payment-methods');
    }

    /** @return array<string,string> */
    public static function satPaymentForms(): array
    {
        return SapCatalog::map('sat-payment-forms');
    }

    /** @return array<string,string> */
    public static function isrRates(): array
    {
        return SapCatalog::map('isr-rates');
    }

    /** @return array<string,string> */
    public static function carriers(): array
    {
        return SapCatalog::map('carriers');
    }

    /** @return array<string,array{0:string,1:?string}> método => [etiqueta, descripción] */
    public static function shippingMethods(bool $activeOnly = true): array
    {
        return SapCatalog::withDescriptions('shipping-methods', $activeOnly);
    }

    private static function fromCheckout(array $options): array
    {
        $out = [];
        foreach ($options as $o) {
            $out[$o['value']] = trim(preg_replace('/^' . preg_quote($o['value'], '/') . '\s*-\s*/', '', $o['label']));
        }

        return $out;
    }

    /**
     * Reglas de los campos nuevos de la cabecera (todos opcionales: el CFDI y el plan de cobro avisan pero no
     * bloquean, decisión D1). Se suman a las reglas de store/update de QuoteController.
     */
    public static function rules(): array
    {
        return [
            'contact_id' => ['nullable', 'integer', 'exists:customer_contacts,id'],
            'discount_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'warranty' => ['nullable', 'string', 'max:60'],
            'quote_origin_id' => \App\Models\QuoteOrigin::tableExists() ? ['nullable', 'integer', 'exists:quote_origins,id'] : ['nullable'],
            'payment_terms' => ['nullable', 'string', 'max:500'],
            'internal_notes' => self::noteRule(self::INTERNAL_NOTES_MAX),
            'cfdi_use' => ['nullable', Rule::in(array_keys(self::cfdiUses()))],
            'tax_regime' => ['nullable', Rule::in(array_keys(self::taxRegimes()))],
            'fiscal_zip' => ['nullable', 'regex:/^\d{5}$/'],
            'sat_payment_method' => ['nullable', Rule::in(array_keys(self::satPaymentMethods()))],
            'sat_payment_form' => ['nullable', Rule::in(array_keys(self::satPaymentForms()))],
            'credit_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'advance_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'shipping_method' => ['nullable', Rule::in(array_keys(self::shippingMethods(false)))],
            'shipping_carrier' => ['nullable', 'string', 'max:40'],
            'shipping_address_id' => ['nullable', 'integer', 'exists:customer_addresses,id'],
            'shipping_cost' => ['nullable', 'numeric', 'min:0'],
            'service_type_id' => ['nullable', 'integer', 'exists:service_types,id'],
            'service_date' => ['nullable', 'date'],
            'service_time' => ['nullable', 'date_format:H:i'],
            'service_duration' => ['nullable', 'string', 'max:20'],
            'technician_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'service_address_id' => ['nullable', 'integer', 'exists:customer_addresses,id'],
            'project_id' => ['nullable', 'integer', 'exists:projects,id'],
            // Cambios de diseño 13 dic: almacén de cabecera y varios técnicos (technician_user_id = el primero).
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'service_technician_ids' => ['nullable', 'array'],
            'service_technician_ids.*' => ['integer', 'distinct', 'exists:users,id'],
            'expected_updated_at' => ['nullable', 'string'],
        ];
    }

    /**
     * Validación de dominio de las notas (16 dic 2026): «Notas para el cliente» (sale en el PDF) y «Notas
     * internas». Solo letras (con acentos y ñ), números, espacios, saltos de línea y la puntuación de uso común;
     * no se aceptan etiquetas HTML, < > { } [ ] \ | ^ ~ ` ni emojis. El mismo juego de caracteres lo filtra
     * quotes-doc.js al escribir (NOTE_CHARS).
     */
    public const NOTES_MAX = 2000;
    public const INTERNAL_NOTES_MAX = 5000;
    public const NOTE_REGEX = '/^[\p{L}\p{M}\p{N}\s.,;:¿?¡!()\-_\/%$"\'@+*=&°#º–—•“”‘’…·×]*$/u';

    public static function noteRule(int $max): array
    {
        return ['nullable', 'string', 'max:' . $max, 'regex:' . self::NOTE_REGEX];
    }

    /** Mensajes en español de las reglas de cabecera (se pasan a validate()). */
    public static function messages(): array
    {
        $chars = 'Solo letras, números, espacios y la puntuación común (. , ; : ¿ ? ¡ ! ( ) - _ / % $ " \' @ + * = & ° #).';

        return [
            'notes.regex' => 'Notas para el cliente: hay caracteres no permitidos. ' . $chars,
            'notes.max' => 'Notas para el cliente: máximo ' . self::NOTES_MAX . ' caracteres.',
            'internal_notes.regex' => 'Notas internas: hay caracteres no permitidos. ' . $chars,
            'internal_notes.max' => 'Notas internas: máximo ' . self::INTERNAL_NOTES_MAX . ' caracteres.',
        ];
    }

    /** Campos nuevos que se guardan tal cual si vienen en el request (los que no vienen no se tocan). */
    public const FIELDS = [
        'contact_id', 'discount_percent', 'warranty', 'payment_terms', 'internal_notes',
        'cfdi_use', 'tax_regime', 'fiscal_zip', 'sat_payment_method', 'sat_payment_form',
        'credit_days', 'advance_percent',
        'shipping_method', 'shipping_carrier', 'shipping_address_id', 'shipping_cost',
        'service_type_id', 'service_date', 'service_time', 'service_duration', 'technician_user_id', 'service_address_id',
        'warehouse_id', 'service_technician_ids', 'quote_origin_id',
    ];

    /** Toma del request solo los campos nuevos presentes; '' → null. */
    public static function extract(\Illuminate\Http\Request $request): array
    {
        $out = [];
        foreach (self::FIELDS as $f) {
            if ($request->exists($f)) {
                $v = $request->input($f);
                $out[$f] = ($v === '' || $v === null) ? null : $v;
            }
        }
        // Sin la migración de orígenes la columna no existe: la cotización se guarda sin ese dato.
        if (array_key_exists('quote_origin_id', $out) && ! \App\Models\QuoteOrigin::tableExists()) {
            unset($out['quote_origin_id']);
        }
        // Varios técnicos: lista de ids enteros sin repetir; technician_user_id (compatibilidad con la vista
        // clásica y «Generar servicio») queda con el primero, o null si la lista viene vacía.
        if (array_key_exists('service_technician_ids', $out)) {
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($out['service_technician_ids'] ?? [])))));
            $out['service_technician_ids'] = $ids;
            $out['technician_user_id'] = $ids[0] ?? null;
        }

        return $out;
    }
}
