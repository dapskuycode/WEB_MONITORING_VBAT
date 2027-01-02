<?php

namespace Tests\Feature\Api;

use App\Models\PaymentPackage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MidtransNotificationUrlTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_snap_request_tells_midtrans_where_to_send_the_payment_notification(): void
    {
        config()->set('services.midtrans.server_key', 'SB-Mid-server-test-key');
        config()->set('app.url', 'http://157.173.97.6:8088');
        Http::fake(['https://app.sandbox.midtrans.com/*' => Http::response(['token' => 'snap-token', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap'], 201)]);
        $package = PaymentPackage::factory()->create(['is_active' => true]);

        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/payment/transactions', ['package_id' => $package->id])
            ->assertCreated();

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/snap/v1/transactions')
            && $r->header('X-Override-Notification') === ['http://157.173.97.6:8088/api/v1/webhooks/midtrans']);
    }

    public function test_the_notification_url_can_be_set_explicitly(): void
    {
        config()->set('services.midtrans.server_key', 'SB-Mid-server-test-key');
        config()->set('services.midtrans.notification_url', 'https://vbat.example/api/v1/webhooks/midtrans');
        Http::fake(['https://app.sandbox.midtrans.com/*' => Http::response(['token' => 'snap-token', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap'], 201)]);
        $package = PaymentPackage::factory()->create(['is_active' => true]);

        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/payment/transactions', ['package_id' => $package->id])
            ->assertCreated();

        Http::assertSent(fn (Request $r) => $r->header('X-Override-Notification') === ['https://vbat.example/api/v1/webhooks/midtrans']);
    }

    public function test_the_buyer_returns_to_our_page_after_a_finished_and_after_a_failed_payment(): void
    {
        config()->set('services.midtrans.server_key', 'SB-Mid-server-test-key');
        config()->set('app.url', 'http://157.173.97.6:8088');
        Http::fake(['https://app.sandbox.midtrans.com/*' => Http::response(['token' => 'snap-token', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap'], 201)]);
        $package = PaymentPackage::factory()->create(['is_active' => true]);

        $this->actingAs(User::factory()->create())
            ->postJson('/api/v1/payment/transactions', ['package_id' => $package->id])
            ->assertCreated();

        Http::assertSent(fn (Request $r) => ($r['callbacks'] ?? null) === [
            'finish' => 'http://157.173.97.6:8088/payment/finish',
            'error' => 'http://157.173.97.6:8088/payment/finish',
        ]);
    }
}
