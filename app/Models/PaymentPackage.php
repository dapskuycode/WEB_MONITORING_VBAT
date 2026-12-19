<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentPackage extends Model
{
    use HasFactory;

    protected $fillable = [
        'code', 'name', 'description', 'price', 'type', 'subscription_months',
        'entitlements', 'metadata', 'is_active', 'sort_order', 'original_price', 'access_days',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'original_price' => 'decimal:2',
        'access_days' => 'integer',
        'entitlements' => 'array',
        'metadata' => 'array',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public const TYPES = ['one_time', 'subscription'];

    /**
     * Tipe akses yang diberikan paket ini.
     *
     * @return list<string>
     */
    public function courseTypes(): array
    {
        return array_values(array_filter((array) ($this->entitlements['course_type'] ?? [])));
    }

    /** Paket perpanjangan hanya untuk yang pernah punya akses. */
    public function isRenewalOnly(): bool
    {
        return (bool) ($this->metadata['renewal_only'] ?? false);
    }

    /**
     * Ketentuan yang dibekukan saat transaksi dibuat.
     *
     * @return array{course_types: list<string>, type: string, subscription_months: ?int, access_days: ?int}
     */
    public function terms(): array
    {
        return [
            'course_types' => $this->courseTypes(),
            'type' => $this->type ?? 'one_time',
            'subscription_months' => $this->subscription_months,
            'access_days' => $this->access_days,
        ];
    }

    // ─── Relationships ─────────────────────────────────────────────────

    /**
     * @return HasMany<PaymentTransaction, $this>
     */
    public function transactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class);
    }
}
