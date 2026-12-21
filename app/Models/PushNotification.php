<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PushNotification extends Model
{
    protected $fillable = [
        'sponsor_id',
        'title',
        'message',
        'deep_link',
        'image_url',
        'target_audience',
        'kind',
        'scheduled_at',
        'sent_at',
        'status',
        'success_count',
        'failure_count',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'sent_at' => 'datetime',
        'success_count' => 'integer',
        'failure_count' => 'integer',
    ];

    /**
     * @return BelongsTo<Sponsor, $this>
     */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class);
    }

    /** A sponsor message is always a promo; the admin chooses between promo and announcement. */
    public function eventType(): string
    {
        return $this->sponsor_id !== null || $this->kind === 'promo' ? 'broadcast_promo' : 'broadcast_announcement';
    }
}
