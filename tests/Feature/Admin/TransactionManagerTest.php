<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\TransactionManager;
use App\Models\Membership;
use App\Models\PaymentPackage;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\WebhookLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class TransactionManagerTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'SB-Mid-server-test-key';

    private User $admin;

    private PaymentPackage $package;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.midtrans.server_key' => self::KEY]);
        Http::preventStrayRequests();
        $this->admin = User::factory()->create(['role' => 'super_admin']);
        $this->package = PaymentPackage::factory()->create(['price' => 800000, 'entitlements' => ['course_type' => 'android']]);
    }

    private function transaction(string $email, string $reference, string $status = 'pending'): PaymentTransaction
    {
        return PaymentTransaction::create([
            'user_id' => User::factory()->create(['role' => 'student', 'email' => $email])->id,
            'payment_package_id' => $this->package->id, 'external_reference' => $reference,
            'amount' => 800000, 'status' => $status,
        ]);
    }

    public function test_only_super_admin_may_open_the_page(): void
    {
        foreach (['instructor', 'sponsor', 'student'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get('/admin/transactions')->assertForbidden();
            Livewire::actingAs($user)->test(TransactionManager::class)->assertForbidden();
        }

        $this->actingAs($this->admin)->get('/admin/transactions')->assertOk()->assertSee('Transaksi');
    }

    public function test_search_by_email_or_reference_and_filter_by_status(): void
    {
        $this->transaction('andi@example.test', 'VBAT-REF-ANDI');
        $this->transaction('budi@example.test', 'VBAT-REF-BUDI', 'settlement');

        Livewire::actingAs($this->admin)->test(TransactionManager::class)
            ->set('search', 'andi@')->assertSee('VBAT-REF-ANDI')->assertDontSee('VBAT-REF-BUDI')
            ->set('search', 'REF-BUDI')->assertSee('VBAT-REF-BUDI')->assertDontSee('VBAT-REF-ANDI')
            ->set('search', '')->set('status', 'pending')->assertSee('VBAT-REF-ANDI')->assertDontSee('VBAT-REF-BUDI')
            // A status filter must still apply while searching.
            ->set('search', 'budi@')->assertDontSee('VBAT-REF-BUDI');
    }

    public function test_sync_settles_the_transaction_and_issues_the_card(): void
    {
        $transaction = $this->transaction('andi@example.test', 'VBAT-REF-ANDI');
        Http::fake(['api.sandbox.midtrans.com/v2/*/status' => Http::response([
            'status_code' => '200', 'transaction_status' => 'settlement', 'gross_amount' => '800000.00', 'payment_type' => 'qris',
        ])]);

        Livewire::actingAs($this->admin)->test(TransactionManager::class)
            ->call('syncTransaction', $transaction->id)
            ->assertSee('Status disinkronkan');

        $this->assertSame('settlement', $transaction->refresh()->status);
        $this->assertTrue(Membership::where('user_id', $transaction->user_id)->exists());
    }

    public function test_gateway_error_shows_a_message_and_changes_nothing(): void
    {
        $transaction = $this->transaction('andi@example.test', 'VBAT-REF-ANDI');
        Http::fake(['api.sandbox.midtrans.com/v2/*/status' => Http::response(['status_message' => 'boom'], 500)]);

        Livewire::actingAs($this->admin)->test(TransactionManager::class)
            ->call('syncTransaction', $transaction->id)
            ->assertSee('Gagal menghubungi Midtrans')
            ->assertDontSee(self::KEY);

        $this->assertSame('pending', $transaction->refresh()->status);
        $this->assertSame(0, Membership::count());
    }

    public function test_detail_shows_webhook_logs_without_the_signature(): void
    {
        $transaction = $this->transaction('andi@example.test', 'VBAT-REF-ANDI');
        WebhookLog::create([
            'webhook_type' => 'midtrans', 'external_id' => 'VBAT-REF-ANDI', 'status' => 'processed', 'signature_valid' => true,
            'payload' => ['transaction_status' => 'pending', 'signature_key' => 'secret-signature-value'],
        ]);

        Livewire::actingAs($this->admin)->test(TransactionManager::class)
            ->call('show', $transaction->id)
            ->assertSee('Log webhook')
            ->assertSee('transaction_status')
            ->assertDontSee('signature_key')
            ->assertDontSee('secret-signature-value')
            ->assertDontSee(self::KEY);
    }
}
