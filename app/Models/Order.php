<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    public const STATUS_PENDIENTE_PAGO = 'PENDIENTE DE PAGO';
    public const STATUS_PENDIENTE_VERIFICACION = 'PENDIENTE DE VERIFICACIÓN';
    public const STATUS_VERIFICANDO = 'VERIFICANDO';
    public const STATUS_PAGO_RECIBIDO = 'PAGO RECIBIDO';
    public const STATUS_VERIFICADO = 'VERIFICADO';
    public const STATUS_COMPLETADO = 'COMPLETADO';
    public const STATUS_RECHAZADO = 'RECHAZADO';
    public const STATUS_CANCELADO = 'CANCELADO';
    public const MAX_VERIFICATION_ATTEMPTS = 3;

    protected $fillable = [
        'order_number',
        'user_id',
        'seller_id',
        'binance_connection_id',
        'total_usdt',
        'currency',
        'status',
        'verification_attempts',
        'max_verification_attempts',
        'submitted_transaction_code',
        'pay_transaction_id',
        'paid_at',
        'verified_at',
        'cancelled_at',
        'verification_notes',
        'admin_result_modal_shown',
    ];

    protected function casts(): array
    {
        return [
            'seller_id' => 'integer',
            'binance_connection_id' => 'integer',
            'verification_attempts' => 'integer',
            'max_verification_attempts' => 'integer',
            'total_usdt' => 'decimal:8',
            'paid_at' => 'datetime',
            'verified_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'admin_result_modal_shown' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    public function binanceConnection(): BelongsTo
    {
        return $this->belongsTo(BinanceConnection::class, 'binance_connection_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payTransaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'pay_transaction_id');
    }

    public function verificationRequests(): HasMany
    {
        return $this->hasMany(PaymentVerificationRequest::class)->latest('id');
    }

    public function latestVerificationRequest(): HasOne
    {
        return $this->hasOne(PaymentVerificationRequest::class)->latestOfMany();
    }

    public function isPaid(): bool
    {
        return in_array($this->status, [self::STATUS_VERIFICADO, self::STATUS_COMPLETADO], true);
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELADO;
    }

    public function maxVerificationAttempts(): int
    {
        return max(1, (int) ($this->max_verification_attempts ?: self::MAX_VERIFICATION_ATTEMPTS));
    }

    public function verificationAttemptsUsed(): int
    {
        return max(0, (int) ($this->verification_attempts ?? 0));
    }

    public function remainingVerificationAttempts(): int
    {
        return max(0, $this->maxVerificationAttempts() - $this->verificationAttemptsUsed());
    }

    public function hasExhaustedVerificationAttempts(): bool
    {
        return ! $this->isPaid() && ($this->isCancelled() || $this->remainingVerificationAttempts() <= 0);
    }

    public function canSubmitVerification(): bool
    {
        return ! $this->isPaid()
            && ! $this->hasExhaustedVerificationAttempts()
            && in_array($this->status, [
                self::STATUS_PENDIENTE_PAGO,
                self::STATUS_PENDIENTE_VERIFICACION,
                self::STATUS_PAGO_RECIBIDO,
                self::STATUS_RECHAZADO,
            ], true);
    }

    public function paymentStatusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_VERIFICADO, self::STATUS_COMPLETADO => 'Verificado',
            self::STATUS_PAGO_RECIBIDO => 'Pago recibido',
            self::STATUS_VERIFICANDO => 'Verificando pago',
            self::STATUS_PENDIENTE_VERIFICACION => match ($this->latestVerificationRequest?->verification_outcome) {
                PaymentVerificationRequest::OUTCOME_NO_PAYMENTS => 'No confirmado (Sin pago)',
                PaymentVerificationRequest::OUTCOME_UNCONFIRMED => 'Pago aún no confirmado',
                default => 'No verificado',
            },
            self::STATUS_RECHAZADO => 'No verificado',
            self::STATUS_CANCELADO => 'Cancelado',
            default => 'Pendiente de pago',
        };
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function scopeVisibleToAdmin(Builder $query, ?User $user): Builder
    {
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        $ownedConnIds = BinanceConnection::ownedIdsFor($user);

        return $query->where(function (Builder $q) use ($user, $ownedConnIds): void {
            $q->where('seller_id', $user->id);

            if ($ownedConnIds->isNotEmpty()) {
                $q->orWhere(function (Builder $sub) use ($ownedConnIds): void {
                    $sub->whereNull('seller_id')
                        ->whereIn('binance_connection_id', $ownedConnIds);
                });
            }

            // Compatibilidad con pedidos heredados/pruebas sin vendedor ni conexión asignada
            $q->orWhere(function (Builder $legacy): void {
                $legacy->whereNull('seller_id')
                    ->whereNull('binance_connection_id');
            });
        });
    }

    public function isVisibleToAdmin(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($this->seller_id !== null) {
            return (int) $this->seller_id === (int) $user->id;
        }

        if ($this->binance_connection_id !== null) {
            return BinanceConnection::ownedIdsFor($user)->contains((int) $this->binance_connection_id);
        }

        return $user->hasPermission('orders.manage');
    }

    /**
     * Resuelve el ID del administrador vendedor desde el pedido o sus productos sin depender de input cliente.
     */
    public function resolveSellerId(): ?int
    {
        if ($this->seller_id !== null) {
            return (int) $this->seller_id;
        }

        if ($this->binance_connection_id !== null) {
            $connUser = BinanceConnection::query()->whereKey($this->binance_connection_id)->value('user_id');
            if ($connUser) {
                return (int) $connUser;
            }
        }

        $this->loadMissing('items.product');
        foreach ($this->items as $item) {
            if ($item->product && $item->product->user_id !== null) {
                return (int) $item->product->user_id;
            }
        }

        return null;
    }
}
