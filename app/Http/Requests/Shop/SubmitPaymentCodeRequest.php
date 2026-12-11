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
        $maxKb = (int) config('ocr.max_image_kb', 8192);

        return [
            'receipt_image' => [
                'required',
                'file',
                'image',
                'mimes:jpg,jpeg,png',
                'mimetypes:image/jpeg,image/png',
                "max:{$maxKb}",
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'receipt_image.required' => 'Selecciona una captura de pantalla del comprobante de Binance antes de continuar.',
            'receipt_image.file' => 'El comprobante enviado no es un archivo válido.',
            'receipt_image.image' => 'El archivo seleccionado no corresponde a una imagen válida.',
            'receipt_image.mimes' => 'Formato no admitido. Sube únicamente una imagen JPG, JPEG o PNG.',
            'receipt_image.mimetypes' => 'El contenido del archivo no corresponde a una imagen JPG o PNG válida.',
            'receipt_image.max' => 'La captura supera el tamaño máximo permitido.',
        ];
    }
}
