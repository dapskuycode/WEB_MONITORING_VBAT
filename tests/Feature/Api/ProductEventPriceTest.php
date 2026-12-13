<?php

namespace Tests\Feature\Api;

use App\Models\DiscountEvent;
use App\Models\Sponsor;
use App\Models\SponsorProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductEventPriceTest extends TestCase
{
    use RefreshDatabase;

    private const EVENT_FIELDS = ['event_id', 'event_price', 'event_starts_at', 'event_ends_at'];

    private function makeProduct(): SponsorProduct
    {
        $sponsor = Sponsor::factory()->create(['is_active' => true]);

        return SponsorProduct::factory()->create([
            'sponsor_id' => $sponsor->id,
            'price' => 100000,
            'discount_price' => null,
            'is_active' => true,
        ]);
    }

    private function makeEvent(array $attributes = []): DiscountEvent
    {
        return DiscountEvent::create(array_merge([
            'name' => 'Promo Test',
            'discount_type' => 'percentage',
            'discount_value' => 20,
            'start_at' => now()->subDay(),
            'end_at' => now()->addDay(),
            'is_active' => true,
        ], $attributes));
    }

    public function test_product_in_active_event_exposes_event_price_and_period(): void
    {
        $product = $this->makeProduct();
        $event = $this->makeEvent();
        $event->products()->attach($product->id);

        $this->getJson("/api/v1/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.event_id', $event->id)
            ->assertJsonPath('data.event_price', 80000)
            ->assertJsonPath('data.event_starts_at', $event->start_at->toIso8601String())
            ->assertJsonPath('data.event_ends_at', $event->end_at->toIso8601String());

        $this->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonPath('data.0.id', $product->id)
            ->assertJsonPath('data.0.event_price', 80000)
            ->assertJsonPath('data.0.event_ends_at', $event->end_at->toIso8601String());
    }

    public function test_product_outside_event_has_null_event_fields(): void
    {
        $product = $this->makeProduct();
        $other = $this->makeProduct();
        $this->makeEvent()->products()->attach($other->id);

        $this->getJson("/api/v1/products/{$product->id}")
            ->assertOk()
            ->assertJsonStructure(['data' => self::EVENT_FIELDS])
            ->assertJsonPath('data.event_id', null)
            ->assertJsonPath('data.event_price', null)
            ->assertJsonPath('data.event_starts_at', null)
            ->assertJsonPath('data.event_ends_at', null);
    }

    public function test_expired_event_not_applied(): void
    {
        $product = $this->makeProduct();
        $this->makeEvent([
            'start_at' => now()->subDays(5),
            'end_at' => now()->subDay(),
        ])->products()->attach($product->id);

        $this->getJson("/api/v1/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.event_id', null)
            ->assertJsonPath('data.event_price', null);

        $this->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonStructure(['data' => ['*' => self::EVENT_FIELDS]])
            ->assertJsonPath('data.0.event_price', null);
    }

    /** BUG-036: feeds must show the same event price as /shop/products and /products. */
    public function test_feeds_apply_active_event_price(): void
    {
        $product = $this->makeProduct();
        $plain = $this->makeProduct();
        $plain->update(['discount_price' => 90000]);
        $this->makeEvent()->products()->attach($product->id);

        foreach (['/api/v1/feed/shop', '/api/v1/feed/home'] as $url) {
            $items = collect($this->getJson($url)->assertOk()->json('data'))->where('content_type', 'product')->keyBy('id');
            $this->assertEquals(80000, $items[$product->id]['discount_price'], $url);
            $this->assertEquals(90000, $items[$plain->id]['discount_price'], $url);
        }
    }

    public function test_latest_active_event_wins_and_nominal_discount_is_applied(): void
    {
        $product = $this->makeProduct();
        $older = $this->makeEvent();
        $older->forceFill(['created_at' => now()->subHour()])->save();
        $older->products()->attach($product->id);
        $newer = $this->makeEvent(['discount_type' => 'fixed_nominal', 'discount_value' => 15000]);
        $newer->products()->attach($product->id);

        $this->getJson("/api/v1/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.event_id', $newer->id)
            ->assertJsonPath('data.event_price', 85000);
    }
}
