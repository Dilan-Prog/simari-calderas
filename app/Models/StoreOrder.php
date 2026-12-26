<?php

namespace App\Models;

use App\Traits\LogsActivity;
use App\Services\MercadoPago\MercadoPagoPaymentService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Pedido generado por el checkout de la tienda pública (carrito ->
 * finalizar-pedido). Tabla independiente de la "orders" huérfana legado
 * (2026_04_19_*, sin modelo/controller/ruta) — no relacionadas.
 */
class StoreOrder extends Model
{
    use LogsActivity;

    /** El siguiente cambio de estatus no avisa por correo (no se guarda). Ver App\Actions\ReturnStoreOrderToCart. */
    public bool $skipStatusEmail = false;

    protected $fillable = [
        'order_number',
        'customer_id',
        'contact_name',
        'contact_email',
        'contact_phone',
        'shipping_address_line1',
        'shipping_address_line2',
        'shipping_reference',
        'shipping_city',
        'shipping_state',
        'shipping_postal_code',
        'shipping_country',
        'payment_method_id',
        'subtotal',
        'shipping_total',
        'shipping_pending_quote',
        'discount_total',
        'tax_total',
        'total',
        'currency',
        'status',
        'terms_accepted_at',
        'notes',
        'requires_invoice',
        'rfc',
        'uso_cfdi',
        'razon_social',
        'regimen_fiscal',
        'cp_fiscal',
        'tax_certificate_path',
    ];

    protected $casts = [
        'terms_accepted_at' => 'datetime',
        'requires_invoice'  => 'boolean',
        'shipping_pending_quote' => 'boolean',
    ];

    protected static function logEntityType(): string
    {
        return 'store_order';
    }

    // RFC y la ruta del archivo fiscal no se guardan en la bitácora — mismo
    // criterio que Customer.password_hash / ServiceReport.signature_data.
    protected static function logExcept(): array
    {
        return ['rfc', 'tax_certificate_path'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(StoreOrderItem::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(StoreOrderStatusLog::class)->orderByDesc('created_at');
    }

    public function shipment(): HasOne
    {
        return $this->hasOne(Shipment::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(MercadoPagoPayment::class)->orderBy('charge_group');
    }

    /**
     * ¿El cliente puede (volver a) pagar este pedido en Mercado Pago? No si ya
     * inició un pago que se completa después (OXXO/SPEI, "action_required"):
     * ofrecerle pagar otra vez lo cobraría dos veces.
     */
    public function canRetryCheckoutPro(): bool
    {
        $payment = $this->payments->first();
        $last = $payment?->raw_last_response ?? [];

        return $this->status === 'pendiente_pago'
            && $this->payments->count() === 1
            && in_array($payment->status, ['pending', 'rejected', 'cancelled'], true)
            && (($last['status'] ?? null) !== 'action_required' || ($last['status_detail'] ?? null) === 'waiting_retry')
            && MercadoPagoPaymentService::isReady('checkout_pro');
    }

    /** El cliente ya inició un pago que se completa después: ficha de OXXO/SPEI o cobro en revisión. */
    public function isAwaitingPayment(): bool
    {
        return $this->payments->contains(function ($payment) {
            $last = $payment->raw_last_response ?? [];

            return in_array($payment->status, ['authorized', 'in_process'], true)
                || (($last['status'] ?? null) === 'action_required' && ($last['status_detail'] ?? null) !== 'waiting_retry');
        });
    }

    /** Datos de envío y factura del pedido, como los guarda el checkout en session('checkout.shipping'). */
    public function checkoutShipping(): array
    {
        return $this->only([
            'contact_name', 'contact_email', 'contact_phone',
            'shipping_address_line1', 'shipping_address_line2', 'shipping_reference',
            'shipping_city', 'shipping_state', 'shipping_postal_code',
            'requires_invoice', 'rfc', 'uso_cfdi', 'razon_social', 'regimen_fiscal', 'cp_fiscal', 'tax_certificate_path',
        ]);
    }

    // Folio "PW-YYYY-XXXX" ("Pedido Web") — mismo patrón que
    // SalesOrder::generateOrderNumber() (PED-YYYY-XXXX), prefijo distinto
    // para no confundir pedidos web con pedidos capturados por el admin.
    public static function generateOrderNumber(): string
    {
        $year = date('Y');
        $last = static::whereYear('created_at', $year)->max('order_number');
        $seq  = $last ? (intval(substr($last, -4)) + 1) : 1;

        return 'PW-' . $year . '-' . str_pad($seq, 4, '0', STR_PAD_LEFT);
    }
}
