<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AlumniShop extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'shop_name',
        'address',
        'city_name',
        'province_id',
        'city_id',
        'whatsapp_number',
        'specialties',
        'is_public_opt_in',
        'verification_status',
        'verified_by',
        'verified_at',
    ];

    protected function casts(): array
    {
        return [
            'specialties' => 'array',
            'is_public_opt_in' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopePublicDirectory($query)
    {
        return $query->where('is_public_opt_in', true)
            ->where('verification_status', 'approved');
    }
}
