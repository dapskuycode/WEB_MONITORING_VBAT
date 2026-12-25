<?php

namespace App\Models;

use App\Services\AdminNotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SponsorProduct extends Model
{
    use HasFactory, SoftDeletes;

    protected static function booted(): void
    {
        // REQ-ANA-02: fire admin notification when sponsor creates/updates/deletes a product
        static::created(function (self $product) {
            app(AdminNotificationService::class)->notify(
                type: 'product.uploaded',
                title: 'New product uploaded',
                body: "Sponsor product #{$product->id} ({$product->name}) was uploaded.",
                actorType: 'sponsor',
                actorId: $product->sponsor_id,
                targetType: 'product',
                targetId: $product->id,
                deepLink: "/admin/products/{$product->id}",
            );
        });

        static::updated(function (self $product) {
            app(AdminNotificationService::class)->notify(
                type: 'product.edited',
                title: 'Product edited',
                body: "Sponsor product #{$product->id} was edited.",
                actorType: 'sponsor',
                actorId: $product->sponsor_id,
                targetType: 'product',
                targetId: $product->id,
                deepLink: "/admin/products/{$product->id}",
            );
        });

        static::deleted(function (self $product) {
            app(AdminNotificationService::class)->notify(
                type: 'product.deleted',
                title: 'Product deleted',
                body: "Sponsor product #{$product->id} was deleted.",
                actorType: 'sponsor',
                actorId: $product->sponsor_id,
                targetType: 'product',
                targetId: $product->id,
            );
        });
    }

    protected $fillable = [
        'sponsor_id',
        'name',
        'slug',
        'description',
        'price',
        'discount_price',
        'rating',
        'sold_count',
        'image_path',
        'shopee_url',
        'tokopedia_url',
        'is_featured',
        'is_active',
        'order',
        'view_count',
        'click_count',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'discount_price' => 'decimal:2',
        'rating' => 'decimal:2',
        'sold_count' => 'integer',
        'is_featured' => 'boolean',
        'is_active' => 'boolean',
        'view_count' => 'integer',
        'click_count' => 'integer',
    ];

    /**
     * Products the app may show: switched on, from a sponsor that is switched on.
     *
     * @param  Builder<$this>  $query
     * @return Builder<$this>
     */
    public function scopeShown(Builder $query): Builder
    {
        return $query->where('sponsor_products.is_active', true)->whereHas('sponsor', fn ($q) => $q->where('is_active', true));
    }

    /**
     * @return BelongsTo<Sponsor, $this>
     */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class);
    }

    /**
     * @return HasMany<UserWishlist, $this>
     */
    public function wishlists(): HasMany
    {
        return $this->hasMany(UserWishlist::class);
    }

    /**
     * @return HasMany<CampaignLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(CampaignLog::class);
    }

    /**
     * Hitung Heat Index untuk produk ini (Poin 4.6):
     * Score = (Clicks * 0.5) + (Views * 0.2) + (Wishlists * 0.3)
     */
    public function getHeatIndexAttribute(): float
    {
        $wishlistCount = $this->wishlists()->count();

        return round(($this->click_count * 0.5) + ($this->view_count * 0.2) + ($wishlistCount * 0.3), 2);
    }

    /**
     * @return BelongsToMany<DiscountEvent, $this>
     */
    public function discountEvents(): BelongsToMany
    {
        return $this->belongsToMany(DiscountEvent::class, 'discount_event_products')
            ->withPivot(['custom_discount_type', 'custom_discount_value'])
            ->withTimestamps();
    }

    /**
     * @return BelongsToMany<BestDeal, $this>
     */
    public function bestDeals(): BelongsToMany
    {
        return $this->belongsToMany(BestDeal::class, 'best_deal_products')
            ->withPivot(['badge_text', 'order'])
            ->withTimestamps();
    }
}
