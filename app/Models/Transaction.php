<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Transaction extends Model
{
    public const MODULE_PAY = 'pay';
    public const MODULE_P2P = 'p2p';
    public const MODULE_SPOT = 'spot';
    public const MODULE_WALLET = 'wallet';

    public const STATUS_COMPLETED = 'COMPLETED';
    public const STATUS_PENDING = 'PENDING';
    public const STATUS_CANCELLED = 'CANCELLED';
    public const STATUS_FAILED = 'FAILED';

    protected $fillable = [
        'binance_connection_id',
        'asset_id',
        'module',
        'external_id',
        'order_number',
        'transaction_type',
        'direction',
        'amount',
        'price',
        'total',
        'fiat_currency',
        'fiat_amount',
        'fee',
        'status',
        'transaction_date',
        'completed_at',
        'raw_data',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:8',
            'price' => 'decimal:8',
            'total' => 'decimal:8',
            'fiat_amount' => 'decimal:8',
            'fee' => 'decimal:8',
            'transaction_date' => 'datetime',
            'completed_at' => 'datetime',
            'raw_data' => 'array',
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

    public function p2pOrder(): HasOne
    {
        return $this->hasOne(P2POrder::class);
    }

    public function payOrder(): HasOne
    {
        return $this->hasOne(PayOrder::class);
    }

    public function spotOrder(): HasOne
    {
        return $this->hasOne(SpotOrder::class);
    }

    public function walletMovement(): HasOne
    {
        return $this->hasOne(WalletMovement::class);
    }

    public function linkedOrder(): HasOne
    {
        return $this->hasOne(Order::class, 'pay_transaction_id');
    }

    public function scopeModule(Builder $query, ?string $module): Builder
    {
        return $module ? $query->where('module', $module) : $query;
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return $status ? $query->where('status', $status) : $query;
    }

    public function scopeTransactionType(Builder $query, ?string $type): Builder
    {
        return $type ? $query->where('transaction_type', $type) : $query;
    }

    public function scopeAssetSymbol(Builder $query, ?string $symbol): Builder
    {
        if (! $symbol) {
            return $query;
        }

        return $query->whereHas('asset', fn (Builder $q) => $q->where('symbol', strtoupper($symbol)));
    }

    public function scopeDateBetween(Builder $query, ?string $from, ?string $to): Builder
    {
        if ($from) {
            $query->where('transaction_date', '>=', $from.' 00:00:00');
        }
        if ($to) {
            $query->where('transaction_date', '<=', $to.' 23:59:59');
        }

        return $query;
    }

    public function scopeSearch(Builder $query, ?string $search): Builder
    {
        if (! $search) {
            return $query;
        }

        $term = '%'.trim($search).'%';

        return $query->where(function (Builder $q) use ($term) {
            $q->where('external_id', 'like', $term)
                ->orWhere('order_number', 'like', $term)
                ->orWhere('transaction_type', 'like', $term)
                ->orWhereHas('asset', fn (Builder $aq) => $aq->where('symbol', 'like', $term));
        });
    }
}
