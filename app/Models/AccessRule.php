<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Aturan akses dan promo yang diatur admin.
 */
class AccessRule extends Model
{
    public const AUDIENCES = [
        'all' => 'Semua pengguna',
        'new_users' => 'Pengguna baru',
        'emails' => 'Daftar email',
        'registered_before' => 'Akun terdaftar sebelum tanggal',
    ];

    public const BENEFITS = [
        'free' => 'Akses gratis',
        'percent' => 'Diskon (%)',
        'amount' => 'Potongan (Rp)',
    ];

    protected $fillable = [
        'name', 'audience', 'audience_date', 'course_types', 'benefit', 'benefit_value', 'period_mode',
        'starts_at', 'ends_at', 'duration_days', 'duration_from', 'offer_renewal', 'is_active', 'activated_at', 'deactivated_at',
    ];

    protected $casts = [
        'audience_date' => 'date',
        'course_types' => 'array',
        'benefit_value' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'duration_days' => 'integer',
        'offer_renewal' => 'boolean',
        'is_active' => 'boolean',
        'activated_at' => 'datetime',
        'deactivated_at' => 'datetime',
    ];

    /**
     * @return HasMany<AccessRuleEmail, $this>
     */
    public function emails(): HasMany
    {
        return $this->hasMany(AccessRuleEmail::class);
    }

    protected static function booted(): void
    {
        // Free access of a switched-off rule ends at the switch, so later edits must not move that moment.
        static::saving(function (AccessRule $rule) {
            if ($rule->isDirty('is_active')) {
                $rule->deactivated_at = $rule->is_active ? null : now();
            }
        });
    }

    public function covers(string $type): bool
    {
        return empty($this->course_types) || in_array($type, $this->course_types, true);
    }
}
