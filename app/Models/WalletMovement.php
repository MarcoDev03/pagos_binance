<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WalletMovement extends Model
{
    public const TYPE_DEPOSIT = 'DEPOSIT';
    public const TYPE_WITHDRAWAL = 'WITHDRAWAL';
    public const TYPE_TRANSFER = 'TRANSFER';

    protected $fillable = [
        'transaction_id',
        'movement_type',
        'coin',
        'amount',
        'network',
        'address',
        'txid',
        'wallet_type',
        'movement_status',
        'created_at_external',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:8',
            'created_at_external' => 'datetime',
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function scopeMovementType(Builder $query, ?string $type): Builder
    {
        return $type ? $query->where('movement_type', strtoupper($type)) : $query;
    }

    public function scopeCoin(Builder $query, ?string $coin): Builder
    {
        return $coin ? $query->where('coin', strtoupper($coin)) : $query;
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return $status ? $query->where('movement_status', strtoupper($status)) : $query;
    }
}
