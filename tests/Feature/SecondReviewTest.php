<?php

namespace Tests\Feature;

use App\Livewire\Admin\UserManager;
use App\Models\AccessRule;
use App\Models\User;
use App\Services\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Tests\TestCase;

/** Regression tests for the second independent review. */
class SecondReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 10:00:00');
    }

    private function alumniRule(string $email = 'alumni@example.com', array $attributes = []): AccessRule
    {
        $rule = AccessRule::create(['name' => 'Alumni', 'audience' => 'emails', 'benefit' => 'free', 'period_mode' => 'fixed', 'starts_at' => '2026-12-01 00:00:00',
            'ends_at' => '2027-01-01 23:59:59', 'is_active' => true, 'activated_at' => '2026-12-01 00:00:00', 'offer_renewal' => true, ...$attributes]);
        $rule->emails()->create(['email' => $email, 'created_at' => now()]);

        return $rule;
    }

    private function hasAlumniAccess(User $user): bool
    {
        return app(EntitlementService::class)->accessForType($user->fresh(), 'android')['has_access'];
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'super_admin']);
    }

    /** Sessions, tokens and reset codes of an account, for the revocation tests. */
    private function signedInEverywhere(User $user): void
    {
        $user->createToken('mobile-app');
        DB::table('sessions')->insert([
            ['id' => "web-{$user->id}", 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp],
            ['id' => "other-{$user->id}", 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp],
        ]);
        DB::table('password_reset_codes')->insert(['email' => $user->email, 'code_hash' => Hash::make('123456'), 'attempts' => 0, 'expires_at' => now()->addMinutes(15), 'created_at' => now()]);
    }

    private function assertSignedOutEverywhere(User $user, ?string $keptSession = null): void
    {
        $this->assertSame(0, $user->tokens()->count(), 'app tokens');
        $this->assertSame($keptSession ? [$keptSession] : [], DB::table('sessions')->where('user_id', $user->id)->pluck('id')->all(), 'web sessions');
        $this->assertSame(0, DB::table('password_reset_codes')->where('email', $user->email)->count(), 'reset codes');
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', $user->email)->count(), 'reset links');
    }

    public function test_i1_the_web_reset_signs_the_squatter_out(): void
    {
        $this->alumniRule();
        $this->postJson('/api/v1/auth/register', ['name' => 'Squat', 'email' => 'alumni@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123'])->assertCreated();
        $user = User::where('name', 'Squat')->sole();
        $this->signedInEverywhere($user);
        $token = $user->createToken('mobile-app')->plainTextToken;

        $resetToken = Password::broker()->createToken($user);
        $this->post('/reset-password', ['token' => $resetToken, 'email' => 'alumni@example.com', 'password' => 'Owner-Pass-12345!', 'password_confirmation' => 'Owner-Pass-12345!'])
            ->assertSessionHasNoErrors();

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertSignedOutEverywhere($user);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/entitlements/access')->assertUnauthorized();
    }

    public function test_i1_the_app_reset_also_ends_pending_reset_links(): void
    {
        $user = User::factory()->create();
        $this->signedInEverywhere($user);
        Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/reset-password', ['email' => $user->email, 'code' => '123456', 'password' => 'Rahasia-Baru-123', 'password_confirmation' => 'Rahasia-Baru-123'])->assertOk();

        $this->assertSignedOutEverywhere($user);
    }

    public function test_i1_an_admin_setting_a_password_signs_the_account_out(): void
    {
        $api = User::factory()->create(['role' => 'student']);
        $this->signedInEverywhere($api);
        $this->actingAs($this->admin(), 'sanctum')->putJson("/api/v1/admin/users/{$api->id}", ['password' => 'Baru12345', 'password_confirmation' => 'Baru12345'])->assertOk();
        $this->assertSignedOutEverywhere($api);

        $panel = User::factory()->create(['role' => 'student']);
        $this->signedInEverywhere($panel);
        Livewire::actingAs($this->admin())->test(UserManager::class)->call('openEditModal', $panel->id)
            ->set('password', 'Baru12345')->set('password_confirmation', 'Baru12345')->call('save')->assertHasNoErrors();
        $this->assertSignedOutEverywhere($panel);
    }

    public function test_i1_changing_your_own_password_keeps_only_the_current_session(): void
    {
        $user = User::factory()->create(['password' => 'Lama-12345']);
        $this->signedInEverywhere($user);
        $page = Livewire::actingAs($user)->test('pages::settings.security');
        DB::table('sessions')->where('id', "web-{$user->id}")->update(['id' => session()->getId()]);

        $page->set('current_password', 'Lama-12345')->set('password', 'Baru-12345!')->set('password_confirmation', 'Baru-12345!')->call('updatePassword')->assertHasNoErrors();

        $this->assertSignedOutEverywhere($user, session()->getId());
    }

    public function test_i2_deleting_an_account_keeps_the_address_on_the_alumni_list(): void
    {
        $rule = $this->alumniRule();
        $this->postJson('/api/v1/auth/register', ['name' => 'Squat', 'email' => 'alumni@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123'])->assertCreated();
        $squatter = User::where('name', 'Squat')->sole();

        $this->actingAs($squatter, 'sanctum')->deleteJson('/api/v1/auth/account', ['current_password' => 'secret123'])->assertOk();

        $this->assertSame(['alumni@example.com'], $rule->emails()->pluck('email')->all());
        $this->assertTrue($this->hasAlumniAccess(User::factory()->create(['email' => 'alumni@example.com'])));
    }
}
