<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class PaymentSetting extends Model
{
    protected $fillable = [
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

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function current(): ?self
    {
        return static::query()->orderBy('id')->first();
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
