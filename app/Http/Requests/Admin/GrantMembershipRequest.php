<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GrantMembershipRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() === true;
    }

    public function rules(): array
    {
        return [
            'purchase_type' => ['required', 'string', Rule::in(['android', 'iphone', 'bundling', 'manual_alumni'])],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:60'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'purchase_type.required' => 'Jenis paket membership wajib dipilih.',
            'reason.required' => 'Alasan aktivasi manual wajib diisi untuk audit log.',
            'reason.min' => 'Alasan aktivasi minimal 5 karakter.',
        ];
    }
}
