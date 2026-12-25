<?php

namespace App\Models;

use App\Services\AdminNotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Campaign extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        // REQ-ANA-02: fire admin notification when sponsor creates/edits a campaign
        static::created(function (self $campaign) {
            app(AdminNotificationService::class)->notify(
                type: 'campaign.created',
                title: 'New campaign created',
                body: "Campaign #{$campaign->id} ({$campaign->title}) was created.",
                actorType: 'sponsor',
                actorId: $campaign->sponsor_id,
                targetType: 'campaign',
                targetId: $campaign->id,
                deepLink: "/admin/campaigns/{$campaign->id}",
            );
        });

        static::updated(function (self $campaign) {
            app(AdminNotificationService::class)->notify(
                type: 'campaign.edited',
                title: 'Campaign edited',
                body: "Campaign #{$campaign->id} ({$campaign->title}) was edited.",
                actorType: 'sponsor',
                actorId: $campaign->sponsor_id,
                targetType: 'campaign',
                targetId: $campaign->id,
                deepLink: "/admin/campaigns/{$campaign->id}",
            );
        });
    }

    protected $fillable = [
        'sponsor_id',
        'title',
        'placement_type',
        'media_path',
        'media_type',
        'thumbnail_path',
        'target_url',
        'description',
        'daily_limit',
        'weight',
        'start_date',
        'end_date',
        'status',
        'is_active',
        'rejection_reason',
    ];

    /** BUG-009: fields shown to end users; changing any of them needs admin re-approval. */
    public const CONTENT_FIELDS = ['title', 'media_path', 'media_type', 'thumbnail_path', 'target_url', 'description'];

    /**
     * BUG-009: call after fill() and before save() on sponsor edits. Sends an approved/active/paused
     * campaign back to pending when a content field changed. Admin edits must not call this.
     * Paused counts too: it is shown publicly as fallback and can be resumed (BUG-034).
     */
    public function markForReReviewIfContentChanged(): bool
    {
        if (! in_array($this->getOriginal('status'), ['approved', 'active', 'paused'], true)) {
            return false;
        }

        // Cast to string so a form's '' over a stored null is not counted as a change.
        $changed = collect(self::CONTENT_FIELDS)->contains(
            fn (string $field) => $this->isDirty($field) && (string) $this->getOriginal($field) !== (string) $this->getAttribute($field)
        );

        if ($changed) {
            $this->status = 'pending';
            $this->rejection_reason = null;
        }

        return $changed;
    }

    protected $casts = [
        'daily_limit' => 'integer',
        'weight' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    /**
     * @return BelongsTo<Sponsor, $this>
     */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class);
    }

    /**
     * @return HasMany<CampaignLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(CampaignLog::class);
    }

    /**
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereIn('status', ['active', 'approved']);
    }

    /**
     * Scope: campaign yang aktif saat ini (status=active DAN dalam rentang tanggal).
     * Digunakan oleh endpoint publik Flutter.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeActive(Builder $query): Builder
    {
        $today = now()->toDateString();

        return $query->published()
            ->whereHas('sponsor', fn ($q) => $q->where('is_active', true))
            ->where(function ($q) use ($today) {
                $q->whereNull('start_date')->orWhereDate('start_date', '<=', $today);
            })
            ->where(function ($q) use ($today) {
                $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today);
            });
    }

    /**
     * Scope: campaign dalam status draft/paused (untuk admin review).
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeInDraft(Builder $query): Builder
    {
        return $query->whereIn('status', ['draft', 'paused']);
    }

    public function getViewsCountAttribute(): int
    {
        return $this->logs()->where('event_type', 'view')->count();
    }

    public function getClicksCountAttribute(): int
    {
        return $this->logs()->where('event_type', 'click')->count();
    }

    public function getCtrAttribute(): float
    {
        $views = $this->views_count;
        if ($views === 0) {
            return 0.0;
        }

        return round(($this->clicks_count / $views) * 100, 2);
    }

    public function getMediaUrlAttribute(): string
    {
        if (! $this->media_path) {
            return '';
        }
        if (str_starts_with($this->media_path, 'http')) {
            return $this->media_path;
        }
        if (str_starts_with($this->media_path, 'assets/')) {
            return asset($this->media_path);
        }

        return asset('storage/'.$this->media_path);
    }

    public function getThumbnailUrlAttribute(): string
    {
        if ($this->thumbnail_path) {
            if (str_starts_with($this->thumbnail_path, 'http')) {
                return $this->thumbnail_path;
            }
            if (str_starts_with($this->thumbnail_path, 'assets/')) {
                return asset($this->thumbnail_path);
            }

            return asset('storage/'.$this->thumbnail_path);
        }

        if ($this->media_type === 'image') {
            return $this->media_url;
        }

        if ($this->media_path) {
            $base = pathinfo($this->media_path, PATHINFO_FILENAME);
            $dir = pathinfo($this->media_path, PATHINFO_DIRNAME);
            $thumb = ($dir === '.' ? '' : $dir.'/').$base.'_thumb.jpg';
            if (file_exists(public_path('storage/'.$thumb))) {
                return asset('storage/'.$thumb);
            }
        }

        return '';
    }
}
