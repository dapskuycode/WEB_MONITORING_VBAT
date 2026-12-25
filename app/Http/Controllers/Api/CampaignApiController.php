<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BestDeal;
use App\Models\Campaign;
use App\Models\DiscountEvent;
use App\Models\PlacementConfig;
use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Services\ProductPricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class CampaignApiController extends Controller
{
    /**
     * Poin 1.1 Hero Slider Banner (Area Paling Atas Beranda):
     * Menampilkan kampanye promosi khusus hero slider beranda sesuai PlacementConfig & daily_limit.
     */
    public function getHeroSliders(): JsonResponse
    {
        ['campaigns' => $campaigns, 'placement' => $placement] = $this->selectCampaignsForPlacement(
            placementTypes: ['hero_slider', 'hero'],
            configType: 'hero_slider',
            defaultMaxSlots: 6,
            defaultInterval: null,
        );

        return response()->json([
            'status' => 'success',
            'total_slides' => $campaigns->count(),
            'placement' => $placement,
            'data' => $campaigns,
        ]);
    }

    /**
     * Brand & Partner Resmi:
     * Mengambil daftar mitra sponsor diurutkan dari tingkat tertinggi:
     * PLATINUM > GOLD > SILVER > PARTNER,
     * lengkap dengan deskripsi singkat dan seluruh produk milik sponsor tersebut.
     */
    public function getBrandPartners(): JsonResponse
    {
        $activeEvent = DiscountEvent::active()->with('products')->latest()->first();
        $hasActiveEvent = $activeEvent !== null;
        $eventProductIds = $hasActiveEvent ? $activeEvent->products->pluck('id')->toArray() : [];

        $sponsors = Sponsor::with(['products' => function ($q) {
            $q->where('is_active', true);
        }])
            ->where('is_active', true)
            ->get()
            ->sortBy(function ($s) {
                $tierRanks = [
                    'platinum' => 1,
                    'gold' => 2,
                    'silver' => 3,
                    'partner' => 4,
                ];

                return $tierRanks[strtolower($s->tier ?? 'partner')] ?? 5;
            })
            ->values()
            ->map(function ($s) use ($hasActiveEvent, $activeEvent, $eventProductIds) {
                $tierUpper = strtoupper($s->tier ?? 'PARTNER');
                $logo = $this->resolvePublicUrl($s->logo_path);

                return [
                    'id' => $s->id,
                    'name' => $s->name,
                    'slug' => $s->slug,
                    'tier' => $tierUpper,
                    'tier_label' => match ($tierUpper) {
                        'PLATINUM' => 'PLATINUM SPONSOR',
                        'GOLD' => 'GOLD SPONSOR',
                        'SILVER' => 'SILVER SPONSOR',
                        default => 'OFFICIAL PARTNER',
                    },
                    'description' => $s->description ?: 'Mitra resmi penyedia perlengkapan dan suku cadang smartphone terverifikasi.',
                    'logo' => $logo ?? '',
                    'logo_url' => $logo,
                    'website_url' => $s->website_url ?: 'https://shopee.co.id',
                    'whatsapp' => $s->whatsapp,
                    'verified' => true,
                    'products' => $s->products->map(function ($p) use ($s, $logo, $tierUpper, $hasActiveEvent, $activeEvent, $eventProductIds) {
                        $image = $this->resolvePublicUrl($p->image_path);
                        $pricing = $this->computeProductPricing($p, $hasActiveEvent, $activeEvent, $eventProductIds);
                        $stats = $this->formatProductStats($p);

                        return [
                            'id' => $p->id,
                            'name' => $p->name,
                            'description' => $p->description,
                            'price' => $pricing['base_price'],
                            'discount_price' => $pricing['discount_price'],
                            'discount_percentage' => $pricing['discount_percentage'],
                            'is_event_discount' => $pricing['is_event_discount'],
                            'badge' => $pricing['discount_percentage'] > 0
                                ? "DISKON {$pricing['discount_percentage']}%"
                                : ($p->is_featured ? 'UNGGULAN' : null),
                            'category' => $p->category ?? 'Sparepart',
                            'image' => $image ?? '',
                            'shopee_url' => $p->shopee_url,
                            'tokopedia_url' => $p->tokopedia_url,
                            'link' => $p->shopee_url ?: ($p->tokopedia_url ?: ($s->website_url ?: 'https://shopee.co.id')),
                            'rating' => $stats['rating'],
                            'sold' => $stats['sold'],
                            'sponsor_name' => $s->name,
                            'partner' => $s->name,
                            'tier' => $tierUpper,
                            'partner_logo' => $logo,
                            'sponsor_logo' => $logo,
                            'sponsor' => [
                                'id' => $s->id,
                                'name' => $s->name,
                                'tier' => $tierUpper,
                                'logo' => $logo,
                                'logo_url' => $logo,
                            ],
                        ];
                    }),
                ];
            });

        return response()->json([
            'status' => 'success',
            'total_partners' => $sponsors->count(),
            'data' => $sponsors,
        ]);
    }

    /**
     * Poin 2.2 Banner Horizontal Dinamis (Shop & Separator Beranda):
     * Menampilkan kampanye horizontal sponsor baik di katalog Shop maupun di Beranda.
     */
    public function getShopHorizontalBanners(): JsonResponse
    {
        ['campaigns' => $campaigns, 'placement' => $placement] = $this->selectCampaignsForPlacement(
            placementTypes: ['shop_horizontal', 'horizontal', 'horizontal_infeed'],
            configType: 'horizontal_infeed',
            defaultMaxSlots: 6,
            defaultInterval: 12,
        );

        return response()->json([
            'status' => 'success',
            'total_slides' => $campaigns->count(),
            'placement' => $placement,
            'data' => $campaigns,
        ]);
    }

    /**
     * Card Slider Promosi Beranda (Grid Mosaic):
     * Menampilkan promo card slider vertikal/square di halaman beranda sesuai PlacementConfig.
     */
    public function getCardSliders(): JsonResponse
    {
        ['campaigns' => $campaigns, 'placement' => $placement] = $this->selectCampaignsForPlacement(
            placementTypes: ['card_slider', 'card', 'card_infeed'],
            configType: 'card_infeed',
            defaultMaxSlots: 10,
            defaultInterval: 8,
        );

        return response()->json([
            'status' => 'success',
            'total_cards' => $campaigns->count(),
            'placement' => $placement,
            'data' => $campaigns,
        ]);
    }

    /**
     * Pop Up Iklan Startup Dialog:
     * Menampilkan dialog modal multi-sponsor slider saat aplikasi dibuka,
     * difilter berdasarkan rentang waktu aktif (start_date & end_date), PlacementConfig, & daily_limit.
     */
    public function getPopupBanners(): JsonResponse
    {
        ['campaigns' => $campaigns, 'placement' => $placement] = $this->selectCampaignsForPlacement(
            placementTypes: ['popup_modal', 'popup'],
            configType: 'popup',
            defaultMaxSlots: 8,
            defaultInterval: null,
        );

        return response()->json([
            'status' => 'success',
            'has_popups' => $campaigns->isNotEmpty(),
            'total_popups' => $campaigns->count(),
            'placement' => $placement,
            'data' => $campaigns,
        ]);
    }

    /**
     * Mengambil seluruh katalog produk part & suku cadang dari semua mitra sponsor.
     * Digunakan untuk pencarian live dan katalog toko utama.
     */
    public function getAllProducts(): JsonResponse
    {
        $activeEvent = DiscountEvent::active()->with('products')->latest()->first();
        $hasActiveEvent = $activeEvent !== null;
        $eventProductIds = $hasActiveEvent ? $activeEvent->products->pluck('id')->toArray() : [];

        $rawProducts = SponsorProduct::with('sponsor')
            ->shown()
            ->latest()
            ->get();

        $products = $rawProducts->map(function ($p) use ($hasActiveEvent, $activeEvent, $eventProductIds) {
            $pricing = $this->computeProductPricing($p, $hasActiveEvent, $activeEvent, $eventProductIds);
            $stats = $this->formatProductStats($p);
            $basePrice = $pricing['base_price'];
            $discountPrice = $pricing['discount_price'];
            $discountPercent = $pricing['discount_percentage'];
            $isDiscountedByEvent = $pricing['is_event_discount'];

            $category = 'Tools';
            if (str_contains($p->name, 'LCD')) {
                $category = 'LCD';
            } elseif (str_contains($p->name, 'Baterai')) {
                $category = 'Baterai';
            } elseif (str_contains($p->name, 'Konektor')) {
                $category = 'Konektor Charging';
            } elseif (str_contains($p->name, 'Lem') || str_contains($p->name, 'Kawat')) {
                $category = 'Aksesoris';
            }

            $image = $this->resolvePublicUrl($p->image_path);
            $sponsorLogo = $this->resolvePublicUrl($p->sponsor?->logo_path);

            return [
                'id' => $p->id,
                'name' => $p->name,
                'category' => $category,
                'description' => $p->description,
                'price' => $basePrice,
                'discount_price' => $discountPrice,
                'discount_percentage' => $discountPercent,
                'is_event_discount' => $isDiscountedByEvent,
                'badge' => $discountPercent > 0 ? "DISKON {$discountPercent}%" : ($p->is_featured ? 'UNGGULAN' : null),
                'image' => $image,
                'shopee_url' => $p->shopee_url,
                'tokopedia_url' => $p->tokopedia_url,
                'rating' => $stats['rating'],
                'sold' => $stats['sold'],
                'partner_logo' => $sponsorLogo,
                'sponsor_logo' => $sponsorLogo,
                'sponsor' => [
                    'id' => $p->sponsor?->id,
                    'name' => $p->sponsor ? $p->sponsor->name : 'Mitra Resmi',
                    'tier' => $p->sponsor ? $p->sponsor->tier : 'PARTNER',
                    'logo' => $sponsorLogo,
                    'logo_url' => $sponsorLogo,
                ],
            ];
        });

        return response()->json([
            'status' => 'success',
            'total_items' => $products->count(),
            'data' => $products,
        ]);
    }

    /**
     * Best Deal Catalog & Refaktorisasi Event Diskon Terpilih:
     * Mengambil produk dari program Best Deal aktif.
     * Hanya produk yang terpilih di Event Diskon aktif yang akan mendapatkan harga diskon!
     */
    public function getBestDeals(): JsonResponse
    {
        // 1. Ambil Event Diskon Aktif
        $activeEvent = DiscountEvent::active()->with('products')->latest()->first();
        $hasActiveEvent = $activeEvent !== null;
        $eventProductIds = $hasActiveEvent ? $activeEvent->products->pluck('id')->toArray() : [];

        // 2. Ambil Program Best Deal Aktif
        $activeBestDeal = BestDeal::active()->with(['products' => fn ($q) => $q->shown()->with('sponsor')])->latest()->first();

        if ($activeBestDeal && $activeBestDeal->products->isNotEmpty()) {
            $rawProducts = $activeBestDeal->products;
            $programTitle = $activeBestDeal->title;
        } else {
            // Fallback jika belum ada program Best Deal spesifik
            $rawProducts = SponsorProduct::with('sponsor')
                ->shown()
                ->orderBy('order')
                ->take(10)
                ->get();
            $programTitle = 'BEST DEALS VBAT';
        }

        $products = $rawProducts->map(function ($p) use ($hasActiveEvent, $activeEvent, $eventProductIds) {
            $pricing = $this->computeProductPricing($p, $hasActiveEvent, $activeEvent, $eventProductIds);
            $stats = $this->formatProductStats($p);
            $basePrice = $pricing['base_price'];
            $discountPrice = $pricing['discount_price'];
            $discountPercent = $pricing['discount_percentage'];
            $isDiscountedByEvent = $pricing['is_event_discount'];

            $category = 'Tools';
            if (str_contains($p->name, 'LCD')) {
                $category = 'LCD';
            } elseif (str_contains($p->name, 'Baterai')) {
                $category = 'Baterai';
            } elseif (str_contains($p->name, 'Konektor')) {
                $category = 'Konektor Charging';
            } elseif (str_contains($p->name, 'Lem') || str_contains($p->name, 'Kawat')) {
                $category = 'Aksesoris';
            }

            $image = $this->resolvePublicUrl($p->image_path);
            $sponsorLogo = $this->resolvePublicUrl($p->sponsor?->logo_path);

            $badgeText = isset($p->pivot) && isset($p->pivot->badge_text) ? $p->pivot->badge_text : null;
            if ($discountPercent > 0) {
                $badgeText = "DISKON {$discountPercent}%";
            }

            return [
                'id' => $p->id,
                'name' => $p->name,
                'category' => $category,
                'description' => $p->description,
                'price' => $basePrice,
                'discount_price' => $discountPrice,
                'discount_percentage' => $discountPercent,
                'is_event_discount' => $isDiscountedByEvent,
                'badge' => $badgeText,
                'image' => $image,
                'shopee_url' => $p->shopee_url,
                'tokopedia_url' => $p->tokopedia_url,
                'rating' => $stats['rating'],
                'sold' => $stats['sold'],
                'partner_logo' => $sponsorLogo,
                'sponsor_logo' => $sponsorLogo,
                'sponsor' => [
                    'id' => $p->sponsor?->id,
                    'name' => $p->sponsor ? $p->sponsor->name : 'Sponsor',
                    'tier' => $p->sponsor ? $p->sponsor->tier : 'PARTNER',
                    'logo' => $sponsorLogo,
                    'logo_url' => $sponsorLogo,
                ],
            ];
        });

        return response()->json([
            'status' => 'success',
            'program_title' => $programTitle,
            'event_active' => $hasActiveEvent,
            'event_name' => $activeEvent?->name,
            'total_items' => $products->count(),
            'data' => $products,
        ]);
    }

    /**
     * Single source of truth for product pricing across Shop, Best Deal, and Store endpoints.
     *
     * @param  array<int, int>  $eventProductIds
     * @return array{base_price: float, discount_price: float, discount_percentage: int, is_event_discount: bool}
     */
    private function computeProductPricing(
        SponsorProduct $p,
        bool $hasActiveEvent,
        ?DiscountEvent $activeEvent,
        array $eventProductIds
    ): array {
        $basePrice = (float) $p->price;
        $isDiscountedByEvent = $hasActiveEvent && $activeEvent !== null && in_array($p->id, $eventProductIds, true);

        if ($isDiscountedByEvent) {
            ['discount_price' => $discountPrice, 'discount_percentage' => $discountPercent]
                = ProductPricingService::eventPrice($basePrice, $activeEvent);
        } else {
            $rawDiscount = $p->discount_price !== null ? (float) $p->discount_price : null;
            if ($rawDiscount !== null && $rawDiscount > 0 && $rawDiscount < $basePrice) {
                $discountPrice = $rawDiscount;
                $discountPercent = (int) round((($basePrice - $discountPrice) / $basePrice) * 100);
            } else {
                $discountPrice = $basePrice;
                $discountPercent = 0;
            }
        }

        return [
            'base_price' => $basePrice,
            'discount_price' => $discountPrice,
            'discount_percentage' => $discountPercent,
            'is_event_discount' => $isDiscountedByEvent,
        ];
    }

    /**
     * Return real DB rating & sold count (null when unset so mobile never renders fake metrics).
     *
     * @return array{rating: ?string, sold: ?string}
     */
    private function formatProductStats(SponsorProduct $p): array
    {
        $rating = ($p->rating !== null && (float) $p->rating > 0)
            ? number_format((float) $p->rating, 1, '.', '')
            : null;
        $sold = ($p->sold_count !== null && (int) $p->sold_count > 0)
            ? (string) (int) $p->sold_count
            : null;

        return [
            'rating' => $rating,
            'sold' => $sold,
        ];
    }

    /**
     * Select active campaigns for a placement honoring PlacementConfig (max_slots, share_of_voice,
     * insertion_interval) and each campaign's daily_limit.
     *
     * @param  array<int, string>  $placementTypes
     * @return array{campaigns: Collection<int, array<string, mixed>>, placement: array<string, mixed>}
     */
    private function selectCampaignsForPlacement(
        array $placementTypes,
        string $configType,
        int $defaultMaxSlots,
        ?int $defaultInterval,
    ): array {
        // The general row (saved on Feed Beranda) comes before rows of a sponsor tier.
        $config = PlacementConfig::active()
            ->where('placement_type', $configType)
            ->orderByRaw('case when tier_id is null then 0 else 1 end')
            ->orderBy('sort_order')
            ->first();

        $maxSlots = max(1, (int) ($config?->max_slots ?? $defaultMaxSlots));
        $insertionInterval = $config?->insertion_interval ?? $defaultInterval;

        $sovMap = PlacementConfig::active()
            ->where('placement_type', $configType)
            ->whereNotNull('tier_id')
            ->pluck('share_of_voice', 'tier_id')
            ->toArray();

        $today = now()->toDateString();

        $campaigns = Campaign::with('sponsor')
            ->active()
            ->whereIn('placement_type', $placementTypes)
            ->orderByDesc('weight')
            ->orderByDesc('id')
            ->take($maxSlots * 3)
            ->get()
            ->filter(function (Campaign $c) use ($today) {
                if ((int) ($c->daily_limit ?? 0) <= 0) {
                    return true;
                }
                $todayImpressions = $c->logs()
                    ->where('event_type', 'impression')
                    ->whereDate('created_at', $today)
                    ->count();

                return $todayImpressions < (int) $c->daily_limit;
            })
            ->sortByDesc(function (Campaign $c) use ($sovMap) {
                $tierId = $c->sponsor?->tier_id;
                $sov = ($tierId !== null && isset($sovMap[$tierId])) ? (float) $sovMap[$tierId] : 0.0;

                return ((float) ($c->weight ?? 1)) * (1.0 + $sov);
            })
            ->take($maxSlots)
            ->values()
            ->map(fn (Campaign $c) => $this->formatCampaignPayload($c));

        return [
            'campaigns' => $campaigns,
            'placement' => [
                'placement_type' => $configType,
                'max_slots' => $maxSlots,
                'insertion_interval' => $insertionInterval,
                'share_of_voice' => (float) ($config?->share_of_voice ?? 0),
                'target_probability' => (float) ($config?->target_probability ?? 0),
                'fallback_behavior' => $config?->fallback_behavior ?? 'hide_empty',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatCampaignPayload(Campaign $c): array
    {
        $mediaPath = $c->media_path;
        if ($mediaPath && ! str_starts_with($mediaPath, 'http') && ! str_starts_with($mediaPath, 'assets/')) {
            $mediaPath = url('storage/'.$mediaPath);
        }

        $thumbnailUrl = $c->thumbnail_url;
        if ($thumbnailUrl && ! str_starts_with($thumbnailUrl, 'http') && ! str_starts_with($thumbnailUrl, 'assets/')) {
            $thumbnailUrl = url(ltrim($thumbnailUrl, '/'));
        }

        $sponsorName = $c->sponsor ? $c->sponsor->name : 'Sponsor';
        $sponsorTier = $c->sponsor ? strtoupper($c->sponsor->tier ?? 'PARTNER') : 'PARTNER';
        $sponsorLogo = $this->resolvePublicUrl($c->sponsor?->logo_path);

        return [
            'id' => $c->id,
            'title' => $c->title,
            'placement_type' => $c->placement_type,
            'description' => $c->description,
            'media_path' => $mediaPath,
            'media_type' => $c->media_type,
            'thumbnail_url' => $thumbnailUrl,
            'thumbnail_path' => $c->thumbnail_path,
            'target_url' => $c->target_url,
            'start_date' => $c->start_date?->toDateString(),
            'end_date' => $c->end_date?->toDateString(),
            'weight' => (int) ($c->weight ?? 0),
            'daily_limit' => (int) ($c->daily_limit ?? 0),
            'sponsor_name' => $sponsorName,
            'sponsor_logo' => $sponsorLogo,
            'logo' => $sponsorLogo,
            'tier' => $sponsorTier,
            'sponsor' => [
                'id' => $c->sponsor?->id,
                'name' => $sponsorName,
                'tier' => $sponsorTier,
                'logo' => $sponsorLogo,
                'logo_url' => $sponsorLogo,
                'whatsapp' => $c->sponsor?->whatsapp,
            ],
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
}
