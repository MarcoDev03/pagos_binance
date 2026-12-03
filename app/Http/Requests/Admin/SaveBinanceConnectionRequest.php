<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveBinanceConnectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('binance.configure');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'api_key' => ['nullable', 'string', 'min:10', 'max:256'],
            'api_secret' => ['nullable', 'string', 'min:10', 'max:256'],
            'pay_api_key' => ['nullable', 'string', 'min:10', 'max:256'],
            'pay_api_secret' => ['nullable', 'string', 'min:10', 'max:256'],
            'environment' => ['required', Rule::in(['production', 'testnet'])],
            'enabled_modules' => ['nullable', 'array'],
            'enabled_modules.*' => [Rule::in(['pay', 'p2p', 'spot', 'wallet'])],
            'enabled' => ['nullable', 'boolean'],
            'clear_api_credentials' => ['nullable', 'boolean'],
            'clear_pay_credentials' => ['nullable', 'boolean'],
        ];
    }
}
