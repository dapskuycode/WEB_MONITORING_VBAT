<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Entitlement;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\Membership;
use App\Models\PaymentPackage;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\WebhookLog;
use App\Services\EntitlementService;
use App\Services\LmsHardwareGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PaymentGrantsTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'SB-Mid-server-test-key';

    private User $user;

    private Course $course;

    private LearningMaterial $material;

    private PaymentPackage $package;

    private PaymentTransaction $transaction;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.midtrans.server_key' => self::KEY]);
        $this->user = User::factory()->create(['role' => 'student']);
        $this->course = Course::factory()->create(['type' => 'android']);
        $lesson = Lesson::factory()->create(['course_id' => $this->course->id, 'status' => 'published', 'sort_order' => 1]);
        $this->material = LearningMaterial::factory()->create([
            'lesson_id' => $lesson->id, 'status' => 'published', 'sort_order' => 1, 'material_type' => 'text_content',
            'content_text' => 'Isi bacaan wajib.', 'is_required' => true, 'quiz_required' => false,
        ]);
        $this->package = PaymentPackage::factory()->create(['code' => 'android', 'price' => 800000, 'entitlements' => ['course_type' => 'android']]);
        $this->transaction = $this->order('VBAT-20261221-ANDROID1');
    }

    /** @param array<string, mixed> $attributes */
    private function order(string $reference, array $attributes = []): PaymentTransaction
    {
        return PaymentTransaction::create([
            'user_id' => $this->user->id, 'payment_package_id' => $this->package->id, 'external_reference' => $reference,
            'amount' => 800000, 'status' => 'pending', ...$attributes,
        ]);
    }

    private function pay(string $status = 'settlement', string $gross = '800000.00', ?PaymentTransaction $order = null): TestResponse
    {
        $reference = ($order ?? $this->transaction)->external_reference;

        return $this->postJson('/api/v1/webhooks/midtrans', [
            'order_id' => $reference, 'status_code' => '200', 'gross_amount' => $gross,
            'transaction_status' => $status, 'payment_type' => 'bank_transfer',
            'signature_key' => hash('sha512', $reference.'200'.$gross.self::KEY),
        ]);
    }

    private function completeRequiredMaterial(): void
    {
        $url = "/api/v1/lms/materials/{$this->material->id}";
        $this->actingAs($this->user, 'sanctum');
        $hash = $this->getJson("{$url}/content")->assertOk()->json('data.source_hash');
        foreach (['reached_end', 'confirm'] as $step) {
            $this->postJson("{$url}/complete", ['step' => $step, 'source_hash' => $hash])->assertOk();
        }
    }

    public function test_settlement_grants_class_premium_and_permanent_kta(): void
    {
        $this->pay()->assertOk();
        $this->assertEqualsCanonicalizing(['android', 'premium'], $this->user->entitlements()->active()->pluck('package_type')->all());
        $this->assertSame('active', $this->user->membership->status);
        $this->assertNull($this->user->membership->expires_at);
        $this->assertSame('android', $this->user->membership->purchase_type);
    }

    public function test_replayed_settlement_creates_nothing_twice(): void
    {
        $this->pay();
        $this->pay();
        $this->assertSame(2, $this->user->entitlements()->count());
        $this->assertSame(1, Membership::where('user_id', $this->user->id)->count());
    }

    public function test_android_purchase_does_not_open_iphone(): void
    {
        $this->pay();
        $this->assertFalse(app(EntitlementService::class)->accessForType($this->user, 'iphone')['has_access']);
    }

    public function test_hardware_solution_opens_only_after_course_is_complete(): void
    {
        $this->pay();
        $gate = app(LmsHardwareGate::class);
        $this->assertSame('course_incomplete', $gate->forBase($this->user, $this->course)['reason']);
        $this->completeRequiredMaterial();
        $this->assertTrue($gate->forBase($this->user, $this->course)['has_access']);
    }

    public function test_hardware_solution_stays_closed_when_premium_has_ended_even_after_completion(): void
    {
        $this->pay();
        $this->completeRequiredMaterial();
        Entitlement::where('package_type', 'premium')->update(['expires_at' => now()->subMinute()]);

        $result = app(LmsHardwareGate::class)->forBase($this->user, $this->course);
        $this->assertFalse($result['has_access']);
        $this->assertSame(['premium_required', 'locked_entitlement'], [$result['reason'], $result['state']]);
        $this->assertTrue(app(EntitlementService::class)->accessForType($this->user, 'android')['has_access']);
    }

    public function test_expired_cancelled_or_denied_payment_grants_nothing(): void
    {
        foreach (['expire' => 'expired', 'cancel' => 'cancelled', 'deny' => 'cancelled'] as $incoming => $status) {
            $order = $this->order("VBAT-20261221-{$incoming}");
            $this->pay($incoming, order: $order)->assertOk()->assertJson(['message' => 'Webhook processed']);
            $this->assertSame($status, $order->fresh()->status);
        }
        $this->assertDatabaseCount('entitlements', 0);
        $this->assertDatabaseCount('memberships', 0);
        $this->assertDatabaseMissing('lms_notification_dispatches', ['event_type' => 'payment_settled']);
    }

    public function test_notification_for_an_unknown_order_grants_nothing(): void
    {
        $this->pay(order: new PaymentTransaction(['external_reference' => 'VBAT-20261221-UNKNOWN']))->assertNotFound();
        $this->assertDatabaseCount('entitlements', 0);
        $this->assertSame('pending', $this->transaction->fresh()->status);
        $this->assertSame(['failed', 'Transaction not found'], [WebhookLog::sole()->status, WebhookLog::sole()->error_message]);
    }

    public function test_double_payment_keeps_one_card_and_refunding_either_order_keeps_access(): void
    {
        $second = $this->order('VBAT-20261221-ANDROID2');
        $this->pay()->assertOk();
        $this->pay(order: $second)->assertOk();
        $this->assertSame(['settlement', 'settlement'], [$this->transaction->fresh()->status, $second->fresh()->status]);
        $this->assertSame(1, Membership::where('user_id', $this->user->id)->count());

        $this->pay('refund', order: $second)->assertOk();
        $this->assertTrue(app(EntitlementService::class)->accessForType($this->user, 'android')['has_access']);
        $this->assertSame(2, $this->user->entitlements()->active()->count());
        $this->assertSame('active', $this->user->fresh()->membership->status);
    }

    public function test_an_inactive_package_cannot_be_bought(): void
    {
        Http::fake();
        $this->package->update(['is_active' => false]);

        $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/payment/transactions', ['package_id' => $this->package->id, 'payment_method' => 'qris'])
            ->assertStatus(422)->assertJsonPath('error.code', 'PACKAGE_INACTIVE');
        $this->assertSame(1, PaymentTransaction::count());
        Http::assertNothingSent();
    }

    public function test_refund_revokes_access_but_keeps_kta(): void
    {
        $this->pay();
        $this->pay('refund');
        $this->assertSame(0, $this->user->entitlements()->active()->count());
        $this->assertSame('active', $this->user->fresh()->membership->status);
    }

    public function test_amount_mismatch_grants_nothing(): void
    {
        $this->pay(gross: '1000.00')->assertStatus(422);
        $this->assertDatabaseCount('entitlements', 0);
        $this->assertDatabaseCount('memberships', 0);
        $this->assertSame('pending', $this->transaction->fresh()->status);
        $this->assertSame('failed', WebhookLog::sole()->status);
    }

    public function test_partial_refund_is_recorded_without_revoking_access(): void
    {
        $this->pay();
        $this->pay('partial_refund')->assertOk();
        $transaction = $this->transaction->fresh();
        $this->assertSame('settlement', $transaction->status);
        $this->assertSame('partial_refund', $transaction->midtrans_response['transaction_status']);
        $this->assertSame(2, $this->user->entitlements()->active()->count());
    }

    public function test_late_pending_does_not_reopen_a_closed_transaction(): void
    {
        foreach (['expire' => 'expired', 'cancel' => 'cancelled'] as $incoming => $status) {
            $order = $this->order("VBAT-20261221-{$incoming}");
            $this->pay($incoming, order: $order);
            $this->pay('pending', order: $order)->assertOk();
            $this->assertSame($status, $order->fresh()->status);
        }
    }

    public function test_status_update_keeps_the_payment_link_and_never_stores_the_signature(): void
    {
        $this->transaction->update(['midtrans_response' => ['token' => 'snap-1', 'redirect_url' => 'https://example.test/snap-1']]);
        $this->pay('pending')->assertOk();
        $response = $this->transaction->fresh()->midtrans_response;
        $this->assertSame('https://example.test/snap-1', $response['redirect_url']);
        $this->assertSame('pending', $response['transaction_status']);
        $this->assertArrayNotHasKey('signature_key', $response);
    }

    public function test_second_purchase_keeps_the_same_card_and_makes_it_permanent(): void
    {
        Membership::create([
            'user_id' => $this->user->id, 'membership_number' => 'VBAT-202601-LAMA01', 'status' => 'active',
            'purchase_type' => 'manual_alumni', 'issued_at' => now()->subYear(), 'expires_at' => now()->addMonth(),
        ]);
        $this->pay();
        $this->pay(order: $this->order('VBAT-20261221-ANDROID2'));
        $card = Membership::where('user_id', $this->user->id)->sole();
        $this->assertSame('VBAT-202601-LAMA01', $card->membership_number);
        $this->assertNull($card->expires_at);
    }

    public function test_payment_of_a_deleted_account_is_still_settled(): void
    {
        $this->user->delete();
        $this->pay()->assertOk();
        $this->assertSame('settlement', $this->transaction->fresh()->status);
    }

    /** Buyer from before this fix: settled, class granted, no premium and no card. */
    private function oldBuyer(string $reference, ?string $classEnds = null, string $status = 'settlement'): PaymentTransaction
    {
        $transaction = $this->order($reference, ['status' => $status, 'user_id' => User::factory()->create()->id]);
        Entitlement::create([
            'user_id' => $transaction->user_id, 'package_type' => 'android', 'starts_at' => now()->subMonth(), 'expires_at' => $classEnds,
            'status' => $status === 'refund' ? 'revoked' : 'active', 'source' => 'purchase', 'transaction_reference' => $reference,
        ]);

        return $transaction;
    }

    public function test_backfill_is_a_dry_run_by_default(): void
    {
        $this->oldBuyer('OLD-1');
        $this->artisan('payments:backfill-grants')->expectsOutputToContain('would complete: 1')->assertSuccessful();
        $this->assertDatabaseCount('entitlements', 1);
        $this->assertDatabaseCount('memberships', 0);
    }

    public function test_backfill_apply_completes_old_buyers_once_and_skips_refunds(): void
    {
        $permanent = $this->oldBuyer('OLD-1');
        $timed = $this->oldBuyer('OLD-2', '2027-06-30 23:59:59');
        $refunded = $this->oldBuyer('OLD-3', status: 'refund');

        foreach (['Completed: 2', 'Completed: 0'] as $output) {
            $this->artisan('payments:backfill-grants', ['--apply' => true])->expectsOutputToContain($output)->assertSuccessful();
            $this->assertDatabaseCount('memberships', 2);
            $this->assertSame(2, Entitlement::where('package_type', 'premium')->count());
        }
        $premium = fn (PaymentTransaction $t) => Entitlement::where('transaction_reference', $t->external_reference)->where('package_type', 'premium')->first();
        $this->assertNull($premium($permanent)->expires_at);
        $this->assertSame('2027-06-30 23:59:59', $premium($timed)->expires_at->format('Y-m-d H:i:s'));
        $this->assertNull($premium($refunded));
        $this->assertSame(0, Membership::where('user_id', $refunded->user_id)->count());
        $this->assertSame('revoked', Entitlement::where('transaction_reference', 'OLD-3')->sole()->status);
    }
}
