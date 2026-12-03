<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class P2POrder extends Model
{
    protected $table = 'p2p_orders';

    protected $fillable = [
        'transaction_id',
        'order_number',
        'trade_type',
        'asset',
        'fiat',
        'amount',
        'unit_price',
        'total_price',
        'payment_method',
        'counterparty_reference',
        'order_status',
        'created_at_external',
        'completed_at_external',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:8',
            'unit_price' => 'decimal:8',
            'total_price' => 'decimal:8',
            'created_at_external' => 'datetime',
            'completed_at_external' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function scopeTradeType(Builder $query, ?string $tradeType): Builder
    {
        return $tradeType ? $query->where('trade_type', strtoupper($tradeType)) : $query;
    }

    public function scopeAsset(Builder $query, ?string $asset): Builder
    {
        return $asset ? $query->where('asset', strtoupper($asset)) : $query;
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return $status ? $query->where('order_status', strtoupper($status)) : $query;
    }
}
