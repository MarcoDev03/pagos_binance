<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class PaymentSetting extends Model
{
    protected $fillable = [
        'user_id',
        'binance_pay_id',
        'qr_image_path',
        'instructions',
        'is_active',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function forUser(?User $user): ?self
    {
        if (! $user) {
            return null;
        }

        return static::forUserId($user->id);
    }

    public static function forUserId(?int $userId): ?self
    {
        if (! $userId) {
            return null;
        }

        return static::query()
            ->where('user_id', $userId)
            ->orderBy('id')
            ->first();
    }

    public static function current(): ?self
    {
        return static::query()
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->first();
    }

    public function hasQrImage(): bool
    {
        return ! empty($this->qr_image_path) && Storage::disk('public')->exists($this->qr_image_path);
    }

    public function hasPayId(): bool
    {
        return ! empty($this->binance_pay_id);
    }
}
