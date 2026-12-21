<?php

namespace App\Http\Requests\Payment;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateTransactionRequest extends FormRequest
{
    public const ALLOWED_METHODS = [
        'va_bca',
        'va_bni',
        'va_bri',
        'va_mandiri',
        'qris',
        'all',
    ];

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'package_id' => ['required', 'integer', 'exists:payment_packages,id'],
            'payment_method' => ['nullable', 'string', Rule::in(self::ALLOWED_METHODS)],
            'replace_pending' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'package_id.required' => 'Paket belajar wajib dipilih.',
            'package_id.exists' => 'Paket belajar tidak ditemukan.',
            'payment_method.in' => 'Metode pembayaran tidak valid. Pilih VA (BCA/BNI/BRI/Mandiri), QRIS, atau Semua.',
        ];
    }
}
