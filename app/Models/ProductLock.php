<?php

namespace App\Models;

use App\Support\ActivityContext;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Bloqueo completo de edición de un producto (ficha v2, fase 6).
 *
 * Vigente mientras haya latido en los últimos 2 min (pestaña abierta) y actividad del usuario en los
 * últimos 30 min. ProductController::update responde 423 si otro usuario lo tiene vigente, salvo para
 * la app móvil, la API, importaciones, lotes y procesos del sistema (nunca se bloquean).
 */
class ProductLock extends Model
{
    public const HEARTBEAT_TTL = 120;      // segundos sin latido → la pestaña se cerró
    public const IDLE_TTL = 1800;          // segundos sin actividad del usuario

    protected $table = 'product_locks';
    protected $primaryKey = 'product_id';
    public $incrementing = false;
    public $timestamps = false;

    protected $fillable = ['product_id', 'user_id', 'acquired_at', 'heartbeat_at', 'activity_at', 'tab'];

    protected $casts = [
        'acquired_at'  => 'datetime',
        'heartbeat_at' => 'datetime',
        'activity_at'  => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function available(): bool
    {
        static $ok = null;

        return $ok ??= Schema::hasTable('product_locks');
    }

    public function isLive(): bool
    {
        $now = Carbon::now();

        return $this->heartbeat_at && $this->heartbeat_at->gte($now->copy()->subSeconds(self::HEARTBEAT_TTL))
            && (!$this->activity_at || $this->activity_at->gte($now->copy()->subSeconds(self::IDLE_TTL)));
    }

    /** Bloqueo vigente de OTRO usuario, o null. */
    public static function heldByOther(int $productId, ?int $userId): ?self
    {
        if (!self::available()) {
            return null;
        }
        $lock = self::with('user:id,first_name,last_name')->find($productId);
        if (!$lock || !$lock->isLive() || ($userId && (int) $lock->user_id === (int) $userId)) {
            return null;
        }

        return $lock;
    }

    /** Toma o renueva el bloqueo para $userId si está libre (o vencido, o ya es suyo). Devuelve el bloqueo de otro si no se pudo. */
    public static function acquire(int $productId, int $userId, ?string $tab = null): ?self
    {
        if (!self::available()) {
            return null;
        }
        if ($other = self::heldByOther($productId, $userId)) {
            return $other;
        }
        $now = Carbon::now();
        $lock = self::find($productId);
        if ($lock && (int) $lock->user_id === $userId && $lock->isLive()) {
            $lock->fill(['heartbeat_at' => $now, 'activity_at' => $now, 'tab' => $tab ?? $lock->tab])->save();
        } else {
            self::updateOrCreate(['product_id' => $productId], [
                'user_id' => $userId, 'acquired_at' => $now, 'heartbeat_at' => $now, 'activity_at' => $now, 'tab' => $tab,
            ]);
        }

        return null;
    }

    public function holderName(): string
    {
        $u = $this->user;

        return $u ? trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')) ?: ($u->email ?? 'Otro usuario') : 'Otro usuario';
    }

    /** Datos para la pantalla (diálogo, aviso y consulta de estatus). */
    public function describe(): array
    {
        $tabs = \App\Http\Controllers\Backend\ProductsV2\FichaController::TABS;

        return [
            'locked'      => true,
            'user_id'     => (int) $this->user_id,
            'by'          => $this->holderName(),
            'since'       => optional($this->acquired_at)->format('H:i'),
            'since_iso'   => optional($this->acquired_at)->toIso8601String(),
            'tab'         => $this->tab ? ($tabs[$this->tab] ?? $this->tab) : null,
            'activity'    => optional($this->activity_at ?? $this->heartbeat_at)->diffForHumans(),
            'idle_minutes' => (int) (self::IDLE_TTL / 60),
        ];
    }

    /**
     * Respuesta 423 para ProductController::update cuando otro usuario tiene el bloqueo vigente.
     * Solo aplica a guardados del panel con sesión (rutas admin/*); la app móvil (sub-petición
     * /movil/panel, origen «app»), la API, importación, lote y sistema nunca se bloquean.
     */
    public static function conflictResponse(Products $product, Request $request)
    {
        if (!self::available() || !$request->is('admin/*')) {
            return null;
        }
        $source = class_exists(ActivityContext::class) ? ActivityContext::source() : 'panel';
        if (in_array($source, ['app', 'api', 'sistema', 'importacion', 'lote'], true)) {
            return null;
        }
        $userId = auth()->id();
        if (!$userId) {
            return null;
        }
        $lock = self::heldByOther((int) $product->id, (int) $userId);
        if (!$lock) {
            return null;
        }

        $message = $lock->holderName() . ' está editando este producto desde las ' . optional($lock->acquired_at)->format('H:i')
            . '. No se guardó para no sobrescribir su trabajo.';
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'lock' => $lock->describe()], 423);
        }

        return back()->withInput()->with('error', $message);
    }
}
