<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BinanceConnection extends Model
{
    public const STATUS_UNCONFIGURED = 'unconfigured';
    public const STATUS_CONNECTED = 'connected';
    public const STATUS_ERROR = 'error';
    public const STATUS_DISABLED = 'disabled';

    public const ENV_PRODUCTION = 'production';
    public const ENV_TESTNET = 'testnet';

    protected $fillable = [
        'name',
        'api_key',
        'api_secret_encrypted',
        'pay_api_key',
        'pay_api_secret_encrypted',
        'environment',
        'enabled_modules',
        'enabled',
        'connection_status',
        'last_error',
        'last_connection_at',
    ];

    protected $hidden = [
        'api_key',
        'api_secret_encrypted',
        'pay_api_key',
        'pay_api_secret_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'api_secret_encrypted' => 'encrypted',
            'pay_api_key' => 'encrypted',
            'pay_api_secret_encrypted' => 'encrypted',
            'enabled_modules' => 'array',
            'enabled' => 'boolean',
            'last_connection_at' => 'datetime',
        ];
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function accountBalances(): HasMany
    {
        return $this->hasMany(AccountBalance::class);
    }

    public function syncLogs(): HasMany
    {
        return $this->hasMany(SyncLog::class);
    }

    public function hasCredentials(): bool
    {
        return ! empty($this->api_key) && ! empty($this->api_secret_encrypted);
    }

    public function hasPayMerchantCredentials(): bool
    {
        return ! empty($this->pay_api_key) && ! empty($this->pay_api_secret_encrypted);
    }

    public function hasModuleEnabled(string $module): bool
    {
        if (! $this->enabled) {
            return false;
        }

        $modules = $this->enabled_modules ?? ['pay', 'p2p', 'spot', 'wallet'];

        return in_array($module, $modules, true);
    }

    public function maskedApiKey(): string
    {
        return $this->maskValue($this->api_key);
    }

    public function maskedPayApiKey(): string
    {
        return $this->maskValue($this->pay_api_key);
    }

    private function maskValue(?string $value): string
    {
        if (empty($value)) {
            return 'No configurada';
        }

        $len = strlen($value);
        if ($len <= 8) {
            return str_repeat('*', $len);
        }

        return substr($value, 0, 4).str_repeat('*', 12).substr($value, -4);
    }

    public function scopeEnabled($query)
    {
        return $query->where('enabled', true);
    }
}
