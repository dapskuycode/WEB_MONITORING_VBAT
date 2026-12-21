<?php

namespace App\Models;

use App\Services\LmsNotificationService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'recipient_type',
        'recipient_id',
        'type',
        'title',
        'body',
        'deep_link',
        'data',
        'is_read',
        'read_at',
    ];

    /** The app sorts its inbox by category. */
    protected $appends = ['category'];

    protected $casts = [
        'data' => 'array',
        'is_read' => 'boolean',
        'read_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $notification) {
            if (blank($notification->created_at)) {
                $notification->created_at = now();
            }
        });
    }

    public function getCategoryAttribute(): string
    {
        return match (LmsNotificationService::preferenceFor($this->type)) {
            'transaction' => 'transaksi',
            'reminder' => 'pengingat_belajar',
            'forum' => 'forum',
            'promo' => 'promo',
            default => 'sistem',
        };
    }

    public function recipient()
    {
        return $this->morphTo();
    }

    public function scopeForRecipient($query, string $type, int $id)
    {
        return $query->where('recipient_type', $type)->where('recipient_id', $id);
    }

    public function scopeUnread($query)
    {
        return $query->where('is_read', false);
    }

    public function markAsRead(): void
    {
        if (! $this->is_read) {
            $this->update([
                'is_read' => true,
                'read_at' => now(),
            ]);
        }
    }
}
