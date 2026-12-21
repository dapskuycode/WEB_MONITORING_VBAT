<?php

namespace Tests\Feature\Api;

use App\Models\SponsorProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_wishlist_toggle_matches_the_product_id_and_names_only_exactly(): void
    {
        $pro = SponsorProduct::factory()->create(['name' => 'LCD Infinix Note Pro']);
        $plain = SponsorProduct::factory()->create(['name' => 'LCD Infinix Note']);
        $inactive = SponsorProduct::factory()->create(['is_active' => false]);
        $deleted = SponsorProduct::factory()->create();
        $deleted->delete();
        Sanctum::actingAs(User::factory()->create());

        // The id wins over a name that would match another product.
        $this->postJson('/api/v1/wishlist/toggle', ['product_id' => $plain->id, 'product_name' => $pro->name])
            ->assertOk()->assertJsonPath('product_id', $plain->id);
        foreach ([$inactive->id, $deleted->id, 999999] as $id) {
            $this->postJson('/api/v1/wishlist/toggle', ['product_id' => $id, 'product_name' => $pro->name])
                ->assertUnprocessable()->assertJsonValidationErrors('product_id');
        }

        // Old apps send only the name.
        $this->postJson('/api/v1/wishlist/toggle', ['product_name' => ' LCD Infinix Note Pro '])
            ->assertOk()->assertJsonPath('product_id', $pro->id);
        foreach (['LCD Infinix', 'Infinix Hot 40'] as $partial) {
            $this->postJson('/api/v1/wishlist/toggle', ['product_name' => $partial])->assertNotFound();
        }
        $this->assertDatabaseCount('user_wishlists', 2);
    }
}
