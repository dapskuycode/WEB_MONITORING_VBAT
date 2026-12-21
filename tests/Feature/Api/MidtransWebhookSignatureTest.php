<?php

namespace Tests\Feature\Api;

use App\Models\Entitlement;
use App\Models\PaymentPackage;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\WebhookLog;
use App\Services\MidtransService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** BUG-029: no mock-key fallback; unverified webhooks are rejected and not logged in full. */
class MidtransWebhookSignatureTest extends TestCase
{
    use RefreshDatabase;

    private const ORDER_ID = 'VBAT-20261213-ABCDEFGH';

    private const GROSS = '150000.00';

    private function pendingTransaction(): PaymentTransaction
    {
        $package = PaymentPackage::factory()->create([
            'price' => 150000,
            'entitlements' => ['course_type' => 'android'],
        ]);

        return PaymentTransaction::create([
            'user_id' => User::factory()->create()->id,
            'payment_package_id' => $package->id,
            'external_reference' => self::ORDER_ID,
            'amount' => 150000,
            'status' => 'pending',
        ]);
    }

    private function settlementPayload(string $key): array
    {
        return [
            'order_id' => self::ORDER_ID,
            'status_code' => '200',
            'gross_amount' => self::GROSS,
            'transaction_status' => 'settlement',
            'payment_type' => 'bank_transfer',
            'va_numbers' => [['bank' => 'bca', 'va_number' => '1234567890']],
            'signature_key' => hash('sha512', self::ORDER_ID.'200'.self::GROSS.$key),
        ];
    }

    public function test_webhook_signed_with_old_mock_key_is_rejected_when_server_key_is_unset(): void
    {
        config(['services.midtrans.server_key' => null]);
        $transaction = $this->pendingTransaction();

        $this->postJson('/api/v1/webhooks/midtrans', $this->settlementPayload('SB-Mid-server-mock-key'))
            ->assertStatus(400)
            ->assertExactJson(['error' => 'Invalid signature']);

        $this->assertSame('pending', $transaction->fresh()->status);
        $this->assertDatabaseCount('entitlements', 0);
    }

    public function test_webhook_with_empty_signature_is_rejected_when_server_key_is_unset(): void
    {
        config(['services.midtrans.server_key' => '']);
        $transaction = $this->pendingTransaction();

        $payload = $this->settlementPayload('');
        $payload['signature_key'] = hash('sha512', self::ORDER_ID.'200'.self::GROSS);

        $this->postJson('/api/v1/webhooks/midtrans', $payload)->assertStatus(400);
        $this->assertSame('pending', $transaction->fresh()->status);
    }

    public function test_invalid_signature_does_not_store_full_payload(): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-test-key']);
        $transaction = $this->pendingTransaction();

        $this->postJson('/api/v1/webhooks/midtrans', $this->settlementPayload('wrong-key'))
            ->assertStatus(400)
            ->assertExactJson(['error' => 'Invalid signature']);

