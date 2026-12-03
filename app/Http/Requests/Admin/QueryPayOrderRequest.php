<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class QueryPayOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasPermission('pay.view');
    }

    public function rules(): array
    {
        return [
            'merchant_trade_no' => ['nullable', 'string', 'max:128', 'required_without:prepay_id'],
            'prepay_id' => ['nullable', 'string', 'max:128', 'required_without:merchant_trade_no'],
        ];
    }

    public function messages(): array
    {
        return [
            'merchant_trade_no.required_without' => 'Indica el Merchant Trade No o el Prepay ID para consultar la orden en Binance Pay.',
            'prepay_id.required_without' => 'Indica el Prepay ID o el Merchant Trade No para consultar la orden en Binance Pay.',
        ];
    }
}
