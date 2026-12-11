<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBinancePaySettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('settings.manage');
    }

    public function rules(): array
    {
        return [
            'binance_pay_id' => ['nullable', 'string', 'max:32', 'regex:/^\d+$/'],
            'qr_image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['nullable', 'boolean'],
            'has_active_toggle' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'binance_pay_id.regex' => 'El identificador de Binance Pay debe contener únicamente dígitos numéricos.',
            'qr_image.image' => 'El archivo del código QR debe ser una imagen válida (PNG, JPG o WEBP).',
        ];
    }
}
