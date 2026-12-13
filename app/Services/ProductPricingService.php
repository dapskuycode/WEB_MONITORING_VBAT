<?php

namespace App\Services;

use App\Models\DiscountEvent;
use App\Models\SponsorProduct;
use Illuminate\Support\Collection;

class ProductPricingService
{
    /**
     * Event price for a base price. Pivot custom_discount_* is ignored: no admin UI writes it.
     *
     * @return array{discount_price: float, discount_percentage: int}
     */
    public static function eventPrice(float $basePrice, DiscountEvent $event): array
    {
        $value = (float) $event->discount_value;

        if ($event->discount_type === 'percentage') {
            return [
                'discount_price' => max(0.0, round($basePrice * (1 - ($value / 100)))),
                'discount_percentage' => (int) round($value),
            ];
        }

        $discountPrice = max(0, $basePrice - $value);

        return [
            'discount_price' => $discountPrice,
            'discount_percentage' => $basePrice > 0 ? (int) round((($basePrice - $discountPrice) / $basePrice) * 100) : 0,
        ];
    }

    /**
     * Newest active event containing the product. $activeEvents must be ordered newest first
     * with products(id) loaded.
     *
     * @param  Collection<int, DiscountEvent>  $activeEvents
     */
    public static function activeEventFor(SponsorProduct $product, Collection $activeEvents): ?DiscountEvent
    {
        return $activeEvents->first(fn (DiscountEvent $event) => $event->products->contains('id', $product->id));
    }

    /**
     * Active events for one request, newest first.
     *
     * @return Collection<int, DiscountEvent>
     */
    public static function activeEvents(): Collection
    {
        return DiscountEvent::active()->with('products:id')->latest()->latest('id')->get();
    }

    /**
     * Product payload plus event_id, event_price, event_starts_at, event_ends_at (null when no active event).
     *
     * @param  Collection<int, DiscountEvent>  $activeEvents
     * @return array<string, mixed>
     */
    public static function withEventFields(SponsorProduct $product, Collection $activeEvents): array
    {
        $event = self::activeEventFor($product, $activeEvents);

        return $product->toArray() + [
            'event_id' => $event?->id,
            'event_price' => $event ? self::eventPrice((float) $product->price, $event)['discount_price'] : null,
            'event_starts_at' => $event?->start_at?->toIso8601String(),
            'event_ends_at' => $event?->end_at?->toIso8601String(),
        ];
    }
}
