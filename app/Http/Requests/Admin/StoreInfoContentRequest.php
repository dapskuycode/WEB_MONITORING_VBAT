<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInfoContentRequest extends FormRequest
{
    public const CATEGORIES = [
        'Pengumuman',
        'Ruang Konsultasi',
        'Lowongan',
        'Magang',
        'Upgrade Kelas Offline',
        'Alumni',
    ];

    public function authorize(): bool
    {
        return $this->user()?->isSuperAdmin() === true;
    }

    public function rules(): array
    {
        return self::baseRules();
    }

    /**
     * Shared with the web panel.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function baseRules(): array
    {
        return [
            'title' => ['required', 'string', 'min:4', 'max:200'],
            'category' => ['required', 'string', Rule::in(self::CATEGORIES)],
            'body' => ['required', 'string', 'min:10', 'max:10000'],
            'is_premium' => ['sometimes', 'boolean'],
            'whatsapp_number' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s]+$/'],
            'cta_label' => ['nullable', 'string', 'max:80'],
            'external_url' => ['nullable', 'string', 'max:500', 'url:https'],
            'image_url' => ['nullable', 'string', 'max:500', 'url:https'],
            'is_featured_popup' => ['sometimes', 'boolean'],
            'publish_now' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Judul informasi wajib diisi.',
            'body.required' => 'Isi informasi wajib diisi.',
            'external_url.url' => 'Tautan eksternal harus menggunakan URL https:// yang valid.',
            'image_url.url' => 'URL gambar harus menggunakan https:// yang valid.',
        ];
    }
}
