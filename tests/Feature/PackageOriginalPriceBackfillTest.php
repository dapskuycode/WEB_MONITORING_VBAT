<?php

namespace Tests\Feature;

use App\Models\PaymentPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PackageOriginalPriceBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_fills_only_default_priced_packages_without_original_price(): void
    {
        $package = fn (string $code, int $price, ?int $original) => PaymentPackage::create([
            'code' => $code, 'name' => $code, 'price' => $price, 'original_price' => $original,
            'type' => 'one_time', 'entitlements' => ['course_type' => 'android'],
        ]);
        $default = $package('android', 800000, null);
        $custom = $package('iphone', 1900000, null);
        $filled = $package('bundling', 2500000, 4000000);

        (require database_path('migrations/2026_12_20_100000_backfill_default_package_original_prices.php'))->up();

        $this->assertSame('1500000.00', $default->fresh()->original_price);
        $this->assertNull($custom->fresh()->original_price);
        $this->assertSame('4000000.00', $filled->fresh()->original_price);
    }
}
