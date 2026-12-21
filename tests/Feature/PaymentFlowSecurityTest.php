<?php

namespace Tests\Feature;

use App\Models\Membership;
use App\Models\PaymentPackage;
use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PaymentFlowSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_transaction_enforces_server_price_and_supports_va_and_qris(): void
    {
        config()->set('services.midtrans.server_key', 'SB-Mid-server-test-key');
        config()->set('services.midtrans.is_production', false);

        Http::fake([
            'https://app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-123',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-123',
            ], 201),
        ]);

        $user = User::factory()->create(['role' => 'student']);
        $package = PaymentPackage::create([
            'code' => 'bundling_pro',
            'name' => 'Paket Bundling',
            'description' => 'Android + iPhone',
            'price' => 2500000,
            'type' => 'one_time',
            'entitlements' => ['android', 'iphone'],
            'subscription_months' => 12,
            'is_active' => true,
            'sort_order' => 1,
        ]);

        Sanctum::actingAs($user);

        // Client attempts to spoof price=100; server MUST ignore it and bill 2500000
        $res = $this->postJson('/api/v1/payment/transactions', [
            'package_id' => $package->id,
            'payment_method' => 'qris',
            'price' => 100,
            'amount' => 100,
        ])->assertStatus(201);

        $res->assertJsonPath('data.amount', 2500000)
            ->assertJsonPath('data.snap_token', 'snap-token-123');

        $this->assertDatabaseHas('payment_transactions', [
            'user_id' => $user->id,
            'payment_package_id' => $package->id,
            'amount' => 2500000,
            'payment_method' => 'qris',
            'status' => 'pending',
        ]);

        Http::assertSent(function ($request) {
            return $request['transaction_details']['gross_amount'] === 2500000
                && count($request['enabled_payments']) === 9;
        });

        // Also test Virtual Account method, with another buyer: the first one would get the open order back
        Sanctum::actingAs(User::factory()->create(['role' => 'student']));
        $this->postJson('/api/v1/payment/transactions', [
            'package_id' => $package->id,
            'payment_method' => 'va_bca',
        ])->assertStatus(201)->assertJsonPath('data.payment_method', 'va_bca');
        // The chosen method is only stored: the order can still be paid any supported way
        Http::assertNotSent(fn ($request) => count($request['enabled_payments']) !== 9);

        // Invalid payment_method rejected
        $this->postJson('/api/v1/payment/transactions', [
            'package_id' => $package->id,
            'payment_method' => 'crypto_bypass',
        ])->assertStatus(422)->assertJsonValidationErrors(['payment_method']);

        // Other user cannot view transaction detail (IDOR check)
        $other = User::factory()->create(['role' => 'student']);
        $txId = PaymentTransaction::firstOrFail()->id;
        Sanctum::actingAs($other);
        $this->getJson("/api/v1/payment/transactions/{$txId}")->assertStatus(404);
    }

    public function test_public_qr_verification_web_pages_work_without_login(): void
    {
        $user = User::factory()->create(['name' => 'Andi Pratama', 'role' => 'student']);
        $membership = Membership::create([
            'user_id' => $user->id,
            'membership_number' => 'VBAT-202612-TEST99',
            'status' => 'active',
            'purchase_type' => 'bundling',
            'issued_at' => now(),
        ]);

        $this->get("/membership/verify/{$membership->membership_number}")
            ->assertOk()
            ->assertSee('KTA VBAT Aktif');

        $this->get('/membership/verify/VBAT-UNKNOWN-000')
            ->assertStatus(404);

        $this->get('/verify/UNKNOWN-CERT-000')
            ->assertStatus(404);
    }
}
