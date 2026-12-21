<?php

namespace App\Services;

use App\Models\Campaign;
use App\Models\Course;
use App\Models\FeedConfig;
use App\Models\LearningMaterial;
use App\Models\SponsorProduct;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class FeedService
{
    /**
     * Type ranking used for stable tie-break in mixed home feed.
     * Higher rank = appears earlier when timestamps are equal.
     */
    private const TYPE_RANK = [
        'product' => 2,
        'material' => 1,
    ];

    /**
     * Generate shop feed (product-only) with cursor pagination.
     *
     * @return array<string, mixed>
     */
    public function getShopFeed(?string $cursor = null, int $perPage = 20): array
    {
        $query = SponsorProduct::with('sponsor')
            ->where('is_active', true)
            ->whereHas('sponsor', function ($q) {
                $q->where('is_active', true);
            })
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $products = $this->cursorPaginate($query, $cursor, $perPage);
        $hasMore = $products->count() > $perPage;
        if ($hasMore) {
            $products = $products->slice(0, $perPage)->values();
        }
        $nextCursor = $hasMore ? $this->encodeCursor($products->last()) : null;

        $activeEvents = ProductPricingService::activeEvents();
        $items = $products->map(fn ($p) => $this->formatProductItem($p, $activeEvents));

        // Insert banners based on active FeedConfig
        $config = FeedConfig::active()->forFeed('shop')->orderBy('sort_order')->first();
        $bannerMeta = $this->resolveBannerConfigMeta($config, 'shop');
        $items = $this->insertBanners($items, $config, 'shop');

        return [
            'items' => $items,
            'meta' => [
                'next_cursor' => $nextCursor,
                'has_more' => $hasMore,
                'per_page' => $perPage,
                'banner_interval' => $bannerMeta['banner_interval'],
                'max_banners' => $bannerMeta['max_banners'],
                'banner_type' => $bannerMeta['banner_type'],
            ],
        ];
    }

    /**
     * Generate home feed (mixed: products + learning materials + sponsor cards).
     *
     * Strategy: query each type separately, merge in PHP, sort by created_at desc,
     * then apply cursor-based slice. This avoids SQL UNION column mismatch.
     *
     * @return array<string, mixed>
     */
    public function getHomeFeed(?string $cursor = null, int $perPage = 20): array
    {
        // Determine cursor cutoff (composite: created_at + id + type)
        $cut = null;
        if ($cursor) {
            $decoded = $this->decodeCursor($cursor);
            if ($decoded) {
                $cut = $decoded;
            }
        }

        // Fetch products (with sponsor eager load)
        $products = SponsorProduct::with('sponsor')
            ->where('is_active', true)
            ->whereHas('sponsor', fn ($q) => $q->where('is_active', true))
            ->when($cut, fn ($q) => $this->applyHomeCursor($q, $cut, 'product'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($perPage + 1)
            ->get()
            ->map(fn ($p) => (object) [
                'sort_date' => $p->created_at,
                'sort_id' => $p->id,
                'type' => 'product',
                'rank' => self::TYPE_RANK['product'],
                'model' => $p,
            ]);

        // Fetch published learning materials in a published module of a published course
        $materials = LearningMaterial::published()
            ->whereHas('lesson', fn ($q) => $q->where('status', 'published')->whereHas('course', fn ($q) => $q->published()))
            ->with('lesson.course.instructor:id,name')
            ->when($cut, fn ($q) => $this->applyHomeCursor($q, $cut, 'material'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($perPage + 1)
            ->get()
            ->map(fn ($m) => (object) [
                'sort_date' => $m->created_at,
                'sort_id' => $m->id,
                'type' => 'material',
                'rank' => self::TYPE_RANK['material'],
                'model' => $m,
            ]);

        // Merge and apply single stable sort (created_at desc, rank desc, id desc)
        $merged = $products->toBase()->merge($materials->toBase())
            ->sort(function ($a, $b) {
                $timeCmp = $b->sort_date->timestamp <=> $a->sort_date->timestamp;
                if ($timeCmp !== 0) {
                    return $timeCmp;
                }

                $rankCmp = $b->rank <=> $a->rank;
                if ($rankCmp !== 0) {
                    return $rankCmp;
                }

                return $b->sort_id <=> $a->sort_id;
            })
            ->values();

        // Determine has_more before slicing
        $hasMore = $merged->count() > $perPage;

        // Take perPage items
        $page = $merged->take($perPage);

        // Format items
        $activeEvents = ProductPricingService::activeEvents();
        $formattedItems = $page->map(function ($item) use ($activeEvents) {
            if ($item->type === 'product') {
                return $this->formatProductItem($item->model, $activeEvents);
            }

            return $this->formatMaterialItem($item->model);
        });

        // Determine next cursor
        $lastItem = $page->last();
        $nextCursor = null;
        if ($lastItem && $hasMore) {
            $nextCursor = base64_encode(json_encode([
                'created_at' => $lastItem->sort_date->toDateTimeString(),
                'id' => $lastItem->sort_id,
                'type' => $lastItem->type,
            ]));
        }

        // Insert banners based on active FeedConfig
        $config = FeedConfig::active()->forFeed('home')->orderBy('sort_order')->first();
        $bannerMeta = $this->resolveBannerConfigMeta($config, 'home');
        $formattedItems = $this->insertBanners($formattedItems, $config, 'home');

        return [
            'items' => $formattedItems,
            'meta' => [
                'next_cursor' => $nextCursor,
                'has_more' => $hasMore,
                'per_page' => $perPage,
                'banner_interval' => $bannerMeta['banner_interval'],
                'max_banners' => $bannerMeta['max_banners'],
                'banner_type' => $bannerMeta['banner_type'],
            ],
        ];
    }

    /**
     * Cursor-based pagination for Eloquent query.
     *
     * @return Collection<int, mixed>
     */
    private function cursorPaginate(Builder $query, ?string $cursor, int $perPage): Collection
    {
        if ($cursor) {
            $decoded = $this->decodeCursor($cursor);
            if ($decoded) {
                $query->where(function ($q) use ($decoded) {
                    $q->where('created_at', '<', $decoded['created_at'])
                        ->orWhere(function ($q2) use ($decoded) {
                            $q2->where('created_at', '=', $decoded['created_at'])
                                ->where('id', '<', $decoded['id']);
                        });
                });
            }
        }

        return $query->limit($perPage + 1)->get();
    }

    /**
     * Resolve banner insertion frequency and cap from FeedConfig.
     *
     * @return array{banner_interval: int, max_banners: int, banner_type: string}
     */
    private function resolveBannerConfigMeta(?FeedConfig $config, string $feedType): array
    {
        $defaultInterval = $feedType === 'shop' ? 12 : 8;
        $interval = max(1, (int) ($config?->insertion_interval ?? $defaultInterval));
        $rawMax = $config?->max_banners ?? ($config?->metadata['max_banners'] ?? 5);
        $maxBanners = max(0, (int) $rawMax);
        $bannerType = $config?->banner_type ?? ($feedType === 'shop' ? 'shop_horizontal' : 'hero_slider');

        return [
            'banner_interval' => $interval,
            'max_banners' => $maxBanners,
            'banner_type' => $bannerType,
        ];
    }

    /**
     * Expand canonical placement_type to include legacy aliases.
     *
     * @return array<int, string>
     */
    private function placementTypeAliases(string $bannerType): array
    {
        return match ($bannerType) {
            'shop_horizontal', 'horizontal', 'horizontal_infeed' => ['shop_horizontal', 'horizontal', 'horizontal_infeed'],
            'hero_slider', 'hero' => ['hero_slider', 'hero'],
            'card_slider', 'card', 'card_infeed' => ['card_slider', 'card', 'card_infeed'],
            'popup_modal', 'popup' => ['popup_modal', 'popup'],
            default => [$bannerType],
        };
    }

    /**
     * Insert banner items into feed at configured intervals, honoring max_banners and daily_limit.
     *
     * @param  Collection<int, array<string, mixed>>  $items
     * @return Collection<int, array<string, mixed>>
     */
    private function insertBanners(Collection $items, ?FeedConfig $config, string $feedType): Collection
    {
        $meta = $this->resolveBannerConfigMeta($config, $feedType);
        $interval = $meta['banner_interval'];
        $maxBanners = $meta['max_banners'];
        if ($maxBanners <= 0) {
            return $items;
        }

        $today = now()->toDateString();
        $banners = Campaign::with('sponsor')
            ->active()
            ->whereIn('placement_type', $this->placementTypeAliases($meta['banner_type']))
            ->orderByDesc('weight')
            ->orderByDesc('id')
            ->take($maxBanners * 2)
            ->get()
            ->filter(function (Campaign $c) use ($today) {
                if ((int) ($c->daily_limit ?? 0) <= 0) {
                    return true;
                }
                $impressionsToday = $c->logs()
                    ->where('event_type', 'impression')
                    ->whereDate('created_at', $today)
                    ->count();

                return $impressionsToday < (int) $c->daily_limit;
            })
            ->take($maxBanners)
            ->values();

        if ($banners->isEmpty()) {
            return $items;
        }

        $result = collect();
        $bannerIndex = 0;

        foreach ($items as $index => $item) {
            $result->push($item);

            // Insert banner after every N items (starting from index = interval - 1)
            if (($index + 1) % $interval === 0 && $bannerIndex < $banners->count()) {
                $banner = $banners[$bannerIndex];
                $result->push($this->formatBannerItem($banner));
                $bannerIndex++;
            }
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function formatProductItem(SponsorProduct $p, Collection $activeEvents): array
    {
        // Same pricing as /shop/products: an active event overrides the product discount (BUG-036).
        $event = ProductPricingService::activeEventFor($p, $activeEvents);
        $price = (float) $p->price;
        $discountPrice = (float) ($p->discount_price ?: $p->price);
        $pricing = $event ? ProductPricingService::eventPrice($price, $event) : [
            'discount_price' => $discountPrice,
            'discount_percentage' => $discountPrice < $price ? (int) round(($price - $discountPrice) / $price * 100) : 0,
        ];

        $image = $this->resolvePublicUrl($p->image_path);
        $sponsorLogo = $this->resolvePublicUrl($p->sponsor?->logo_path);

        return [
            'content_type' => 'product',
            'id' => $p->id,
            'name' => $p->name,
            'description' => $p->description,
            'price' => $price,
            'discount_price' => (float) $pricing['discount_price'],
            'discount_percentage' => $pricing['discount_percentage'],
            'image' => $image ?? '',
            'shopee_url' => $p->shopee_url,
            'tokopedia_url' => $p->tokopedia_url,
            'rating' => $p->rating ? (string) $p->rating : null,
            'sold' => $p->sold_count !== null ? (string) $p->sold_count.'+' : null,
            'partner_logo' => $sponsorLogo,
            'sponsor_logo' => $sponsorLogo,
            'sponsor' => [
                'id' => $p->sponsor?->id,
                'name' => $p->sponsor?->name ?? 'Mitra Resmi',
                'tier' => $p->sponsor?->tier ?? 'PARTNER',
                'logo' => $sponsorLogo,
                'logo_url' => $sponsorLogo,
            ],
            'created_at' => $p->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatMaterialItem(LearningMaterial $m): array
    {
        $course = $m->lesson->course;
        $isFree = $course->type === Course::TYPE_FREE_CLASS;
        $isOpen = $isFree || $m->is_preview;

        $thumbnail = $m->thumbnail_path;
        if (! $isOpen && preg_match('~(youtube|ytimg)\.com/~i', (string) $thumbnail)) {
            $thumbnail = null; // a YouTube thumbnail URL contains the video ID
        }
        if ($thumbnail && ! str_starts_with($thumbnail, 'http') && ! str_starts_with($thumbnail, 'assets/')) {
            $thumbnail = url('storage/'.$thumbnail);
        }

        return [
            'content_type' => 'material',
            'id' => $m->id,
            'course_id' => $course->id,
            'title' => $m->title,
            'description' => $m->description,
            'material_type' => $m->material_type,
            'thumbnail' => $thumbnail ?: 'assets/images/default_thumbnail.png',
            'duration_seconds' => $m->duration_seconds,
            'is_free' => $isFree,
            'is_preview' => $m->is_preview,
            'instructor_name' => $course->instructor?->name,
            'created_at' => $m->created_at?->toIso8601String(),
            ...($isOpen ? ['youtube_url' => $m->youtube_url] : []),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatBannerItem(Campaign $c): array
    {
        $mediaPath = $this->resolvePublicUrl($c->media_path);
        $sponsorLogo = $this->resolvePublicUrl($c->sponsor?->logo_path);

        return [
            'content_type' => 'banner',
            'id' => $c->id,
            'title' => $c->title,
            'description' => $c->description,
            'media_path' => $mediaPath,
            'media_type' => $c->media_type,
            'target_url' => $c->target_url,
            'placement_type' => $c->placement_type,
            'sponsor_name' => $c->sponsor?->name ?? 'Sponsor',
            'sponsor_logo' => $sponsorLogo,
            'logo' => $sponsorLogo,
            'tier' => $c->sponsor ? strtoupper($c->sponsor->tier ?? 'PARTNER') : 'PARTNER',
        ];
    }

    private function resolvePublicUrl(?string $path): ?string
    {
        if (! $path) {
            return null;
        }
        $trimmed = trim($path);
        if ($trimmed === '') {
            return null;
        }
        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://') || str_starts_with($trimmed, 'assets/')) {
            return $trimmed;
        }
        if (str_starts_with($trimmed, '/storage/')) {
            return url($trimmed);
        }

        return url('storage/'.ltrim($trimmed, '/'));
    }

    /**
     * Encode cursor from last item.
     */
    private function encodeCursor(?object $item): ?string
    {
        if (! $item) {
            return null;
        }

        $payload = [
            'created_at' => $item->created_at?->toDateTimeString(),
            'id' => $item->id,
        ];

        return base64_encode(json_encode($payload));
    }

    /**
     * Decode cursor string.
     *
     * @return array<string, mixed>|null
     */
    private function decodeCursor(string $cursor): ?array
    {
        try {
            $decoded = json_decode(base64_decode($cursor), true);
            if (! is_array($decoded) || ! isset($decoded['created_at'], $decoded['id'])) {
                return null;
            }

            return $decoded;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Apply composite cursor filter to a query for the home feed.
     *
     * The composite cursor includes (created_at, id, type). When filtering a specific
     * type, we must exclude items that would have already been consumed by the cursor
     * position, accounting for cross-type ordering via TYPE_RANK.
     *
     * @param  array<string, mixed>  $cut
     * @param  string  $currentType  'product' or 'material'
     */
    private function applyHomeCursor(Builder $query, array $cut, string $currentType): void
    {
        $cursorRank = self::TYPE_RANK[$cut['type'] ?? ''] ?? 0;
        $currentRank = self::TYPE_RANK[$currentType] ?? 0;

        $query->where(function ($q) use ($cut, $cursorRank, $currentRank) {
            // Strictly older than cursor timestamp
            $q->where('created_at', '<', $cut['created_at']);

            // Same timestamp: apply tie-break rules
            $q->orWhere(function ($q2) use ($cut, $cursorRank, $currentRank) {
                $q2->where('created_at', '=', $cut['created_at']);

                if ($currentRank < $cursorRank) {
                    // Current type ranks lower than cursor type at same timestamp:
                    // ALL items of this type at this timestamp are after the cursor
                    // (nothing to add — already covered by created_at =)
                } elseif ($currentRank > $cursorRank) {
                    // Current type ranks higher than cursor type at same timestamp:
                    // ALL items of this type at this timestamp are before the cursor
                    // (already covered by created_at < in the outer where)
                    $q2->whereRaw('1 = 0'); // exclude all at same timestamp
                } else {
                    // Same rank (same type): use id tie-break
                    $q2->where('id', '<', $cut['id']);
                }
            });
        });
    }
}
