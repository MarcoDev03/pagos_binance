<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayOrder extends Model
{
    protected $fillable = [
        'transaction_id',
        'merchant_trade_no',
        'prepay_id',
        'transaction_id_external',
        'order_type',
        'product_name',
        'payer_name',
        'payer_identifier',
        'receiver_name',
        'receiver_identifier',
        'currency',
        'wallet_type',
        'amount',
        'total_payment_fee',
        'note',
        'extra_info',
        'order_status',
        'paid_at',
        'used_for_order_id',
        'used_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:8',
            'total_payment_fee' => 'decimal:8',
            'extra_info' => 'array',
            'paid_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function usedForOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'used_for_order_id');
    }

    public function payerNameDisplay(): string
    {
        return $this->payer_name ?: ($this->payer_identifier ?: '—');
    }

    public function payerIdDisplay(): string
    {
        return $this->payer_identifier ?: '—';
    }

    public function receiverNameDisplay(): string
    {
        return $this->receiver_name ?: ($this->receiver_identifier ?: '—');
    }

    public function receiverIdDisplay(): string
    {
        return $this->receiver_identifier ?: '—';
    }

    public function payerDisplay(): string
    {
        if (! $this->payer_name && ! $this->payer_identifier) {
            return '—';
        }

        if ($this->payer_name && $this->payer_identifier) {
            return "{$this->payer_name} ({$this->payer_identifier})";
        }

        return $this->payer_name ?: (string) $this->payer_identifier;
    }

    public function receiverDisplay(): string
    {
        if (! $this->receiver_name && ! $this->receiver_identifier) {
            return '—';
        }

        if ($this->receiver_name && $this->receiver_identifier) {
            return "{$this->receiver_name} ({$this->receiver_identifier})";
        }

        return $this->receiver_name ?: (string) $this->receiver_identifier;
    }

    public function scopeCurrency(Builder $query, ?string $currency): Builder
    {
        return $currency ? $query->where('currency', strtoupper($currency)) : $query;
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return $status ? $query->where('order_status', strtoupper($status)) : $query;
    }

    public function scopeOrderType(Builder $query, ?string $orderType): Builder
    {
        return $orderType ? $query->where('order_type', strtoupper($orderType)) : $query;
    }
}
