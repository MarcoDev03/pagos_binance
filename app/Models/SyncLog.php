<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SyncLog extends Model
{
    public const UPDATED_AT = null;

    /** @var array<int, string> */
    public array $liveExternalIds = [];

    public const STATUS_RUNNING = 'running';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'binance_connection_id',
        'module',
        'started_at',
        'finished_at',
        'status',
        'records_found',
        'records_inserted',
        'records_updated',
        'records_skipped',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'created_at' => 'datetime',
            'records_found' => 'integer',
            'records_inserted' => 'integer',
            'records_updated' => 'integer',
            'records_skipped' => 'integer',
        ];
    }

    public function binanceConnection(): BelongsTo
    {
        return $this->belongsTo(BinanceConnection::class);
    }

    public function scopeModule(Builder $query, ?string $module): Builder
    {
        return $module ? $query->where('module', $module) : $query;
    }

    public function scopeStatus(Builder $query, ?string $status): Builder
    {
        return $status ? $query->where('status', $status) : $query;
    }
}
