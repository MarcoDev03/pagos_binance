<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountBalance extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'binance_connection_id',
        'asset_id',
        'free_balance',
        'locked_balance',
        'total_balance',
        'snapshot_at',
    ];

    protected function casts(): array
    {
        return [
            'free_balance' => 'decimal:8',
            'locked_balance' => 'decimal:8',
            'total_balance' => 'decimal:8',
            'snapshot_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    public function binanceConnection(): BelongsTo
    {
        return $this->belongsTo(BinanceConnection::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }
}
