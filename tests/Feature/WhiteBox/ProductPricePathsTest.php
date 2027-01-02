<?php

namespace Tests\Feature\WhiteBox;

use App\Models\DiscountEvent;
use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Services\ProductPricingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Basis paths of ProductPricingService. See docs/testing/white-box.md. */
class ProductPricePathsTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('prices')]
    public function test_the_event_price(string $type, float $value, float $base, float $price, int $percentage): void
    {
        $result = ProductPricingService::eventPrice($base, new DiscountEvent(['discount_type' => $type, 'discount_value' => $value]));

        $this->assertSame([$price, $percentage], [(float) $result['discount_price'], $result['discount_percentage']]);
    }

    /** @return array<string, array{string, float, float, float, int}> */
    public static function prices(): array
    {
        return [
            'H1 percentage' => ['percentage', 20, 99999, 79999, 20],
            'H1 everything off' => ['percentage', 100, 50000, 0, 100],
            'H1 nothing off' => ['percentage', 0, 50000, 50000, 0],
            'H2 nominal' => ['nominal', 15000, 100000, 85000, 15],
            'H2 nominal above the price' => ['nominal', 150000, 100000, 0, 100],
            'H3 a free product' => ['nominal', 1000, 0, 0, 0],
        ];
    }

    private function product(?string $logo = null): SponsorProduct
    {
        return SponsorProduct::factory()->create(['sponsor_id' => Sponsor::factory()->create(['logo_path' => $logo, 'is_active' => true])->id, 'price' => 100000, 'is_active' => true]);
    }

    /** @param array<string, mixed> $attributes */
    private function event(array $attributes = []): DiscountEvent
    {
        return DiscountEvent::create(['name' => 'Promo', 'discount_type' => 'nominal', 'discount_value' => 10000, 'start_at' => now(), 'end_at' => now()->addDay(), 'is_active' => true, ...$attributes]);
    }

    public function test_the_newest_running_event_of_the_product_decides(): void
    {
        $this->freezeTime();
        $product = $this->product();
        $this->assertNull(ProductPricingService::withEventFields($product, ProductPricingService::activeEvents())['event_price']);

        $running = $this->event();
        $running->products()->attach($product->id);
        $this->event(['discount_value' => 90000]); // newer, but for other products
        // An event may start up to one minute early, see DiscountEvent::scopeActive.
        foreach ([['start_at' => now()->addSeconds(61)], ['end_at' => now()->subSecond(), 'start_at' => now()->subDay()], ['is_active' => false]] as $closed) {
            $this->event(['discount_value' => 50000, ...$closed])->products()->attach($product->id);
        }

        $fields = ProductPricingService::withEventFields($product->fresh(), ProductPricingService::activeEvents());
        $this->assertSame([$running->id, 90000.0], [$fields['event_id'], (float) $fields['event_price']]);
        $this->assertSame(100000.0, (float) $fields['price']);
    }

    #[DataProvider('logos')]
    public function test_the_partner_logo_is_always_a_usable_address(?string $path, ?string $url): void
    {
        $fields = ProductPricingService::withEventFields($this->product($path)->load('sponsor'), ProductPricingService::activeEvents());

        $expected = $url === null || ! str_starts_with($url, '/') ? $url : url($url);
        $this->assertSame([$expected, $expected, $expected], [$fields['partner_logo'], $fields['sponsor_logo'], $fields['sponsor']['logo_url']]);
    }

    /** @return array<string, array{?string, ?string}> */
    public static function logos(): array
    {
        return [
            'none' => [null, null],
            'blank' => ['  ', null],
            'full address' => ['https://cdn.example.com/a.png', 'https://cdn.example.com/a.png'],
            'bundled asset' => ['assets/logo.png', 'assets/logo.png'],
            'public address' => ['/storage/sponsors/a.png', '/storage/sponsors/a.png'],
            'stored path' => ['sponsors/logos/a.png', '/storage/sponsors/logos/a.png'],
        ];
    }
}
