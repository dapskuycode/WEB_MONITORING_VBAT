<?php

namespace Tests\Feature;

use App\Models\Entitlement;
use App\Models\Membership;
use App\Models\PaymentPackage;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class PaymentSyncTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'SB-Mid-server-test-key';

    private User $user;

    private PaymentPackage $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-21 10:00:00');
        config(['services.midtrans.server_key' => self::KEY]);
        Http::preventStrayRequests();
        $this->user = User::factory()->create(['role' => 'student']);
        $this->package = PaymentPackage::factory()->create(['price' => 800000, 'entitlements' => ['course_type' => 'android']]);
    }

    private function pending(int $minutesAgo = 5, string $reference = 'VBAT-20261221-SYNC0001'): PaymentTransaction
    {
        $transaction = PaymentTransaction::create([
            'user_id' => $this->user->id, 'payment_package_id' => $this->package->id, 'external_reference' => $reference,
            'amount' => 800000, 'status' => 'pending', 'midtrans_response' => ['redirect_url' => 'https://example.test/snap'],
        ]);
        $transaction->forceFill(['created_at' => now()->subMinutes($minutesAgo), 'updated_at' => now()->subMinutes($minutesAgo)])->saveQuietly();

        return $transaction;
    }

    /** @param array<string, mixed> $body */
    private function fakeStatus(array $body, int $http = 200): void
    {
        Http::fake(['api.sandbox.midtrans.com/v2/*/status' => Http::response($body, $http)]);
    }

    /** @return array<string, mixed> */
    private function statusPayload(string $status, string $gross = '800000.00'): array
    {
        return ['status_code' => $status === 'pending' ? '201' : '200', 'transaction_status' => $status, 'gross_amount' => $gross,
            'payment_type' => 'bank_transfer', 'signature_key' => 'secret-signature'];
    }

    public function test_command_settles_a_payment_whose_webhook_was_missed(): void
    {
        $transaction = $this->pending();
        $this->fakeStatus($this->statusPayload('settlement'));

        $this->artisan('payments:sync-pending')->assertSuccessful();
        $this->artisan('payments:sync-pending')->assertSuccessful();

        $this->assertSame('settlement', $transaction->fresh()->status);
        $this->assertSame(1, Membership::where('user_id', $this->user->id)->count());
        $this->assertTrue(Entitlement::hasAccess($this->user->id, 'android'));
        Http::assertSentCount(1);
    }

    public function test_transaction_without_a_chosen_method_stays_pending(): void
    {
        $transaction = $this->pending();
        $this->fakeStatus(['status_code' => '404', 'status_message' => "Transaction doesn't exist."], 404);

        $this->artisan('payments:sync-pending')->assertSuccessful();

        $this->assertSame('pending', $transaction->fresh()->status);
    }

    public function test_abandoned_transaction_expires_after_25_hours(): void
    {
        $old = $this->pending(25 * 60 + 1);
        $recent = $this->pending(24 * 60, 'VBAT-20261220-SYNC0002');
        // Midtrans also reports "not found" as HTTP 200 with status_code 404 in the body.
        $this->fakeStatus(['status_code' => '404']);

        $this->artisan('payments:sync-pending')->assertSuccessful();

        $this->assertSame('expired', $old->fresh()->status);
        $this->assertSame('pending', $recent->fresh()->status);
    }

    public function test_command_skips_orders_that_are_too_new_closed_or_denied_more_than_48_hours_ago(): void
    {
        $this->pending(1, 'TOO-NEW');
        $this->pending(48 * 60 + 1, 'DENIED-LONG-AGO')->update(['status' => 'cancelled']);
        $this->pending(10, 'CLOSED')->update(['status' => 'expired']);
        $this->pending(10, 'DUE');
        $this->fakeStatus($this->statusPayload('pending'));

        $this->artisan('payments:sync-pending')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/DUE/'));
    }

    public function test_an_order_left_pending_by_a_long_outage_is_still_closed(): void
    {
        $forgotten = $this->pending(24 * 24 * 60, 'VBAT-20261127-SYNC0003');
        $this->fakeStatus(['status_code' => '404']);

        $this->artisan('payments:sync-pending')->assertSuccessful();

        $this->assertSame('expired', $forgotten->fresh()->status);
    }

    public function test_command_runs_every_five_minutes_without_overlap(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'payments:sync-pending'));
        $this->assertSame('*/5 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_a_failed_sync_never_closes_a_payable_transaction_nor_stops_the_others(): void
    {
        Log::spy();
        $transactions = [];
        foreach (['DOWN', 'BUSY', 'DENIED', 'EMPTY', 'WRONG-AMOUNT'] as $reference) {
            $transactions[] = $this->pending(26 * 60, $reference);
        }
        $paid = $this->pending(26 * 60, 'PAID');
        Http::fake([
            '*/DOWN/status' => Http::failedConnection(),
            '*/BUSY/status' => Http::response('gateway-error-body', 502),
            '*/DENIED/status' => Http::response(['status_code' => '401', 'status_message' => 'gateway-error-body']),
            '*/EMPTY/status' => Http::response('', 200),
            '*/WRONG-AMOUNT/status' => Http::response($this->statusPayload('settlement', '1000.00')),
            '*/PAID/status' => Http::response($this->statusPayload('settlement')),
        ]);

        $this->artisan('payments:sync-pending')->assertFailed();

        foreach ($transactions as $transaction) {
            $this->assertSame('pending', $transaction->fresh()->status, $transaction->external_reference);
        }
        $this->assertSame('settlement', $paid->fresh()->status);
        Log::shouldNotHaveReceived('warning', fn ($message, $context = []) => str_contains($message.json_encode($context), 'gateway-error-body')
            || str_contains($message.json_encode($context), self::KEY));
    }

    public function test_opening_a_pending_transaction_checks_midtrans_at_most_every_10_seconds(): void
    {
        $transaction = $this->pending();
        $this->fakeStatus($this->statusPayload('pending'));
        $url = "/api/v1/payment/transactions/{$transaction->id}";
        $this->actingAs($this->user, 'sanctum');

        $response = $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.package.id', $this->package->id)
            ->assertJsonPath('data.midtrans_response.redirect_url', 'https://example.test/snap');
        $this->assertStringNotContainsString('secret-signature', $response->getContent());
        $this->travel(5)->seconds();
        $this->getJson($url)->assertOk();
        Http::assertSentCount(1);

        $this->travel(6)->seconds();
        $this->getJson($url)->assertOk();
        Http::assertSentCount(2);
    }

    public function test_opening_a_paid_transaction_returns_the_new_status_at_once(): void
    {
        $transaction = $this->pending();
        $this->fakeStatus($this->statusPayload('settlement'));

        $this->actingAs($this->user, 'sanctum')->getJson("/api/v1/payment/transactions/{$transaction->id}")
            ->assertOk()->assertJsonPath('data.status', 'settlement');
        $this->assertTrue(Entitlement::hasAccess($this->user->id, 'android'));
    }

    public function test_transaction_detail_still_answers_when_midtrans_is_down(): void
    {
        $transaction = $this->pending(26 * 60);
        Http::fake(['*' => Http::failedConnection()]);
        $url = "/api/v1/payment/transactions/{$transaction->id}";

        $this->actingAs($this->user, 'sanctum')->getJson($url)->assertOk()->assertJsonPath('data.status', 'pending');
        // The next poll must not wait for the dead gateway again.
        $this->getJson($url)->assertOk();
        Http::assertSentCount(1);
    }

    public function test_connection_failure_while_creating_returns_503_and_marks_the_row_failed(): void
    {
        Http::fake(['*' => Http::failedConnection()]);

        $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/payment/transactions', ['package_id' => $this->package->id])
            ->assertStatus(503)->assertJsonPath('error.code', 'PAYMENT_GATEWAY_UNAVAILABLE');

        $this->assertSame('failed', PaymentTransaction::sole()->status);
    }

    public function test_gateway_error_body_is_not_returned_to_the_client(): void
    {
        Http::fake(['*' => Http::response(['error_messages' => ['gateway-error-body']], 401)]);

        $response = $this->actingAs($this->user, 'sanctum')->postJson('/api/v1/payment/transactions', ['package_id' => $this->package->id])->assertStatus(503);

        $this->assertStringNotContainsString('gateway-error-body', $response->getContent());
        $this->assertSame('failed', PaymentTransaction::sole()->status);
    }

    public function test_creating_transactions_is_limited_to_ten_per_minute(): void
    {
        Http::fake(['*' => Http::response(['token' => 't', 'redirect_url' => 'https://example.test'], 201)]);
        $this->actingAs($this->user, 'sanctum');
        foreach (range(1, 10) as $i) {
            $this->postJson('/api/v1/payment/transactions', ['package_id' => $this->package->id])->assertSuccessful();
        }
        $this->postJson('/api/v1/payment/transactions', ['package_id' => $this->package->id])->assertStatus(429);
    }

    public function test_finish_page_sends_the_buyer_back_to_the_app(): void
    {
        $this->get('/payment/finish?order_id=X&transaction_status=settlement')->assertOk()->assertSee('Kembali ke aplikasi');
    }
}
