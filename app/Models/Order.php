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
    public const STATUS_VERIFICADO = 'VERIFICADO';
    public const STATUS_RECHAZADO = 'RECHAZADO';

    protected $fillable = [
        'order_number',
        'user_id',
        'total_usdt',
        'currency',
        'status',
        'submitted_transaction_code',
        'pay_transaction_id',
        'paid_at',
        'verified_at',
        'verification_notes',
        'admin_result_modal_shown',
    ];

    protected function casts(): array
    {
        return [
            'total_usdt' => 'decimal:8',
            'paid_at' => 'datetime',
            'verified_at' => 'datetime',
            'admin_result_modal_shown' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
        return $this->status === self::STATUS_VERIFICADO;
    }

    public function canSubmitVerification(): bool
    {
        return in_array($this->status, [self::STATUS_PENDIENTE_PAGO, self::STATUS_PENDIENTE_VERIFICACION, self::STATUS_RECHAZADO], true);
    }

    public function scopeForUser(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }
}
