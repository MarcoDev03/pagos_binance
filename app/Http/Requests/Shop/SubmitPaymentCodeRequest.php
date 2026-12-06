<?php

namespace App\Http\Requests\Shop;

use Illuminate\Foundation\Http\FormRequest;

class SubmitPaymentCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('shop.orders.own');
    }

    public function rules(): array
    {
        return [
            'transaction_code' => ['required', 'string', 'min:4', 'max:128', 'regex:/^[A-Za-z0-9_\-]+$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'transaction_code.required' => 'Ingresa el código de transacción (Order ID o transactionId) de Binance Pay.',
            'transaction_code.min' => 'El código de transacción debe tener al menos 4 caracteres.',
            'transaction_code.regex' => 'El código de transacción contiene caracteres no válidos.',
        ];
    }
}
