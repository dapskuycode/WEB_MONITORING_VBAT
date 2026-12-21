<?php

namespace Tests\Feature;

use App\Livewire\Admin\TransactionManager;
use App\Livewire\ClassDetail;
use App\Livewire\SalesManager;
use App\Models\AccessRule;
use App\Models\AdminAuditLog;
use App\Models\Course;
use App\Models\Entitlement;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\PaymentPackage;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\WebhookLog;
use App\Services\EntitlementService;
use App\Services\LmsHardwareGate;
use App\Services\PaymentSettlementService;
use Database\Seeders\AccessRuleSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Sleep;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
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
        // The web profile is for staff, and an address change there needs the current password.
        $web = User::factory()->create(['role' => 'sponsor']);
        Livewire::actingAs($web)->test('pages::settings.profile')->set('email', 'alumni@example.com')->set('current_password', 'password')->call('updateProfileInformation')->assertHasNoErrors();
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
            ->assertSee('Belum punya akun')->assertSee('Alamat belum terbukti')->assertSee('Alamat terbukti lewat email')->assertSee('Nama Satu')
            ->assertSeeHtml('wire:confirm');

        $page->call('confirmAccount', $stranger->id);
        $this->assertNull($stranger->fresh()->email_verified_at);
        $this->assertDatabaseCount('admin_audit_logs', 0);

        $page->call('confirmAccount', $one->id);
        $this->assertTrue($this->access($one->fresh())['has_access']);
        $this->assertFalse($this->access($two->fresh())['has_access']);

        // Typing a number other than the one now on the list confirms nobody (SecondReviewTest covers the typed count).
        $page->set('confirmAllCount', '1')->call('confirmAllAccounts', [$two->id, $three->id])->assertHasErrors('confirmAllCount');
        $this->assertFalse($this->access($two->fresh())['has_access']);
        $page->set('confirmAllCount', '2')->call('confirmAllAccounts', [$two->id, $three->id]);
        $this->assertTrue($this->access($two->fresh())['has_access']);
        $this->assertTrue($this->access($three->fresh())['has_access']);
        $this->assertNull($two->fresh()->email_verified_at, 'admin recognition is not mailbox proof');
        $this->assertFalse($this->access($stranger->fresh())['has_access']);
        $logs = AdminAuditLog::where('action', 'alumni.account_confirmed')->orderBy('id')->get();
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

    public function test_i2_the_open_order_of_the_same_package_is_returned_again(): void
    {
        $user = User::factory()->create();
        $package = $this->android();
        $new = $this->checkout($user, $package)->assertCreated();
        Http::assertSent(fn (Request $request) => count($request['enabled_payments']) === 9);
        $this->hook(PaymentTransaction::sole(), 'pending', '201');

        $again = $this->checkout($user, $package)->assertOk();

        $this->assertSame($new->json('data'), $again->json('data'));
        $this->assertSame(1, $this->snaps);
        $this->checkout(User::factory()->create(), $package)->assertCreated();
        $this->checkout($user, $this->package('iphone', 2000000, ['iphone']))->assertCreated();
    }

    public function test_i2_an_order_of_24_hours_is_not_returned_again(): void
    {
        $user = User::factory()->create();
        $package = $this->android();
        $this->checkout($user, $package)->assertCreated();
        $this->travel(24)->hours();
        $this->checkout($user, $package)->assertCreated();
    }

    public function test_i2_replace_pending_cancels_the_old_order_first(): void
    {
        $user = User::factory()->create();
        $package = $this->android();
        $old = $this->order($user, $package);
        $this->answers['cancel'] = [['status_code' => '200', 'transaction_status' => 'cancel', 'gross_amount' => '800000.00'], 200];

        $new = $this->checkout($user, $package, ['replace_pending' => true, 'payment_method' => 'qris'])->assertCreated()->assertJsonPath('data.payment_method', 'qris');

        $this->assertSame('cancelled', $old->fresh()->status);
        $this->assertSame($new->json('data.transaction_id'), PaymentTransaction::where('status', 'pending')->sole()->id);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), "/v2/{$old->external_reference}/cancel"));
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('unknownOrderAnswers')]
    public function test_i2_an_order_without_a_chosen_method_is_returned_instead_of_replaced(array $body, int $http): void
    {
        $user = User::factory()->create();
        $package = $this->android();
        $old = $this->order($user, $package);
        $this->answers['cancel'] = [$body, $http];

        $this->checkout($user, $package, ['replace_pending' => true])->assertOk()
            ->assertJsonPath('data.transaction_id', $old->id)->assertJsonPath('data.redirect_url', 'https://example.test/1');

        $this->assertSame('pending', $old->fresh()->status);
        $this->assertDatabaseCount('payment_transactions', 1);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: int}> */
    public static function unknownOrderAnswers(): array
    {
        return ['http 404' => [[], 404], '404 in the body' => [['status_code' => '404'], 200]];
    }

    /** @param array<string, mixed> $body */
    #[DataProvider('failedCancelAnswers')]
    public function test_i2_a_failed_cancel_keeps_the_old_order(array $body, int $http): void
    {
        $user = User::factory()->create();
        $package = $this->android();
        $old = $this->order($user, $package);
        $this->answers['cancel'] = [$body, $http];

        $response = $this->checkout($user, $package, ['replace_pending' => true])->assertStatus(503)->assertJsonPath('error.code', 'PAYMENT_GATEWAY_UNAVAILABLE');

        $this->assertStringNotContainsString('gateway-body', $response->getContent());
        $this->assertSame('pending', $old->fresh()->status);
        $this->assertDatabaseCount('payment_transactions', 1);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: int}> */
    public static function failedCancelAnswers(): array
    {
        return ['gateway error' => [['message' => 'gateway-body'], 500], 'already paid' => [['status_code' => '412'], 200], 'empty' => [[], 200]];
    }

    public function test_i2_a_changed_price_never_leaves_two_payable_orders(): void
    {
        $user = User::factory()->create();
        $package = $this->android();
        $old = $this->order($user, $package);
        $package->update(['price' => 700000]);

        $this->checkout($user, $package)->assertOk()->assertJsonPath('data.transaction_id', $old->id)->assertJsonPath('data.amount', 800000);

        $this->answers['cancel'] = [['status_code' => '200', 'transaction_status' => 'cancel'], 200];
        $this->checkout($user, $package)->assertCreated()->assertJsonPath('data.amount', 700000);
        $this->assertSame('cancelled', $old->fresh()->status);
    }

    public function test_i2_an_order_whose_link_was_never_received_does_not_block_a_new_one(): void
    {
        $user = User::factory()->create();
        $package = $this->android();
        $old = $this->order($user, $package);
        $old->update(['midtrans_response' => null]);

        $this->checkout($user, $package)->assertCreated();

        $this->assertSame('failed', $old->fresh()->status);
    }

    public function test_i2_two_simultaneous_requests_create_one_order(): void
    {
        Sleep::fake(syncWithCarbon: true);
        $user = User::factory()->create();
        $package = $this->android();
        $second = null;
        $this->duringSnap = function () use (&$second, $user, $package) {
            $this->duringSnap = null;
            $second = $this->checkout($user, $package);
        };

        $this->checkout($user, $package)->assertCreated();

        $second->assertStatus(503)->assertJsonPath('error.code', 'PAYMENT_GATEWAY_UNAVAILABLE');
        $this->assertDatabaseCount('payment_transactions', 1);
        $this->checkout($user, $package)->assertOk();
    }

    public function test_i2_a_package_owned_forever_is_refused(): void
    {
        $android = $this->android();
        $bundle = $this->package('bundling', 2500000, ['android', 'iphone']);
        $own = function (string $type, ?string $ends = null, string $status = 'active'): User {
            $user = User::factory()->create();
            $user->entitlements()->create(['package_type' => $type, 'status' => $status, 'starts_at' => now(), 'expires_at' => $ends, 'source' => 'purchase']);

            return $user;
        };

        $this->checkout($own('android'), $android)->assertStatus(422)->assertJsonPath('error.code', 'PACKAGE_ALREADY_OWNED');
        $this->checkout($own('bundling'), $bundle)->assertStatus(422)->assertJsonPath('error.code', 'PACKAGE_ALREADY_OWNED');
        $this->checkout($own('android'), $bundle)->assertCreated();
        $this->checkout($own('android', '2027-06-01 23:59:59'), $android)->assertCreated();
        $this->checkout($own('android', null, 'revoked'), $android)->assertCreated();
    }

    public function test_i3_a_promo_for_one_class_does_not_unlock_the_all_class_renewal(): void
    {
        $user = User::factory()->create();
        $renewal = $this->renewal();
        $promo = $this->rule(['course_types' => ['android']]);
        $this->checkout($user, $renewal)->assertStatus(422)->assertJsonPath('error.code', 'RENEWAL_NOT_ELIGIBLE');

        $promo->update(['course_types' => ['android', 'iphone']]);
        $this->checkout($user, $renewal)->assertCreated();
    }

    public function test_i3_a_new_rule_does_not_offer_the_renewal_unless_the_admin_says_so(): void
    {
        Livewire::actingAs($this->admin())->test(SalesManager::class)->call('newRule')->assertSet('offerRenewal', false)
            ->set('ruleName', 'Promo')->call('saveRule')->assertHasNoErrors();
        $this->assertFalse(AccessRule::sole()->offer_renewal);

        $this->seed(AccessRuleSeeder::class);
        $this->assertTrue(AccessRule::where('name', 'Alumni Free Premium')->sole()->offer_renewal);
    }

    public function test_i4_switching_off_the_ended_rule_keeps_the_renewal_offer(): void
    {
        $course = Course::factory()->create(['type' => 'android']);
        $user = User::factory()->create(['email' => 'alumni@example.com']);
        $rule = $this->alumniRule();
        $renewal = $this->renewal();
        $this->travelTo('2027-01-02 08:00:00');
        $rule->update(['is_active' => false]);

        $access = $this->access($user);
        $this->assertSame([false, 'expired', true], [$access['has_access'], $access['state'], $access['offer_renewal'] ?? false]);
        $this->assertStringStartsWith('2027-01-01', $access['expires_at']);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/lms/courses')->assertJsonPath('data.0.id', $course->id);
        $this->checkout($user, $renewal)->assertCreated();
    }

    public function test_i4_a_rule_switched_off_early_ends_access_and_offers_the_renewal(): void
    {
        $user = User::factory()->create(['email' => 'alumni@example.com']);
        $rule = $this->alumniRule(attributes: ['ends_at' => null]);
        $this->travelTo('2026-12-26 08:00:00');
        $rule->update(['is_active' => false]);

        $this->assertSame(['expired', '2026-12-26T08:00:00+07:00'], [$this->access($user)['state'], $this->access($user)['expires_at']]);
        $this->checkout($user, $this->renewal())->assertCreated();
    }

    public function test_i4_a_rule_that_never_became_active_offers_nothing(): void
    {
        $user = User::factory()->create(['email' => 'alumni@example.com']);
        $this->alumniRule(attributes: ['is_active' => false, 'activated_at' => null]);
        $this->travelTo('2027-01-02 08:00:00');

        $this->assertSame('locked_entitlement', $this->access($user)['state']);
        $this->checkout($user, $this->renewal())->assertStatus(422);
    }

    public function test_i4_someone_who_registers_after_a_promo_is_not_a_former_user(): void
    {
        $renewal = $this->renewal();
        $ended = $this->rule();
        $this->travelTo('2027-01-05 08:00:00');
        $late = User::factory()->create();

        $this->assertSame('locked_entitlement', $this->access($late)['state']);
        $this->checkout($late, $renewal)->assertStatus(422);
        $ended->update(['is_active' => false]);
        $this->checkout($late, $renewal)->assertStatus(422);
    }

    public function test_m2_free_class_access_opens_hardware_solution_after_completion(): void
    {
        $user = User::factory()->create();
        $course = Course::factory()->create(['type' => 'android']);
        $lesson = Lesson::factory()->create(['course_id' => $course->id, 'status' => 'published', 'sort_order' => 1]);
        $material = LearningMaterial::factory()->create(['lesson_id' => $lesson->id, 'status' => 'published', 'sort_order' => 1, 'material_type' => 'text_content',
            'content_text' => 'Materi', 'is_required' => true, 'quiz_required' => false]);
        $this->rule(['course_types' => ['android', 'iphone']]);
        $gate = fn () => app(LmsHardwareGate::class)->forBase($user, $course);
        $this->assertSame('course_incomplete', $gate()['reason']);

        $url = "/api/v1/lms/materials/{$material->id}";
        $hash = $this->actingAs($user, 'sanctum')->getJson("{$url}/content")->json('data.source_hash');
        foreach (['reached_end', 'confirm'] as $step) {
            $this->postJson("{$url}/complete", ['step' => $step, 'source_hash' => $hash])->assertOk();
        }

        $this->assertTrue($gate()['has_access']);
        $this->assertStringStartsWith('2027-01-01', $gate()['expires_at']);
        $this->travelTo('2027-01-02 08:00:00');
        $this->assertFalse($gate()['has_access']);
    }

    private function editAccess(User $user, string $type, string $until, string $action = 'extend'): void
    {
        $class = $user->entitlements()->where('package_type', $type)->sole();
        Livewire::actingAs($this->admin())->test(ClassDetail::class, ['courseId' => Course::factory()->create(['type' => $type])->id])
            ->set('tab', 'participants')->call('editAccess', $class->id)->set('editUntil', $until)->set('editReason', 'Kompensasi')->call($action)->assertHasNoErrors();
    }

    public function test_m3_extending_a_purchased_class_extends_its_premium(): void
    {
        $user = User::factory()->create();
        $other = $user->entitlements()->create(['package_type' => 'premium', 'status' => 'active', 'expires_at' => '2027-02-01 23:59:59', 'source' => 'admin']);
        $order = $this->order($user, $this->package('dua-kelas', 500000, ['android', 'iphone'], 365));
        $this->hook($order, 'settlement');
        $premium = fn () => $user->entitlements()->where('package_type', 'premium')->where('transaction_reference', $order->external_reference)->sole();
        $date = fn () => $premium()->expires_at?->format('Y-m-d');

        $this->editAccess($user, 'android', '2028-12-31');
        $this->assertSame('2028-12-31', $date());
        $this->editAccess($user, 'iphone', '2028-06-30');
        $this->assertSame('2028-12-31', $date(), 'the other class still needs it');
        $this->editAccess($user, 'android', '');
        $this->assertNull($date());
        $this->editAccess($user, 'iphone', '2028-06-30', 'revoke');
        $this->assertSame('active', $premium()->status);
        $this->assertSame('2027-02-01', $other->fresh()->expires_at->format('Y-m-d'));
    }

    public function test_m4_no_order_is_created_while_payments_are_switched_off(): void
    {
        config(['vbat.features.payments_enabled' => false]);

        $this->checkout(User::factory()->create(), $this->android())->assertStatus(503)->assertJsonPath('error.code', 'PAYMENTS_DISABLED');

        $this->assertDatabaseCount('payment_transactions', 0);
        Http::assertNothingSent();
    }

    public function test_m5_an_ended_renewal_reports_its_own_end_date(): void
    {
        $this->rule();
        $user = User::factory()->create();
        $this->hook($this->order($user, $this->renewal()), 'settlement');
        $this->travelTo('2028-01-05 08:00:00');
        $access = $this->access($user);

        $this->assertSame(['expired', true], [$access['state'], $access['offer_renewal']]);
        $this->assertStringStartsWith('2028-01-01', $access['expires_at']);
    }

    public function test_m5_the_latest_of_several_ended_grants_is_reported(): void
    {
        $user = User::factory()->create();
        foreach (['2026-12-10 23:59:59', '2026-12-01 23:59:59'] as $ends) {
            $user->entitlements()->create(['package_type' => 'android', 'status' => 'active', 'expires_at' => $ends, 'source' => 'purchase']);
        }

        $this->assertStringStartsWith('2026-12-10', $this->access($user)['expires_at']);
    }

    public function test_m6_a_payment_after_a_denied_attempt_is_reconciled(): void
    {
        $user = User::factory()->create();
        $order = $this->order($user, $this->android());
        $this->hook($order, 'deny', '202');
        $this->hook($order, 'pending', '201');
        $cancelledAt = $order->fresh()->cancelled_at;
        $this->travel(10)->minutes();
        $this->answers['status'] = [['status_code' => '202', 'transaction_status' => 'deny', 'gross_amount' => '800000.00'], 200];
        $this->artisan('payments:sync-pending')->assertSuccessful();
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertEquals($cancelledAt, $order->fresh()->cancelled_at);

        $this->answers['status'] = [['status_code' => '200', 'transaction_status' => 'settlement', 'gross_amount' => '800000.00'], 200];
        $this->artisan('payments:sync-pending')->assertSuccessful();
        $this->assertSame('settlement', $order->fresh()->status);
        $this->assertTrue($this->access($user)['has_access']);
    }

    public function test_m6_cancelled_orders_older_than_48_hours_are_left_alone(): void
    {
        $order = $this->order(User::factory()->create(), $this->android());
        $order->update(['status' => 'cancelled']);
        $this->travel(49)->hours();
        $this->answers['status'] = [['status_code' => '200', 'transaction_status' => 'settlement', 'gross_amount' => '800000.00'], 200];
        $this->artisan('payments:sync-pending')->assertSuccessful();

        $this->assertSame('cancelled', $order->fresh()->status);
    }

    public function test_m7_backfill_makes_a_timed_card_permanent_but_leaves_a_suspended_one(): void
    {
        $package = $this->android();
        $cards = [];
        foreach (['active', 'suspended'] as $status) {
            $user = User::factory()->create();
            PaymentTransaction::create(['user_id' => $user->id, 'payment_package_id' => $package->id, 'external_reference' => "OLD-{$status}", 'amount' => 800000, 'status' => 'settlement']);
            $cards[$status] = $user->membership()->create(['membership_number' => "VBAT-{$status}", 'status' => $status, 'purchase_type' => 'x', 'issued_at' => now(), 'expires_at' => now()->addMonth()]);
        }

        $this->artisan('payments:backfill-grants')->expectsOutputToContain('would complete: 1')->assertSuccessful();
        $this->assertNotNull($cards['active']->fresh()->expires_at);
        $this->artisan('payments:backfill-grants', ['--apply' => true])->expectsOutputToContain('Completed: 1')->assertSuccessful();
        $this->assertNull($cards['active']->fresh()->expires_at);
        $this->assertSame('VBAT-active', $cards['active']->fresh()->membership_number);
        $this->assertSame('suspended', $cards['suspended']->fresh()->status);
        $this->artisan('payments:backfill-grants', ['--apply' => true])->expectsOutputToContain('Completed: 0')->assertSuccessful();
    }

    /** SQLite has no 2038 limit, so this only proves that the column change keeps data and indexes. */
    public function test_m12_access_may_end_after_2038(): void
    {
        $entitlement = User::factory()->create()->entitlements()->create(['package_type' => 'android', 'expires_at' => '2040-05-01 23:59:59', 'source' => 'admin']);
        $migration = require database_path('migrations/2026_12_22_110000_allow_entitlements_to_end_after_2038.php');
        $migration->up();

        $this->assertSame('2040-05-01 23:59:59', $entitlement->fresh()->expires_at->format('Y-m-d H:i:s'));
        $this->assertTrue(Schema::hasIndex('entitlements', ['user_id', 'package_type', 'status']));
    }

    public function test_m13_a_killed_sync_blocks_the_next_one_for_10_minutes_at_most(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'payments:sync-pending'));

        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(10, $event->expiresAt);
    }

    public function test_m14_a_blank_flag_falls_back_to_its_default(): void
    {
        $read = function (string $value): array {
            $_SERVER['VBAT_FEATURE_PAYMENTS'] = $_SERVER['VBAT_FEATURE_FOLLOW'] = $value;
            try {
                $features = (require config_path('vbat.php'))['features'];
            } finally {
                unset($_SERVER['VBAT_FEATURE_PAYMENTS'], $_SERVER['VBAT_FEATURE_FOLLOW']);
            }

            return [$features['payments_enabled'], $features['follow_enabled']];
        };

        $this->assertSame([true, false], $read(''));
        $this->assertSame([false, false], $read('false'));
        $this->assertSame([true, true], $read('true'));
    }

    public function test_m1_a_refunded_order_explains_the_manual_step(): void
    {
        $order = $this->order(User::factory()->create(), $this->android());
        $page = Livewire::actingAs($this->admin())->test(TransactionManager::class);

        $page->call('show', $order->id)->assertDontSee('perpanjangan yang dikembalikan');
        $order->update(['status' => 'refund']);
        $page->call('show', $order->id)->assertSee('perpanjangan yang dikembalikan');
    }

    public function test_settlement_uses_the_terms_frozen_in_the_order(): void
    {
        $user = User::factory()->create();
        $package = $this->android();
        $order = $this->order($user, $package);
        $package->update(['entitlements' => ['course_type' => ['iphone']], 'type' => 'subscription', 'access_days' => 1]);
        $this->hook($order, 'settlement')->assertOk();

        $this->assertEqualsCanonicalizing(['android', 'premium'], $user->entitlements()->pluck('package_type')->all());
        $this->assertSame(0, $user->entitlements()->whereNotNull('expires_at')->count());
    }

    public function test_a_challenged_capture_grants_nothing(): void
    {
        $user = User::factory()->create();
        $order = $this->order($user, $this->android());
        $payload = ['status_code' => '200', 'transaction_status' => 'capture', 'gross_amount' => '800000.00'];
        app(PaymentSettlementService::class)->apply($order, [...$payload, 'fraud_status' => 'challenge']);

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertDatabaseCount('entitlements', 0);
        $this->assertDatabaseCount('memberships', 0);
        app(PaymentSettlementService::class)->apply($order, [...$payload, 'fraud_status' => 'accept']);
        $this->assertSame('settlement', $order->fresh()->status);
    }

    public function test_the_payment_of_a_deleted_account_grants_only_to_that_account(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);
        $order = $this->order($user, $this->android());
        $this->actingAs($user, 'sanctum')->deleteJson('/api/v1/auth/account', ['current_password' => 'secret123'])->assertOk();
        $this->hook($order, 'settlement')->assertOk();

        $this->assertSoftDeleted($user);
        $this->assertSame('settlement', $order->fresh()->status);
        $this->assertSame([$user->id], Entitlement::pluck('user_id')->unique()->values()->all());
        $this->assertSame(['android', 'premium'], Entitlement::orderBy('id')->pluck('package_type')->all());
        $this->assertDatabaseHas('memberships', ['user_id' => $user->id, 'status' => 'active', 'expires_at' => null]);
    }
}
