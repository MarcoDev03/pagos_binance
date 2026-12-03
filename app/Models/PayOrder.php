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
        'product_name',
        'currency',
        'amount',
        'order_status',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:8',
            'paid_at' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function scopeCurrency(Builder $query, ?string $currency): Builder
    {
        return $currency ? $query->where('currency', strtoupper($currency)) : $query;
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return $status ? $query->where('order_status', strtoupper($status)) : $query;
    }
}
