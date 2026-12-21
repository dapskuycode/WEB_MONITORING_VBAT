<?php

namespace Tests\Feature\Api;

use App\Models\Entitlement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_flags_come_from_config(): void
    {
        config(['vbat.features.payments_enabled' => false, 'vbat.public_url' => 'https://contoh.test']);
        $this->getJson('/api/v1/app-config')
            ->assertJsonPath('data.features.payments_enabled', false)
            ->assertJsonPath('data.public_web_url', 'https://contoh.test');
    }

    public function test_vip_number_is_only_for_users_with_access(): void
    {
        config(['vbat.whatsapp.vip' => '62811000']);
        $this->getJson('/api/v1/app-config')->assertJsonPath('data.vip_whatsapp', null);
        $user = User::factory()->create(['role' => 'student']);
        Entitlement::create(['user_id' => $user->id, 'package_type' => 'android', 'status' => 'active', 'starts_at' => now(), 'source' => 'admin']);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/app-config')->assertJsonPath('data.vip_whatsapp', '62811000');
    }

    public function test_vip_number_is_hidden_from_users_without_active_access(): void
    {
        $user = User::factory()->create(['role' => 'student']);
        Entitlement::create(['user_id' => $user->id, 'package_type' => 'iphone', 'status' => 'active', 'starts_at' => now()->subYear(), 'expires_at' => now()->subDay(), 'source' => 'purchase']);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/app-config')->assertOk()->assertJsonPath('data.vip_whatsapp', null);
    }
}
