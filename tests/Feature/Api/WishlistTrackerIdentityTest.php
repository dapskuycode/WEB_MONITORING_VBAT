<?php

namespace Tests\Feature\Api;

use App\Models\Campaign;
use App\Models\SponsorProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WishlistTrackerIdentityTest extends TestCase
{
    use RefreshDatabase;

    private User $firstUser;

    private User $victim;

    private User $attacker;

    private SponsorProduct $product;

    protected function setUp(): void
    {
        parent::setUp();
        // Created first so it owns id 1, the old fallback identity.
        $this->firstUser = User::factory()->create(['role' => 'super_admin']);
        $this->victim = User::factory()->create(['role' => 'student']);
        $this->attacker = User::factory()->create(['role' => 'student']);
        $this->product = SponsorProduct::factory()->create();
    }

    public function test_guest_cannot_read_or_toggle_wishlist(): void
    {
        $this->getJson('/api/v1/wishlist/user?user_id='.$this->victim->id)->assertUnauthorized();
        $this->postJson('/api/v1/wishlist/toggle', ['product_id' => $this->product->id, 'email' => $this->victim->email])->assertUnauthorized();
        $this->assertDatabaseCount('user_wishlists', 0);
    }

    public function test_token_user_wins_over_payload_identity(): void
    {
        Sanctum::actingAs($this->attacker);
        $this->postJson('/api/v1/wishlist/toggle', ['product_id' => $this->product->id, 'user_id' => $this->victim->id, 'email' => $this->victim->email])->assertOk();
        $this->assertDatabaseHas('user_wishlists', ['user_id' => $this->attacker->id]);
        $this->assertDatabaseMissing('user_wishlists', ['user_id' => $this->victim->id]);
        $this->getJson('/api/v1/wishlist/user?user_id='.$this->victim->id)->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_no_fallback_to_user_1(): void
    {
        $this->assertSame(1, $this->firstUser->id);

        $this->postJson('/api/v1/wishlist/toggle', ['product_id' => $this->product->id])->assertUnauthorized();
        $this->postJson('/api/v1/track', ['event_type' => 'wishlist', 'product_id' => $this->product->id])->assertOk();

        Sanctum::actingAs($this->attacker);
        $this->postJson('/api/v1/wishlist/toggle', ['product_id' => $this->product->id])->assertOk();

        $this->assertDatabaseMissing('user_wishlists', ['user_id' => 1]);
        $this->assertDatabaseMissing('campaign_logs', ['user_id' => 1]);
    }

    public function test_track_ignores_payload_identity(): void
    {
        $this->postJson('/api/v1/track', ['event_type' => 'click', 'product_id' => $this->product->id, 'user_id' => $this->victim->id])->assertOk();
        $this->assertDatabaseHas('campaign_logs', ['user_id' => null, 'event_type' => 'click']);
    }

    public function test_track_uses_token_user_over_payload_identity(): void
    {
        Sanctum::actingAs($this->attacker);
        $this->postJson('/api/v1/track', ['event_type' => 'click', 'product_id' => $this->product->id, 'user_id' => $this->victim->id, 'email' => $this->victim->email])->assertOk();
        $this->assertDatabaseHas('campaign_logs', ['user_id' => $this->attacker->id, 'event_type' => 'click']);
        $this->assertDatabaseMissing('campaign_logs', ['user_id' => $this->victim->id]);
    }

    public function test_track_with_unknown_ids_is_logged_without_references(): void
    {
        $this->postJson('/api/v1/track', ['event_type' => 'click', 'campaign_id' => 999999])->assertOk();
        $this->postJson('/api/v1/track', ['event_type' => 'click', 'product_id' => 999999])->assertOk();

        $this->assertDatabaseCount('campaign_logs', 2);
        $this->assertDatabaseMissing('campaign_logs', ['campaign_id' => 999999]);
        $this->assertDatabaseMissing('campaign_logs', ['sponsor_product_id' => 999999]);
    }

    public function test_track_wishlist_takes_the_given_product_or_the_exact_name_only(): void
    {
        $this->product->update(['name' => 'Baterai Infinix Hot 9 Play']);
        Sanctum::actingAs($this->attacker);

        foreach (['Baterai', 'Infinix', 'Baterai Infinix Hot 9'] as $partial) {
            $this->postJson('/api/v1/track', ['event_type' => 'wishlist', 'product_name' => $partial])->assertOk();
        }
        $this->postJson('/api/v1/track', ['event_type' => 'wishlist', 'product_id' => 999999, 'product_name' => $this->product->name])->assertOk();
        $this->assertDatabaseCount('user_wishlists', 0);

        $this->postJson('/api/v1/track', ['event_type' => 'wishlist', 'product_name' => ' Baterai Infinix Hot 9 Play '])->assertOk();
        $this->assertDatabaseHas('user_wishlists', ['user_id' => $this->attacker->id, 'sponsor_product_id' => $this->product->id]);
    }

    public function test_track_wishlist_refuses_an_inactive_product_like_the_toggle(): void
    {
        $this->product->update(['is_active' => false]);
        Sanctum::actingAs($this->attacker);

        $this->postJson('/api/v1/track', ['event_type' => 'wishlist', 'product_id' => $this->product->id])->assertOk();

        $this->assertDatabaseCount('user_wishlists', 0);
    }

    public function test_a_saved_product_that_was_deactivated_or_deleted_is_hidden_and_can_only_be_removed(): void
    {
        $deleted = SponsorProduct::factory()->create();
        $kept = SponsorProduct::factory()->create();
        Sanctum::actingAs($this->attacker);
        foreach ([$this->product, $deleted, $kept] as $product) {
            $this->postJson('/api/v1/wishlist/toggle', ['product_id' => $product->id])->assertOk()->assertJsonPath('is_wishlisted', true);
        }
        $this->product->update(['is_active' => false]);
        $deleted->delete();

        $this->getJson('/api/v1/wishlist/user')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $kept->id);

        // Somebody else's saved row opens nothing.
        Sanctum::actingAs($this->victim);
        $this->postJson('/api/v1/wishlist/toggle', ['product_id' => $this->product->id])->assertUnprocessable()->assertJsonValidationErrors('product_id');

        Sanctum::actingAs($this->attacker);
        foreach ([$this->product, $deleted] as $product) {
            $this->postJson('/api/v1/wishlist/toggle', ['product_id' => $product->id])
                ->assertOk()->assertJsonPath('is_wishlisted', false)->assertJsonPath('product_id', $product->id);
            $this->postJson('/api/v1/wishlist/toggle', ['product_id' => $product->id])->assertUnprocessable()->assertJsonValidationErrors('product_id');
        }
        $this->assertDatabaseCount('user_wishlists', 1);
    }

    public function test_an_inactive_product_cannot_be_added_by_name_either(): void
    {
        $this->product->update(['name' => 'LCD Lama', 'is_active' => false]);
        Sanctum::actingAs($this->attacker);

        $this->postJson('/api/v1/wishlist/toggle', ['product_name' => 'LCD Lama'])->assertNotFound();
        $this->postJson('/api/v1/track', ['event_type' => 'wishlist', 'product_name' => 'LCD Lama'])->assertOk();
        $this->assertDatabaseCount('user_wishlists', 0);

        $active = SponsorProduct::factory()->create(['name' => 'LCD Lama']);
        $this->postJson('/api/v1/wishlist/toggle', ['product_name' => 'LCD Lama'])->assertOk()->assertJsonPath('product_id', $active->id);
    }

    public function test_track_keeps_references_that_exist(): void
    {
        $campaign = Campaign::factory()->create();
        $this->product->delete();

        $this->postJson('/api/v1/track', ['event_type' => 'click', 'campaign_id' => $campaign->id, 'product_id' => $this->product->id])->assertOk();

        $this->assertDatabaseHas('campaign_logs', ['campaign_id' => $campaign->id, 'sponsor_product_id' => $this->product->id]);
    }
}
