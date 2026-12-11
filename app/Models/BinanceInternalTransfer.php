<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BinanceInternalTransfer extends Model
{
    public const STATUS_SUCCESS = 'SUCCESS';
    public const STATUS_PENDING = 'PENDING';
    public const STATUS_REJECTED = 'REJECTED';
    public const STATUS_CREDITED_CANNOT_WITHDRAW = 'CREDITED_CANNOT_WITHDRAW';
    public const STATUS_WRONG_DEPOSIT = 'WRONG_DEPOSIT';
    public const STATUS_WAITING_USER_CONFIRM = 'WAITING_USER_CONFIRM';

    protected $fillable = [
        'binance_connection_id',
        'binance_deposit_id',
        'tx_id',
        'verifiable_reference',
        'transfer_type',
        'is_internal',
        'coin',
        'amount',
        'network',
        'address',
        'address_tag',
        'source_address',
        'wallet_type',
        'status_code',
        'status_label',
        'confirm_times',
        'transferred_at',
        'completed_at',
        'used_for_order_id',
        'used_at',
        'raw_data',
    ];

    protected function casts(): array
    {
        return [
            'transfer_type' => 'integer',
            'is_internal' => 'boolean',
            'amount' => 'decimal:8',
            'wallet_type' => 'integer',
            'status_code' => 'integer',
            'transferred_at' => 'datetime',
            'completed_at' => 'datetime',
            'used_at' => 'datetime',
            'raw_data' => 'array',
        ];
    }

    public function binanceConnection(): BelongsTo
    {
        return $this->belongsTo(BinanceConnection::class);
    }

    public function usedForOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'used_for_order_id');
    }

    public function walletLabel(): string
    {
        return match ($this->wallet_type) {
            0 => 'Spot (0)',
            1 => 'Funding (1)',
            default => $this->wallet_type !== null ? 'Wallet ' . $this->wallet_type : '—',
        };
    }

    public function senderDisplay(): string
    {
        if (! empty($this->source_address)) {
            return $this->source_address;
        }

        return 'No informado por Binance';
    }

    public function hasVerifiableReference(): bool
    {
        return ! empty($this->verifiable_reference);
    }

    public function statusDisplayLabel(): string
    {
        return match ($this->status_label) {
            self::STATUS_SUCCESS => 'Exitoso',
            self::STATUS_PENDING => 'Pendiente',
            self::STATUS_REJECTED => 'Rechazado',
            self::STATUS_CREDITED_CANNOT_WITHDRAW => 'Acreditado sin retiro',
            self::STATUS_WRONG_DEPOSIT => 'Depósito erróneo',
            self::STATUS_WAITING_USER_CONFIRM => 'Esperando confirmación',
            default => $this->status_label,
        };
    }

    public function scopeCoinFilter(Builder $query, ?string $coin): Builder
    {
        return $coin ? $query->where('coin', strtoupper(trim($coin))) : $query;
    }

    public function scopeStatusFilter(Builder $query, ?string $status): Builder
    {
        return $status ? $query->where('status_label', strtoupper(trim($status))) : $query;
    }
}
