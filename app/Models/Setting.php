<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Setting extends Model
{
    protected $fillable = [
        'key',
        'value',
        'description',
    ];

    public static function getValue(string $key, mixed $default = null): mixed
    {
        $setting = static::query()->where('key', $key)->first();

        return $setting ? $setting->value : $default;
    }

    public static function setValue(string $key, mixed $value, ?string $description = null): self
    {
        $payload = ['value' => is_array($value) ? json_encode($value) : (string) $value];
        if ($description !== null) {
            $payload['description'] = $description;
        }

        return static::query()->updateOrCreate(['key' => $key], $payload);
    }
}
