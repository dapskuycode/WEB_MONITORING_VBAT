<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceModel extends Model
{
    use HasFactory;

    protected $fillable = [
        'device_brand_id',
        'series_name',
        'model_name',
        'has_course',
        'has_sparepart',
        'is_latest',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'has_course' => 'boolean',
            'has_sparepart' => 'boolean',
            'is_latest' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(DeviceBrand::class, 'device_brand_id');
    }
}
