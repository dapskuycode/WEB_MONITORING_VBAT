<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class HelpFaq extends Model
{
    use HasFactory;

    protected $fillable = [
        'category',
        'question',
        'answer',
        'sort_order',
        'is_active',
    ];

    /**
     * Shared by the API and the web panel.
     *
     * @return array<string, array<int, string>>
     */
    public static function rules(): array
    {
        return [
            'category' => ['nullable', 'string', 'max:60'],
            'question' => ['required', 'string', 'min:5', 'max:300'],
            'answer' => ['required', 'string', 'min:10', 'max:5000'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
