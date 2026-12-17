<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'slug',
        'description',
        'price_usdt',
        'currency',
        'image_path',
        'is_active',
        'is_available',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'price_usdt' => 'decimal:8',
            'is_active' => 'boolean',
            'is_available' => 'boolean',
        ];
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeVisibleToAdmin(Builder $query, ?User $user): Builder
    {
        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if (! static::query()->whereNotNull('user_id')->where('user_id', '!=', $user->id)->exists()) {
            return $query->where(fn (Builder $q) => $q->where('user_id', $user->id)->orWhereNull('user_id'));
        }

        return $query->where(fn (Builder $q) => $q->where('user_id', $user->id)->orWhereNull('user_id'));
    }

    public function isOwnedByAdmin(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($this->user_id === null) {
            return $user->hasPermission('products.manage');
        }

        return (int) $this->user_id === (int) $user->id;
    }

    public function resolveSellerId(): ?int
    {
        if ($this->user_id !== null) {
            return (int) $this->user_id;
        }

        $connOwner = BinanceConnection::query()
            ->where('enabled', true)
            ->whereNotNull('user_id')
            ->orderBy('id')
            ->value('user_id');

        if ($connOwner) {
            return (int) $connOwner;
        }

        $psOwner = PaymentSetting::query()
            ->whereNotNull('user_id')
            ->orderBy('id')
            ->value('user_id');

        return $psOwner ? (int) $psOwner : null;
    }

    public function imageUrl(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        return route('compras.products.image', [
            'product' => $this,
            'v' => substr(md5((string) $this->image_path), 0, 10),
        ]);
    }
}
