<?php

namespace Tests\Feature;

use App\Livewire\SalesManager;
use App\Models\AccessRule;
use App\Models\AdminAuditLog;
use App\Models\PaymentPackage;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\WebhookLog;
use App\Services\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/** Regression tests for the independent review of the paid access flow. */
class PaidAccessReviewTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, array{0: array<string, mixed>, 1: int}> Midtrans answers per action: cancel, status */
    private array $answers = [];

    private ?\Closure $duringSnap = null;

    private int $snaps = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 10:00:00');
        config(['services.midtrans.server_key' => 'k']);
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/snap/')) {
                $number = ++$this->snaps;
                if ($this->duringSnap) {
                    ($this->duringSnap)();
                }

                return Http::response(['token' => "t{$number}", 'redirect_url' => "https://example.test/{$number}"], 201);
            }
            [$body, $http] = $this->answers[basename($request->url())] ?? [['status_code' => '404'], 404];

            return Http::response($body, $http);
        });
    }

    /** @param list<string> $types */
    private function package(string $code, int $price, array $types, ?int $days = null, bool $renewal = false): PaymentPackage
    {
        return PaymentPackage::create(['code' => $code, 'name' => $code, 'price' => $price, 'type' => $days ? 'subscription' : 'one_time', 'access_days' => $days,
            'entitlements' => ['course_type' => $types], 'metadata' => ['renewal_only' => $renewal], 'is_active' => true, 'sort_order' => 1]);
    }

    private function android(): PaymentPackage
    {
        return $this->package('android', 800000, ['android']);
    }

    private function renewal(): PaymentPackage
    {
        return $this->package('perpanjangan-tahunan', 100000, ['android', 'iphone', 'premium'], 365, true);
    }

    /** @param array<string, mixed> $attributes */
    private function rule(array $attributes = []): AccessRule
    {
        return AccessRule::create(['name' => 'R', 'audience' => 'all', 'benefit' => 'free', 'period_mode' => 'fixed', 'starts_at' => '2026-12-01 00:00:00',
            'ends_at' => '2027-01-01 23:59:59', 'is_active' => true, 'activated_at' => '2026-12-01 00:00:00', 'offer_renewal' => true, ...$attributes]);
    }

    /** @param array<string, mixed> $attributes */
    private function alumniRule(string $email = 'alumni@example.com', array $attributes = []): AccessRule
    {
        $rule = $this->rule(['audience' => 'emails', ...$attributes]);
        $rule->emails()->create(['email' => $email, 'created_at' => now()]);

        return $rule;
    }

    /** @param array<string, mixed> $input */
    private function checkout(User $user, PaymentPackage $package, array $input = []): TestResponse
    {
        return $this->actingAs($user, 'sanctum')->postJson('/api/v1/payment/transactions', ['package_id' => $package->id, ...$input]);
    }

    private function order(User $user, PaymentPackage $package): PaymentTransaction
    {
        return PaymentTransaction::findOrFail($this->checkout($user, $package)->assertCreated()->json('data.transaction_id'));
    }

    private function hook(PaymentTransaction $order, string $status, string $code = '200'): TestResponse
    {
        return $this->postJson('/api/v1/webhooks/midtrans', ['order_id' => $order->external_reference, 'status_code' => $code, 'gross_amount' => $order->amount,
            'transaction_status' => $status, 'signature_key' => hash('sha512', $order->external_reference.$code.$order->amount.'k')]);
    }

    /** @return array<string, mixed> */
    private function access(User $user, string $type = 'android'): array
    {
        return app(EntitlementService::class)->accessForType($user, $type);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'super_admin']);
    }

    public function test_b1_an_unverified_account_with_an_alumni_address_gets_nothing_yet(): void
    {
        $this->alumniRule();
        $renewal = $this->renewal();
        $this->postJson('/api/v1/auth/register', ['name' => 'X', 'email' => 'Alumni@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123'])->assertCreated();
        $user = User::where('name', 'X')->sole();

        foreach (['2026-12-22 10:00:00', '2027-01-02 08:00:00'] as $moment) {
            $this->travelTo($moment);
            $access = $this->actingAs($user, 'sanctum')->getJson('/api/v1/entitlements/access')->assertOk()->json('data.access.iphone');
            $this->assertEquals(['has_access' => false, 'reason' => 'email_unverified', 'state' => 'locked_entitlement', 'expires_at' => null], $access);
            $this->getJson('/api/v1/payment/packages')->assertJsonCount(0, 'data');
            $this->checkout($user, $renewal)->assertStatus(422)->assertJsonPath('error.code', 'RENEWAL_NOT_ELIGIBLE');
        }

        $this->assertSame('locked_entitlement', $this->access(User::factory()->unverified()->create())['reason']);
    }

    public function test_b1_a_used_reset_code_verifies_the_address(): void
    {
        $this->alumniRule();
        $user = User::factory()->unverified()->create(['email' => 'alumni@example.com']);
        DB::table('password_reset_codes')->insert(['email' => $user->email, 'code_hash' => Hash::make('123456'), 'attempts' => 0, 'expires_at' => now()->addMinutes(15), 'created_at' => now()]);
        $reset = fn (string $code) => $this->postJson('/api/v1/auth/reset-password', ['email' => $user->email, 'code' => $code, 'password' => 'Rahasia-Baru-123', 'password_confirmation' => 'Rahasia-Baru-123']);

        $reset('654321')->assertStatus(422);
        $this->assertFalse($this->access($user->fresh())['has_access']);
        $reset('123456')->assertOk();
        $this->assertTrue($this->access($user->fresh())['has_access']);
    }

    public function test_b1_changing_the_address_on_any_path_clears_the_verification(): void
    {
        $this->alumniRule();
        $web = User::factory()->create(['role' => 'student']);
        Livewire::actingAs($web)->test('pages::settings.profile')->set('email', 'alumni@example.com')->call('updateProfileInformation')->assertHasNoErrors();
        $this->assertNull($web->fresh()->email_verified_at);
        $this->assertFalse($this->access($web->fresh())['has_access']);

        $api = User::factory()->create(['role' => 'student', 'email' => 'Budi@example.com']);
        $this->actingAs($this->admin(), 'sanctum')->putJson("/api/v1/admin/users/{$api->id}", ['email' => 'budi@example.com'])->assertOk();
        $this->assertNotNull($api->fresh()->email_verified_at, 'same address in another case');
        $this->putJson("/api/v1/admin/users/{$api->id}", ['email' => 'lain@example.com'])->assertOk();
        $this->assertNull($api->fresh()->email_verified_at);

        $panel = User::factory()->create(['role' => 'student']);
        $panel->update(['email' => 'panel@example.com']);
        $this->assertNull($panel->fresh()->email_verified_at);
    }

    public function test_b1_admin_sees_the_status_of_each_address_and_confirms_accounts(): void
    {
        $rule = $this->alumniRule('tanpa-akun@example.com');
        foreach (['satu', 'dua', 'tiga', 'sudah'] as $name) {
            $rule->emails()->create(['email' => "{$name}@example.com", 'created_at' => now()]);
        }
        $one = User::factory()->unverified()->create(['name' => 'Nama Satu', 'email' => 'Satu@example.com']);
        $two = User::factory()->unverified()->create(['email' => 'dua@example.com']);
        $three = User::factory()->unverified()->create(['email' => 'tiga@example.com']);
        User::factory()->create(['email' => 'sudah@example.com']);
        $stranger = User::factory()->unverified()->create();
        $admin = $this->admin();

        $page = Livewire::actingAs($admin)->test(SalesManager::class)->set('tab', 'rules')->call('manageEmails', $rule->id)
            ->assertSee('Belum punya akun')->assertSee('Belum dikonfirmasi')->assertSee('Terkonfirmasi')->assertSee('Nama Satu')
            ->assertSeeHtml('wire:confirm');

        $page->call('confirmAccount', $stranger->id);
        $this->assertNull($stranger->fresh()->email_verified_at);
        $this->assertDatabaseCount('admin_audit_logs', 0);

        $page->call('confirmAccount', $one->id);
        $this->assertTrue($this->access($one->fresh())['has_access']);
        $this->assertFalse($this->access($two->fresh())['has_access']);

        $page->call('confirmAllAccounts', 1)->assertSee('berubah');
        $this->assertNull($two->fresh()->email_verified_at, 'the list changed since the admin looked at it');
        $page->call('confirmAllAccounts', 2);
        $this->assertNotNull($two->fresh()->email_verified_at);
        $this->assertNotNull($three->fresh()->email_verified_at);
        $this->assertNull($stranger->fresh()->email_verified_at);
        $logs = AdminAuditLog::where('action', 'user.email_confirmed')->orderBy('id')->get();
        $this->assertSame([$one->id, $two->id, $three->id], $logs->pluck('target_id')->all());
        $this->assertSame([$admin->id], $logs->pluck('actor_id')->unique()->all());
    }

    public function test_i1_the_migration_removes_stored_signatures_and_can_run_twice(): void
    {
        $order = $this->order(User::factory()->create(), $this->android());
        $order->update(['midtrans_response' => ['redirect_url' => 'https://example.test/1', 'signature_key' => 'secret']]);
        $log = WebhookLog::create(['webhook_type' => 'midtrans', 'status' => 'processed', 'payload' => ['order_id' => 'A', 'signature_key' => 'secret'], 'signature_valid' => true]);
        $before = $order->fresh()->updated_at;
        $this->travel(1)->hours();

        $migration = require database_path('migrations/2026_12_22_100000_remove_stored_midtrans_signatures.php');
        $migration->up();
        $migration->up();

        $this->assertSame(['redirect_url' => 'https://example.test/1'], $order->fresh()->midtrans_response);
        $this->assertSame(['order_id' => 'A'], $log->fresh()->payload);
        $this->assertEquals($before, $order->fresh()->updated_at);
    }

    public function test_i1_a_new_webhook_log_never_holds_the_signature(): void
    {
        $this->hook($this->order(User::factory()->create(), $this->android()), 'pending', '201')->assertOk();

        $this->assertSame('pending', WebhookLog::sole()->payload['transaction_status']);
        $this->assertStringNotContainsString('signature_key', (string) WebhookLog::sole()->getRawOriginal('payload'));
    }

    public function test_i1_settlement_and_capture_need_status_code_200(): void
    {
        $user = User::factory()->create();
        $order = $this->order($user, $this->android());
        foreach (['settlement', 'capture'] as $status) {
            $this->hook($order, $status, '201')->assertOk();
            $this->answers['status'] = [['status_code' => '201', 'transaction_status' => $status, 'gross_amount' => '800000.00'], 200];
            $this->travel(5)->minutes();
            $this->artisan('payments:sync-pending');
            $this->assertSame('pending', $order->fresh()->status);
        }
        $this->assertDatabaseCount('entitlements', 0);
        $this->assertArrayNotHasKey('transaction_status', $order->fresh()->midtrans_response);

        $this->hook($order, 'capture')->assertOk();
        $this->assertTrue($this->access($user)['has_access']);
    }
}
