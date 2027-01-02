<?php

namespace Tests\Feature\WhiteBox;

use App\Exceptions\PaymentAmountMismatchException;
use App\Models\Entitlement;
use App\Models\PaymentPackage;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\WebhookLog;
use App\Services\MidtransService;
use App\Services\PaymentSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Basis paths of PaymentSettlementService::apply and MidtransService::checkout that no other test walks. See docs/testing/white-box.md. */
class PaymentPathsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private PaymentPackage $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 10:00:00');
        config(['services.midtrans.server_key' => 'k']);
        $this->user = User::factory()->create();
        $this->package = PaymentPackage::factory()->create(['code' => 'android', 'price' => 800000, 'type' => 'one_time', 'entitlements' => ['course_type' => ['android']]]);
    }

    /** @param array<string, mixed> $attributes */
    private function order(array $attributes = []): PaymentTransaction
    {
        static $number = 0;

        return PaymentTransaction::create(['user_id' => $this->user->id, 'payment_package_id' => $this->package->id, 'external_reference' => 'VBAT-WB-'.++$number,
            'amount' => 800000, 'status' => 'pending', ...$attributes]);
    }

    /** @param array<string, mixed> $payload */
    private function apply(PaymentTransaction $order, string $status, array $payload = []): bool
    {
        return app(PaymentSettlementService::class)->apply($order, ['transaction_status' => $status, 'status_code' => '200', 'gross_amount' => '800000.00', ...$payload]);
    }

    public function test_apply_an_unknown_status_changes_neither_status_nor_access(): void
    {
        $order = $this->order();

        $this->assertTrue($this->apply($order, 'authorize'));

        $this->assertSame(['pending', 'authorize'], [$order->fresh()->status, $order->fresh()->midtrans_response['transaction_status']]);
        $this->assertDatabaseCount('entitlements', 0);
    }

    public function test_apply_a_message_without_an_amount_is_a_mismatch(): void
    {
        $order = $this->order();
        try {
            $this->apply($order, 'settlement', ['gross_amount' => null]);
            $this->fail('A payment without an amount was accepted');
        } catch (PaymentAmountMismatchException) {
            $this->assertSame('pending', $order->fresh()->status);
            $this->assertDatabaseCount('entitlements', 0);
        }
    }

    public function test_apply_the_first_cancel_time_stays_and_a_late_payment_still_opens_the_class(): void
    {
        $order = $this->order();
        $this->assertTrue($this->apply($order, 'cancel'));
        $this->travel(5)->minutes();
        $this->assertFalse($this->apply($order, 'deny'));
        $this->assertSame('2026-12-22 10:00:00', $order->fresh()->cancelled_at->format('Y-m-d H:i:s'));

        $this->assertTrue($this->apply($order, 'settlement'));
        $this->assertSame('settlement', $order->fresh()->status);
        $this->assertTrue($this->user->entitlements()->active()->where('package_type', 'android')->exists());
    }

    /** @param array<string, mixed> $terms */
    #[DataProvider('terms')]
    public function test_apply_the_end_date_follows_the_terms_of_the_order(array $terms, ?string $end): void
    {
        $order = $this->order(['package_snapshot' => ['course_types' => ['android'], 'type' => 'one_time', 'subscription_months' => null, 'access_days' => null, ...$terms]]);

        $this->apply($order, 'settlement');

        $this->assertSame([$end, $end], $this->user->entitlements()->orderBy('package_type')->get()->map(fn ($grant) => $grant->expires_at?->format('Y-m-d H:i:s'))->all());
    }

    /** @return array<string, array{array<string, mixed>, ?string}> */
    public static function terms(): array
    {
        return [
            'days' => [['type' => 'subscription', 'access_days' => 30], '2027-01-21 10:00:00'],
            'months' => [['type' => 'subscription', 'subscription_months' => 3], '2027-03-22 10:00:00'],
            'subscription without a length' => [['type' => 'subscription'], null],
            'one time ignores months' => [['subscription_months' => 3], null],
        ];
    }

    public function test_apply_adds_only_the_access_that_this_order_did_not_give_yet(): void
    {
        $order = $this->order();
        Entitlement::create(['user_id' => $this->user->id, 'package_type' => 'android', 'status' => 'active', 'source' => 'purchase', 'transaction_reference' => $order->external_reference]);

        $this->apply($order, 'settlement');

        $this->assertSame(['android', 'premium'], $this->user->entitlements()->orderBy('package_type')->pluck('package_type')->all());
    }

    public function test_the_webhook_reports_a_failure_to_midtrans_without_its_cause_and_can_be_sent_again(): void
    {
        $order = $this->order();
        $send = fn () => $this->postJson('/api/v1/webhooks/midtrans', ['order_id' => $order->external_reference, 'status_code' => '200', 'gross_amount' => '800000.00', 'transaction_status' => 'settlement',
            'signature_key' => hash('sha512', $order->external_reference.'200800000.00k')]);
        $real = app(PaymentSettlementService::class);
        $this->mock(PaymentSettlementService::class, fn ($mock) => $mock->shouldReceive('apply')->twice()->andReturnUsing(function (...$arguments) use ($real) {
            static $calls = 0;

            return $calls++ === 0 ? throw new \RuntimeException('deadlock on host db-01') : $real->apply(...$arguments);
        }));

        $response = $send()->assertStatus(500);
        $this->assertStringNotContainsString('db-01', $response->getContent());
        $this->assertSame(['failed', 1], array_values(WebhookLog::sole()->only(['status', 'retry_count'])));

        $send()->assertOk();
        $this->assertSame('settlement', $order->fresh()->status);
    }

    /** @param array<string, mixed> $options */
    private function checkout(array $options = []): array
    {
        return app(MidtransService::class)->checkout($this->user, $this->package, null, $options['replace'] ?? false);
    }

    public function test_checkout_closes_an_order_without_a_link_and_returns_the_next_open_one(): void
    {
        Http::fake(['*/cancel' => Http::response(['status_code' => '404'], 404)]);
        $open = $this->order(['midtrans_response' => ['token' => 't', 'redirect_url' => 'https://example.test/1']]);
        $broken = $this->order();

        $result = $this->checkout();

        $this->assertSame([false, $open->id], [$result['created'], $result['order']['transaction_id']]);
        $this->assertSame(['pending', 'failed'], [$open->fresh()->status, $broken->fresh()->status]);
    }

    public function test_checkout_stops_when_the_old_order_is_paid_while_it_is_being_cancelled(): void
    {
        $order = $this->order(['midtrans_response' => ['token' => 't', 'redirect_url' => 'https://example.test/1']]);
        Http::fake(function (Request $request) use ($order) {
            $this->apply($order, 'settlement');

            return Http::response(['status_code' => '200', 'transaction_status' => 'cancel']);
        });

        try {
            $this->checkout(['replace' => true]);
            $this->fail('A second order was offered next to a paid one');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('changed while it was being cancelled', $e->getMessage());
        }
        $this->assertSame('settlement', $order->fresh()->status);
        $this->assertSame(1, PaymentTransaction::count());
    }

    public function test_checkout_without_a_server_key_creates_nothing(): void
    {
        config(['services.midtrans.server_key' => null]);
        Http::fake();
        try {
            $this->checkout();
            $this->fail('An order was created without a key');
        } catch (\RuntimeException) {
            Http::assertNothingSent();
            $this->assertSame(0, PaymentTransaction::count());
        }
    }

    public function test_checkout_uses_the_live_gateway_only_in_production(): void
    {
        Http::fake(['*' => Http::response(['token' => 't', 'redirect_url' => 'https://example.test/1'], 201)]);
        $this->checkout();
        config(['services.midtrans.is_production' => true]);
        $this->user = User::factory()->create();
        $this->checkout();

        $this->assertSame(['app.sandbox.midtrans.com', 'app.midtrans.com'], Http::recorded()->map(fn ($pair) => parse_url($pair[0]->url(), PHP_URL_HOST))->all());
    }
}
