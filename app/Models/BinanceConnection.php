<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class BinanceConnection extends Model
{
    public const STATUS_UNCONFIGURED = 'unconfigured';
    public const STATUS_CONNECTED = 'connected';
    public const STATUS_ERROR = 'error';
    public const STATUS_DISABLED = 'disabled';

    public const ENV_PRODUCTION = 'production';
    public const ENV_TESTNET = 'testnet';

    protected $fillable = [
        'user_id',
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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

    public function isOwnedBy(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($this->user_id !== null) {
            return (int) $this->user_id === (int) $user->id;
        }

        // Compatibilidad únicamente con filas heredadas/pruebas sin propietario asignado
        return $user->hasAnyPermission([
            'binance.configure',
            'binance.test',
            'sync.run',
            'pay.view',
            'binance.internal.view',
        ]);
    }

    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if (static::query()->where('user_id', $user->id)->exists()) {
            return $query->where('user_id', $user->id);
        }

        // Si existen filas sin user_id (ej. pruebas unitarias previas sin propietario), permitir solo si el sistema
        // aún no tiene otras conexiones asignadas a otro usuario o si es lector sin permiso de configurar.
        if (! static::query()->whereNotNull('user_id')->exists()) {
            return $query->whereNull('user_id');
        }

        return $query->where('user_id', $user->id);
    }

    /**
     * @return Collection<int, int>
     */
    public static function ownedIdsFor(?User $user): Collection
    {
        return static::query()->visibleTo($user)->pluck('id');
    }

    public static function resolveForUser(?User $user, bool $createIfAdmin = false): ?self
    {
        if (! $user) {
            return null;
        }

        $owned = static::query()
            ->where('user_id', $user->id)
            ->orderByDesc('enabled')
            ->orderBy('id')
            ->first();

        if ($owned) {
            return $owned;
        }

        // Compatibilidad con registros sin user_id únicamente cuando no se oculta una conexión de otro administrador
        if (! static::query()->whereNotNull('user_id')->exists()) {
            $unowned = static::query()
                ->whereNull('user_id')
                ->orderByDesc('enabled')
                ->orderBy('id')
                ->first();

            if ($unowned) {
                return $unowned;
            }
        }

        if ($createIfAdmin && $user->hasPermission('binance.configure')) {
            return static::query()->create([
                'user_id' => $user->id,
                'name' => 'Conexión Binance — ' . $user->name,
                'environment' => config('binance.default_environment', self::ENV_PRODUCTION),
                'enabled_modules' => ['pay', 'p2p', 'spot', 'wallet'],
                'enabled' => false,
                'connection_status' => self::STATUS_UNCONFIGURED,
            ]);
        }

        return null;
    }
}
