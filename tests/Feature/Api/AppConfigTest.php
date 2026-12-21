<?php

namespace Tests\Feature\Api;

use App\Livewire\RuleConfigManager;
use App\Models\AdminAuditLog;
use App\Models\Entitlement;
use App\Models\PaymentPackage;
use App\Models\RuleConfig;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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

    private function rule(string $key, ?string $value, array $extra = []): RuleConfig
    {
        return RuleConfig::updateOrCreate(['key' => $key], ['value' => $value, 'data_type' => 'string', 'is_active' => true, ...$extra]);
    }

    public function test_admin_rules_override_config_and_a_false_text_switches_off(): void
    {
        $this->getJson('/api/v1/app-config')->assertJsonPath('data.features.payments_enabled', true);
        $this->rule('payments_enabled', 'false');
        $this->rule('support_whatsapp', '6281200000001');
        $this->rule('min_app_version', '2.1.0');

        $this->getJson('/api/v1/app-config')
            ->assertJsonPath('data.features.payments_enabled', false)
            ->assertJsonPath('data.support_whatsapp', '6281200000001')
            ->assertJsonPath('data.min_app_version', '2.1.0');
        // The switch must also stop checkout itself, not only hide the button.
        $this->actingAs(User::factory()->create(), 'sanctum')->postJson('/api/v1/payment/transactions', ['package_id' => PaymentPackage::create(['code' => 'android', 'name' => 'Android', 'price' => 800000, 'type' => 'one_time', 'entitlements' => ['android'], 'subscription_months' => 12, 'is_active' => true])->id])->assertStatus(503);
    }

    public function test_blank_invalid_or_not_yet_effective_rules_fall_back_to_config(): void
    {
        config(['vbat.whatsapp.support' => '62811000', 'vbat.whatsapp.community' => '62811002', 'vbat.min_app_version' => '1.0.0']);
        $this->rule('support_whatsapp', '0812-3456-7890');
        $this->rule('community_whatsapp', '');
        $this->rule('payments_enabled', 'mungkin');
        $this->rule('wishlist_enabled', 'false', ['effective_from' => now()->addDay()]);
        $this->rule('show_transaction_history', 'false', ['effective_to' => now()->subDay()]);
        $this->rule('min_app_version', '9.0.0', ['is_active' => false]);

        $this->getJson('/api/v1/app-config')
            ->assertJsonPath('data.support_whatsapp', '62811000')
            ->assertJsonPath('data.community_whatsapp', '62811002')
            ->assertJsonPath('data.features.payments_enabled', true)
            ->assertJsonPath('data.features.wishlist_enabled', true)
            ->assertJsonPath('data.features.show_transaction_history', true)
            ->assertJsonPath('data.min_app_version', '1.0.0');

        $this->travel(2)->days();
        $this->getJson('/api/v1/app-config')->assertJsonPath('data.features.wishlist_enabled', false);
    }

    public function test_only_configured_and_switched_on_sign_in_methods_are_listed(): void
    {
        config(['services.google.client_ids' => []]);
        $this->getJson('/api/v1/app-config')->assertJsonPath('data.auth_providers', []);

        config(['services.google.client_ids' => ['web.apps.googleusercontent.com']]);
        $this->getJson('/api/v1/app-config')->assertJsonPath('data.auth_providers', ['google']);

        Livewire::actingAs(User::factory()->create(['role' => 'super_admin']))->test(RuleConfigManager::class)
            ->call('edit', 'google_login_enabled')->set('value', 'false')->call('save')->assertHasNoErrors();
        $this->getJson('/api/v1/app-config')->assertJsonPath('data.auth_providers', []);
        // Switched off stops the sign-in itself, not only the button.
        $this->postJson('/api/v1/auth/oauth/callback', ['provider' => 'google', 'id_token' => 'x'])
            ->assertStatus(503)->assertJsonPath('error.code', 'OAUTH_UNAVAILABLE');
    }

    public function test_popular_searches_come_from_the_rules(): void
    {
        $this->getJson('/api/v1/search/popular')->assertJsonPath('data.0', 'LCD iPhone');
        $this->rule('popular_searches', '["IC Charger","Fleksibel"]', ['data_type' => 'json']);
        $this->getJson('/api/v1/search/popular')->assertJsonPath('data', ['IC Charger', 'Fleksibel']);
        $this->rule('popular_searches', 'bukan json');
        $this->getJson('/api/v1/search/popular')->assertJsonPath('data.0', 'LCD iPhone');
    }

    public function test_the_admin_vip_number_stays_hidden_without_access(): void
    {
        $this->rule('vip_whatsapp', '6281299999999');
        $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/v1/app-config')->assertJsonPath('data.vip_whatsapp', null);
    }

    public function test_the_rules_page_validates_audits_and_resets_values(): void
    {
        $page = Livewire::actingAs(User::factory()->create(['role' => 'super_admin']))->test(RuleConfigManager::class);
        foreach (['support_whatsapp' => '081234567890', 'min_app_version' => 'baru'] as $key => $bad) {
            $page->call('edit', $key)->set('value', $bad)->call('save')->assertHasErrors('value');
        }
        $this->assertDatabaseCount('rule_configs', 0);

        $page->call('edit', 'popular_searches')->set('value', "IC Charger\n\n Fleksibel ")->call('save')->assertHasNoErrors();
        $this->getJson('/api/v1/search/popular')->assertJsonPath('data', ['IC Charger', 'Fleksibel']);
        $page->call('edit', 'popular_searches')->assertSet('value', "IC Charger\nFleksibel")->set('value', '')->call('save');
        $this->getJson('/api/v1/search/popular')->assertJsonPath('data.0', 'LCD iPhone');
        $this->assertSame(2, AdminAuditLog::where('action', 'rule_config.updated')->count());

        $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get('/admin/rules')->assertOk()->assertSee('Pengaturan Aplikasi');
        Livewire::actingAs(User::factory()->create(['role' => 'student']))->test(RuleConfigManager::class)->assertForbidden();
    }
}
