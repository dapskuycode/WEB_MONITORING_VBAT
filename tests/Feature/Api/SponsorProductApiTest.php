<?php

namespace Tests\Feature\Api;

use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Models\SponsorTier;
use App\Models\User;
use Database\Seeders\SponsorTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SponsorProductApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SponsorTierSeeder::class);
    }

    private function adminUser(): User
    {
        return User::factory()->create(['role' => 'super_admin']);
    }

    private function createSponsorWithTier(string $tierSlug = 'gold'): Sponsor
    {
        $tier = SponsorTier::where('slug', $tierSlug)->first();

        return Sponsor::factory()->create(['tier_id' => $tier->id, 'tier' => $tierSlug]);
    }

    #[Test]
    public function test_can_list_products(): void
    {
        $sponsor = $this->createSponsorWithTier();
        SponsorProduct::factory()->count(3)->create(['sponsor_id' => $sponsor->id, 'is_active' => true]);

        $response = $this->getJson('/api/v1/products');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(3, 'data');
    }

    #[Test]
    public function test_can_filter_products_by_sponsor(): void
    {
        $s1 = $this->createSponsorWithTier();
        $s2 = $this->createSponsorWithTier();

        SponsorProduct::factory()->count(2)->create(['sponsor_id' => $s1->id, 'is_active' => true]);
        SponsorProduct::factory()->create(['sponsor_id' => $s2->id, 'is_active' => true]);

        $response = $this->getJson("/api/v1/products?sponsor_id={$s1->id}");

        $response->assertOk()->assertJsonCount(2, 'data');
    }

    #[Test]
    public function test_can_show_product(): void
    {
        $sponsor = $this->createSponsorWithTier();
        $product = SponsorProduct::factory()->create(['sponsor_id' => $sponsor->id]);

        $response = $this->getJson("/api/v1/products/{$product->id}");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $product->id);
    }

    #[Test]
    public function test_can_create_product(): void
    {
        $this->actingAs($this->adminUser());

        $sponsor = $this->createSponsorWithTier('gold');

        $payload = [
            'sponsor_id' => $sponsor->id,
            'name' => 'LCD iPhone 15 Pro',
            'price' => 850000,
            'discount_price' => 750000,
            'shopee_url' => 'https://shopee.co.id/product/123',
            'tokopedia_url' => null,
            'is_featured' => true,
        ];

        $response = $this->postJson('/api/v1/products', $payload);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'LCD iPhone 15 Pro')
            ->assertJsonPath('data.sponsor.id', $sponsor->id);
    }

    #[Test]
    public function test_create_product_requires_at_least_one_marketplace_url(): void
    {
        $this->actingAs($this->adminUser());

        $sponsor = $this->createSponsorWithTier();

        $payload = [
            'sponsor_id' => $sponsor->id,
            'name' => 'Test Product',
            'price' => 100000,
            'shopee_url' => null,
            'tokopedia_url' => null,
        ];

        $response = $this->postJson('/api/v1/products', $payload);

        $response->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    #[Test]
    public function test_can_update_product(): void
    {
        $this->actingAs($this->adminUser());

        $sponsor = $this->createSponsorWithTier();
        $product = SponsorProduct::factory()->create(['sponsor_id' => $sponsor->id, 'price' => 100000, 'discount_price' => null]);

        $response = $this->putJson("/api/v1/products/{$product->id}", [
            'price' => 90000,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.price', '90000.00');

        $this->assertDatabaseHas('sponsor_products', [
            'id' => $product->id,
            'price' => 90000,
        ]);
    }

    #[Test]
    public function test_can_soft_delete_product(): void
    {
        $this->actingAs($this->adminUser());

        $sponsor = $this->createSponsorWithTier();
        $product = SponsorProduct::factory()->create(['sponsor_id' => $sponsor->id]);

        $response = $this->deleteJson("/api/v1/products/{$product->id}");

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSoftDeleted('sponsor_products', ['id' => $product->id]);
    }

    #[Test]
    public function test_user_without_sponsor_gets_403_on_store(): void
    {
        $first = $this->createSponsorWithTier();
        $this->actingAs(User::factory()->create(['role' => 'sponsor']));

        $response = $this->postJson('/api/v1/products', [
            'sponsor_id' => $first->id,
            'name' => 'Produk Nyasar',
            'price' => 100000,
            'shopee_url' => 'https://shopee.co.id/product/123',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('sponsor_products', ['name' => 'Produk Nyasar']);
    }

    private function ownedProduct(): SponsorProduct
    {
        $user = User::factory()->create(['role' => 'sponsor']);
        $sponsor = Sponsor::factory()->create(['user_id' => $user->id, 'tier_id' => SponsorTier::where('slug', 'gold')->first()->id, 'tier' => 'gold']);
        $this->actingAs($user);

        return SponsorProduct::factory()->create(['sponsor_id' => $sponsor->id, 'price' => 100000, 'discount_price' => null]);
    }

    #[Test]
    public function test_update_discount_only_compares_with_stored_price(): void
    {
        $product = $this->ownedProduct();

        $this->putJson("/api/v1/products/{$product->id}", ['discount_price' => 50000])->assertOk();

        $this->assertEquals(50000, $product->fresh()->discount_price);
    }

    #[Test]
    public function test_update_discount_not_below_stored_price_rejected(): void
    {
        $product = $this->ownedProduct();

        $this->putJson("/api/v1/products/{$product->id}", ['discount_price' => 120000])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['discount_price']);

        $this->assertNull($product->fresh()->discount_price);
    }

    #[Test]
    public function test_update_discount_compares_with_new_price_when_sent(): void
    {
        $product = $this->ownedProduct();

        $this->putJson("/api/v1/products/{$product->id}", ['price' => 200000, 'discount_price' => 150000])->assertOk();
        $this->putJson("/api/v1/products/{$product->id}", ['price' => 40000, 'discount_price' => 50000])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['discount_price']);
    }

    #[Test]
    public function test_update_price_only_must_stay_above_stored_discount(): void
    {
        $product = $this->ownedProduct();
        $product->update(['discount_price' => 80000]);

        $this->putJson("/api/v1/products/{$product->id}", ['price' => 50000])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['price']);
        $this->assertEquals(100000, $product->fresh()->price);

        $this->putJson("/api/v1/products/{$product->id}", ['price' => 90000])->assertOk();
        $this->assertEquals(90000, $product->fresh()->price);
    }

    #[Test]
    public function test_update_price_with_discount_cleared_is_allowed(): void
    {
        $product = $this->ownedProduct();
        $product->update(['discount_price' => 80000]);

        $this->putJson("/api/v1/products/{$product->id}", ['price' => 50000, 'discount_price' => null])->assertOk();
        $this->assertNull($product->fresh()->discount_price);
    }

    /** BUG-035: a zero discount would show "Rp0" in the app; the web forms store null instead. */
    #[Test]
    public function test_zero_discount_price_is_rejected(): void
    {
        $product = $this->ownedProduct();

        $this->putJson("/api/v1/products/{$product->id}", ['discount_price' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors(['discount_price']);
        $this->assertNull($product->fresh()->discount_price);

        $this->postJson('/api/v1/products', [
            'name' => 'Diskon Nol', 'price' => 100000, 'discount_price' => 0, 'shopee_url' => 'https://shopee.co.id/product/1',
        ])->assertUnprocessable()->assertJsonValidationErrors(['discount_price']);
    }

    /** BUG-032: the stored extension comes from the file content, never from the client name. */
    #[Test]
    public function test_upload_image_ignores_client_extension(): void
    {
        Storage::fake('public');
        $product = $this->ownedProduct();
        $img = UploadedFile::fake()->image('a.png', 10, 10);
        $png = file_get_contents($img->getRealPath());
        // A real UploadedFile, so MIME is sniffed from content like in production (fakes trust the name).
        $tmp = tempnam(sys_get_temp_dir(), 'pg');
        file_put_contents($tmp, $png.'<script>alert(1)</script>');
        $polyglot = new UploadedFile($tmp, 'x.html', null, null, true);

        $path = $this->postJson("/api/v1/products/{$product->id}/image", ['image' => $polyglot])
            ->assertOk()->json('data.image_path');

        $this->assertStringEndsWith('.png', $path);
        $this->assertSame([], preg_grep('/\.html$/', Storage::disk('public')->allFiles()));
    }

    #[Test]
    public function test_create_product_validates_required_fields(): void
    {
        $this->actingAs($this->adminUser());

        $response = $this->postJson('/api/v1/products', []);

        // sponsor_id is no longer required — it's resolved from auth
        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'price']);
    }
}
