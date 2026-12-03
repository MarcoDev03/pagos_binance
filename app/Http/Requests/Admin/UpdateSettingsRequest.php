<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('settings.manage');
    }

    public function rules(): array
    {
        return [
            'system_name' => ['required', 'string', 'max:100'],
            'auto_sync_enabled' => ['nullable', 'boolean'],
            'sync_interval_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'sync_lookback_days' => ['required', 'integer', 'min:1', 'max:180'],
            'spot_symbols' => ['required', 'string', 'max:1000'],
        ];
    }
}
