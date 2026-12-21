<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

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

    /** One place for the status change and its audit row; used by the API and the web panel. */
    public function moderate(string $status, User $actor, ?string $reason): void
    {
        $before = $this->only(['verification_status', 'verified_by', 'verified_at']);

        DB::transaction(function () use ($status, $actor, $reason, $before) {
            $this->fill([
                'verification_status' => $status,
                'verified_by' => $status === 'approved' ? $actor->id : null,
                'verified_at' => $status === 'approved' ? now() : null,
            ])->save();

            AdminAuditLog::create([
                'action' => 'alumni_shop.moderated',
                'actor_type' => User::class,
                'actor_id' => $actor->id,
                'target_type' => self::class,
                'target_id' => $this->id,
                'before_state' => $before,
                'after_state' => $this->only(['verification_status', 'verified_by', 'verified_at']),
                'reason' => $reason ?? 'Moderated by super_admin',
                'ip_address' => request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 255),
            ]);
        });
    }

    public function scopePublicDirectory($query)
    {
        return $query->where('is_public_opt_in', true)
            ->where('verification_status', 'approved');
    }
}
