<?php

namespace Tests\Feature\Api;

use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Models\SponsorTier;
use App\Models\User;
use Database\Seeders\SponsorTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ErrorResponseLeakTest extends TestCase
{
    use RefreshDatabase;

    public function test_sponsor_and_product_500_do_not_expose_exception_text(): void
    {
        $this->seed(SponsorTierSeeder::class);
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin']));

        // Product first: needs a sponsor created before the creating hook is installed.
        $tier = SponsorTier::where('slug', 'gold')->first();
        $sponsor = Sponsor::factory()->create(['tier_id' => $tier->id, 'tier' => 'gold']);
        SponsorProduct::creating(fn () => throw new \RuntimeException('SQLSTATE[23000] secret_column'));
        $r = $this->postJson('/api/v1/products', [
            'sponsor_id' => $sponsor->id,
            'name' => 'LCD',
            'price' => 100000,
            'shopee_url' => 'https://shopee.co.id/product/123',
        ])->assertStatus(500);
        $this->assertStringNotContainsString('SQLSTATE', $r->getContent());
        $this->assertStringNotContainsString('secret_column', $r->getContent());

        Sponsor::creating(fn () => throw new \RuntimeException('SQLSTATE[23000] secret_column'));
        $r = $this->postJson('/api/v1/sponsors', [
            'name' => 'Leak Test',
            'slug' => 'leak-test',
            'tier_slug' => 'gold',
        ])->assertStatus(500);
        $this->assertStringNotContainsString('SQLSTATE', $r->getContent());
        $this->assertStringNotContainsString('secret_column', $r->getContent());
        $r->assertJsonPath('errors.general.0', 'Terjadi kesalahan di server. Silakan coba lagi.');
    }
}
