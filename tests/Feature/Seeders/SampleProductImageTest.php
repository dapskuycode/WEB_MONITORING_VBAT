<?php

namespace Tests\Feature\Seeders;

use App\Models\SponsorProduct;
use Database\Seeders\SponsorTierAccountsSeeder;
use Database\Seeders\SponsorTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SampleProductImageTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_sample_product_points_to_an_image_that_exists(): void
    {
        $this->seed(SponsorTierSeeder::class);
        $this->seed(SponsorTierAccountsSeeder::class);

        $this->assertGreaterThan(0, SponsorProduct::count());
        foreach (SponsorProduct::pluck('image_path')->unique() as $path) {
            $this->assertFileExists(public_path($path));
        }
    }
}
