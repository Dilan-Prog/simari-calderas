<?php

namespace App\Models;

use App\Services\MercadoPago\MercadoPagoPaymentService;
use App\Support\UploadPath;
use App\Traits\LogsActivity;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Catálogo de métodos de pago del admin (transferencia, efectivo contra
 * entrega, otro). Consumido por el módulo de Carrito/Checkout de la tienda
 * pública (construido en paralelo por otro agente) vía `payment_method_id`
 * en la orden — este modelo no depende de esa tabla.
 *
 * `details` queda libre (JSON) para que tipos futuros (ej. pasarela de
 * pago con tarjeta) guarden sus propios campos sin migración nueva.
 */
class PaymentMethod extends Model
{
    use HasFactory, LogsActivity;

    protected $fillable = [
        'type',
        'name',
        'description',
        'logo_url',
        'is_active',
        'bank_name',
        'clabe',
        'account_number',
        'beneficiary_name',
        'details',
        'channels',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'details' => 'array',
        'channels' => 'array',
    ];

    protected static function logEntityType(): string
    {
        return 'payment_method';
    }

    /** Plazos a meses que se manejan con tarjeta. */
    public const MONTHS = [3, 6, 9, 12, 18];

    public function isMercadoPago(): bool
    {
        return in_array($this->type, ['pasarela', 'digital'], true)
            && ($this->details['processor'] ?? null) === 'mercadopago';
    }

    /** ¿Se ofrece en la tienda en línea? Sin canales definidos (métodos anteriores) cuenta como disponible en todos. */
    public function sellsOnline(): bool
    {
        return empty($this->channels) || in_array('online', $this->channels, true);
    }

    /** ¿El total del pedido (con IVA y envío) está entre el monto mínimo y el máximo? Vacío = sin límite. */
    public function allowsAmount(float $total): bool
    {
        return ($this->min_amount === null || round($total, 2) >= (float) $this->min_amount)
            && ($this->max_amount === null || round($total, 2) <= (float) $this->max_amount);
    }

    /**
     * Métodos que la tienda puede ofrecer: los activos del canal en línea, sin
     * Mercado Pago mientras ninguna de sus dos aplicaciones tenga credenciales.
     * Con $total (checkout) también se respetan los montos mínimo y máximo.
     */
    public static function availableInShop(?float $total = null): Collection
    {
        $mercadoPagoReady = MercadoPagoPaymentService::isReady('api') || MercadoPagoPaymentService::isReady('checkout_pro');

        return static::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get()
            ->filter(fn (self $method) => $method->sellsOnline() && ($total === null || $method->allowsAmount($total)))
            ->reject(fn (self $method) => $method->isMercadoPago() && ! $mercadoPagoReady)
            ->values();
    }

    /** Meses sin intereses marcados en Métodos de Pago, de menor a mayor. Vacío = no se anuncian en la tienda. */
    public function msiMonths(): array
    {
        if (! in_array($this->type, ['pasarela', 'digital'], true)) {
            return [];
        }

        return collect($this->details['msi'] ?? [])->map(fn ($m) => (int) $m)->filter(fn (int $m) => $m > 1)->unique()->sort()->values()->all();
    }

    /**
     * Meses que se muestran en la tienda: [meses => sin intereses?], de menor a mayor.
     * Los de MSI son los marcados; con Mercado Pago los demás también se pueden pagar, con intereses.
     * $acceptsMsi = false (el producto no los acepta): todos salen con intereses.
     */
    public function installmentPlans(bool $acceptsMsi = true): array
    {
        $msi = $acceptsMsi ? $this->msiMonths() : [];
        $months = $this->isMercadoPago() ? array_unique([...$msi, ...self::MONTHS]) : $msi;
        sort($months);

        return array_combine($months, array_map(fn (int $m) => in_array($m, $msi, true), $months));
    }

    public function getLogoUrlAttribute(?string $value): ?string
    {
        return UploadPath::url($value);
    }
}
