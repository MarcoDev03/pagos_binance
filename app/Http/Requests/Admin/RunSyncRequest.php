<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RunSyncRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('sync.run');
    }

    public function rules(): array
    {
        return [
            'connection_id' => ['required', 'integer', 'exists:binance_connections,id'],
            'modules' => ['required', 'array', 'min:1'],
            'modules.*' => [Rule::in(['binance_internal', 'balances', 'pay', 'p2p', 'spot', 'wallet'])],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'execution_mode' => ['nullable', Rule::in(['queue', 'sync'])],
        ];
    }
}