        $this->assertSame('pending', $transaction->fresh()->status);
        $log = WebhookLog::sole();
        $this->assertSame('failed', $log->status);
        $this->assertFalse($log->signature_valid);
        $this->assertSame(self::ORDER_ID, $log->external_id);
        $this->assertSame(['order_id' => self::ORDER_ID], $log->payload);
        $this->assertStringNotContainsString('va_number', json_encode($log->getAttributes()));
    }

    public function test_valid_signature_with_configured_key_is_processed(): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-test-key']);
        $transaction = $this->pendingTransaction();

        $this->postJson('/api/v1/webhooks/midtrans', $this->settlementPayload('SB-Mid-server-test-key'))
            ->assertOk()
            ->assertJson(['message' => 'Webhook processed']);

        $transaction->refresh();
        $this->assertSame('settlement', $transaction->status);
        $this->assertNotNull($transaction->settled_at);
        $this->assertDatabaseHas('entitlements', [
            'user_id' => $transaction->user_id,
            'package_type' => 'android',
            'status' => 'active',
            'source' => 'purchase',
            'transaction_reference' => self::ORDER_ID,
        ]);
        $this->assertTrue(Entitlement::hasAccess($transaction->user_id, 'android'));
        $this->assertDatabaseCount('entitlements', 2); // class + premium
        $log = WebhookLog::sole();
        $this->assertSame('processed', $log->status);
        $this->assertTrue($log->signature_valid);
        $this->assertSame('settlement', $log->payload['transaction_status']);
    }

    /** Every entitlement of the order (class and premium) has this status. */
    private function assertGrantStatus(string $status): void
    {
        $this->assertSame([$status, $status], Entitlement::where('transaction_reference', self::ORDER_ID)->pluck('status')->all());
    }

    private function sendStatus(string $status): TestResponse
    {
        $payload = ['transaction_status' => $status] + $this->settlementPayload('SB-Mid-server-test-key');

        return $this->postJson('/api/v1/webhooks/midtrans', $payload);
    }

    /** BUG-031: Midtrans refunds arrive for settled transactions and must revoke access. */
    public function test_refund_of_settled_transaction_revokes_entitlement(): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-test-key']);
        $transaction = $this->pendingTransaction();

        $this->sendStatus('settlement')->assertOk();
        $this->assertTrue(Entitlement::hasAccess($transaction->user_id, 'android'));

        $this->sendStatus('refund')->assertOk()->assertJson(['message' => 'Webhook processed']);

        $this->assertSame('refund', $transaction->fresh()->status);
        $this->assertGrantStatus('revoked');
        $this->assertFalse(Entitlement::hasAccess($transaction->user_id, 'android'));
    }

    public function test_chargeback_of_settled_transaction_revokes_entitlement(): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-test-key']);
        $transaction = $this->pendingTransaction();

        $this->sendStatus('settlement')->assertOk();
        $this->sendStatus('chargeback')->assertOk();

        $this->assertSame('refund', $transaction->fresh()->status);
        $this->assertGrantStatus('revoked');
    }

    public function test_late_settlement_does_not_overwrite_refund_committed_before_the_row_lock(): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-test-key']);
        $transaction = $this->pendingTransaction();

        // Simulate a racing refund: it commits right after the unlocked pre-check read the row as pending.
        $raced = false;
        PaymentTransaction::retrieved(function (PaymentTransaction $t) use (&$raced) {
            if (! $raced && $t->status === 'pending') {
                $raced = true;
                DB::table('payment_transactions')->where('id', $t->id)->update(['status' => 'refund']);
            }
        });

        $this->sendStatus('settlement')->assertOk()->assertJson(['message' => 'Already processed']);

        $this->assertTrue($raced);
        $this->assertSame('refund', $transaction->fresh()->status);
        $this->assertDatabaseCount('entitlements', 0);
        $this->assertSame('processed', WebhookLog::sole()->status);
    }

    public function test_refund_revokes_only_entitlements_of_the_refunded_order(): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-test-key']);
        $transaction = $this->pendingTransaction();
        $other = Entitlement::create([
            'user_id' => $transaction->user_id,
            'package_type' => 'android',
            'status' => 'active',
            'source' => 'purchase',
            'transaction_reference' => 'VBAT-20261201-OTHERORD',
        ]);

        $this->sendStatus('settlement')->assertOk();
        $this->sendStatus('refund')->assertOk();

        $this->assertGrantStatus('revoked');
        $this->assertSame('active', $other->fresh()->status);
        $this->assertTrue(Entitlement::hasAccess($transaction->user_id, 'android'));
    }

    public function test_chargeback_replay_is_ignored(): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-test-key']);
        $transaction = $this->pendingTransaction();

        $this->sendStatus('settlement')->assertOk();
        $this->sendStatus('chargeback')->assertOk()->assertJson(['message' => 'Webhook processed']);
        $this->sendStatus('chargeback')->assertOk()->assertJson(['message' => 'Already processed']);

        $this->assertSame('refund', $transaction->fresh()->status);
        $this->assertGrantStatus('revoked');
    }

    public function test_repeated_settlement_and_late_non_reversal_statuses_are_ignored(): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-test-key']);
        $transaction = $this->pendingTransaction();

        $this->sendStatus('settlement')->assertOk();
        $this->sendStatus('settlement')->assertOk()->assertJson(['message' => 'Already processed']);
        $this->sendStatus('expire')->assertOk()->assertJson(['message' => 'Already processed']);

        $this->assertSame('settlement', $transaction->fresh()->status);
        $this->assertDatabaseCount('entitlements', 2); // class + premium
        $this->assertGrantStatus('active');
    }

    public function test_refund_is_terminal_and_replays_are_ignored(): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-test-key']);
        $transaction = $this->pendingTransaction();

        $this->sendStatus('settlement')->assertOk();
        $this->sendStatus('refund')->assertOk();
        $this->sendStatus('refund')->assertOk()->assertJson(['message' => 'Already processed']);
        $this->sendStatus('settlement')->assertOk()->assertJson(['message' => 'Already processed']);

        $this->assertSame('refund', $transaction->fresh()->status);
        $this->assertDatabaseCount('entitlements', 2); // class + premium
        $this->assertGrantStatus('revoked');
    }

    /** Oddity: refund for an unpaid transaction marks it refunded (terminal), revokes any linked grant and blocks a later settlement. */
    public function test_refund_of_pending_transaction_is_terminal_and_revokes_linked_entitlements(): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-test-key']);
        $transaction = $this->pendingTransaction();
        $entitlement = Entitlement::create([
            'user_id' => $transaction->user_id,
            'package_type' => 'android',
            'status' => 'active',
            'source' => 'purchase',
            'transaction_reference' => self::ORDER_ID,
        ]);

        $this->sendStatus('refund')->assertOk();

        $this->assertSame('refund', $transaction->fresh()->status);
        $this->assertSame('revoked', $entitlement->fresh()->status);

        $this->sendStatus('settlement')->assertOk()->assertJson(['message' => 'Already processed']);
        $this->assertSame('refund', $transaction->fresh()->status);
        $this->assertFalse(Entitlement::hasAccess($transaction->user_id, 'android'));
    }

    public function test_transaction_status_lookup_fails_clearly_without_server_key(): void
    {
        config(['services.midtrans.server_key' => null]);
        Http::fake();

        try {
            app(MidtransService::class)->getTransactionStatus(self::ORDER_ID);
            $this->fail('Expected getTransactionStatus to throw without a server key.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('server key is not configured', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    /** BUG-030: the relation must use payment_package_id, not the guessed package_id. */
    public function test_transaction_package_relation_and_endpoints_return_the_package(): void
    {
        $transaction = $this->pendingTransaction();

        $loaded = PaymentTransaction::with('package')->find($transaction->id);
        $this->assertNotNull($loaded->package);
        $this->assertSame($transaction->payment_package_id, $loaded->package->id);

        $user = User::find($transaction->user_id);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/payment/transactions')
            ->assertOk()
            ->assertJsonPath('data.0.package.id', $transaction->payment_package_id);
        $this->actingAs($user, 'sanctum')->getJson("/api/v1/payment/transactions/{$transaction->id}")
            ->assertOk()
            ->assertJsonPath('data.package.id', $transaction->payment_package_id);
    }

    public function test_snap_transaction_fails_clearly_without_server_key(): void
    {
        config(['services.midtrans.server_key' => null]);
        Http::fake();
        $package = PaymentPackage::factory()->create();

        try {
            app(MidtransService::class)->createTransaction(User::factory()->create(), $package);
            $this->fail('Expected createTransaction to throw without a server key.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('server key is not configured', $e->getMessage());
        }

        Http::assertNothingSent();
        $this->assertDatabaseCount('payment_transactions', 0);
    }
}
