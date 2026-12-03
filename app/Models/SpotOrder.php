<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SpotOrder extends Model
{
    protected $fillable = [
        'transaction_id',
        'symbol',
        'order_id_external',
        'order_type',
        'side',
        'price',
        'quantity',
        'executed_quantity',
        'commission',
        'order_status',
        'order_time',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:8',
            'quantity' => 'decimal:8',
            'executed_quantity' => 'decimal:8',
            'commission' => 'decimal:8',
            'order_time' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function scopeSymbol(Builder $query, ?string $symbol): Builder
    {
        return $symbol ? $query->where('symbol', strtoupper($symbol)) : $query;
    }

    public function scopeSide(Builder $query, ?string $side): Builder
    {
        return $side ? $query->where('side', strtoupper($side)) : $query;
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return $status ? $query->where('order_status', strtoupper($status)) : $query;
    }
}
