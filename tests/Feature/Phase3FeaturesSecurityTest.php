<?php

namespace Tests\Feature;

use App\Models\AlumniShop;
use App\Models\OfficialStoreProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase3FeaturesSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_deletion_requires_valid_password_and_revokes_tokens(): void
    {
        $user = User::factory()->create([
            'role' => 'student',
            'password' => Hash::make('MySecret123'),
        ]);
        $user->createToken('mobile');
        Sanctum::actingAs($user);

        // Wrong password rejected 422
        $this->deleteJson('/api/v1/auth/account', [
            'current_password' => 'WrongPass999',
        ])->assertStatus(422)->assertJsonValidationErrors(['current_password']);

        // Correct password soft-deletes user & revokes tokens
        $this->deleteJson('/api/v1/auth/account', [
            'current_password' => 'MySecret123',
        ])->assertOk();

        $this->assertSoftDeleted('users', ['id' => $user->id]);
        $this->assertSame(0, $user->tokens()->count());
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'account.self_deleted',
            'target_id' => $user->id,
        ]);
    }

    public function test_notification_preferences_and_official_store_and_search_work(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        Sanctum::actingAs($user);

        $this->putJson('/api/v1/user/notification-preferences', [
            'reminder' => false,
            'promo' => true,
        ])->assertOk()->assertJsonPath('data.reminder', false)->assertJsonPath('data.promo', true);

        $this->getJson('/api/v1/user/notification-preferences')
            ->assertOk()
            ->assertJsonPath('data.reminder', false)
            ->assertJsonPath('data.promo', true);

        OfficialStoreProduct::create([
            'name' => 'E-book Skema IC Power',
            'slug' => 'ebook-skema-ic-power',
            'category' => 'E-book',
            'price' => 125000,
            'fulfillment_type' => 'in_app_ebook',
            'is_active' => true,
        ]);

        $this->getJson('/api/v1/shop/official-store?category=E-book')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'ebook-skema-ic-power');

        $this->getJson('/api/v1/search/popular')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_alumni_directory_shows_only_opted_in_and_approved_shops(): void
    {
        $alumni = User::factory()->create(['name' => 'Rudi Alumni', 'role' => 'technician']);
        $admin = User::factory()->create(['role' => 'super_admin']);

        Sanctum::actingAs($alumni);
        $res = $this->putJson('/api/v1/user/alumni-shop', [
            'shop_name' => 'Rudi Cell Service',
            'address' => 'Jl. Pemuda No. 10 Semarang',
            'city_name' => 'Semarang',
            'whatsapp_number' => '6281234567890',
            'specialties' => ['Android', 'iPhone'],
            'is_public_opt_in' => true,
        ])->assertOk();

        $shopId = $res->json('data.id');

        // Pending shop must NOT appear in public directory yet
        $this->getJson('/api/v1/alumni/shops')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Non-super_admin cannot moderate
        $this->putJson("/api/v1/admin/alumni-shops/{$shopId}/moderate", [
            'status' => 'approved',
        ])->assertStatus(403);

        // Super Admin approves -> now visible publicly
        Sanctum::actingAs($admin);
        $this->putJson("/api/v1/admin/alumni-shops/{$shopId}/moderate", [
            'status' => 'approved',
            'reason' => 'Terverifikasi alumni batch 3',
        ])->assertOk();

        $this->getJson('/api/v1/alumni/shops?city=Semarang')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Rudi Cell Service');
    }
}
