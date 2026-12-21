<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\AlumniShopManager;
use App\Models\AlumniShop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class AlumniShopManagerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'super_admin']);
    }

    private function manager(): Testable
    {
        return Livewire::actingAs($this->admin())->test(AlumniShopManager::class);
    }

    private function shop(array $extra = []): AlumniShop
    {
        return AlumniShop::create($extra + [
            'user_id' => User::factory()->create()->id, 'shop_name' => 'Maju Cell', 'address' => 'Jl. Melati 1',
            'whatsapp_number' => '081200000001', 'is_public_opt_in' => true,
        ]);
    }

    public function test_a_pending_shop_is_listed_and_approval_publishes_it(): void
    {
        $shop = $this->shop();
        $this->getJson('/api/v1/alumni/shops')->assertJsonCount(0, 'data');

        $this->manager()->assertSee('Maju Cell')->call('approve', $shop->id)->assertDontSee('Maju Cell')
            ->call('showTab', 'approved')->assertSee('Maju Cell');

        $this->getJson('/api/v1/alumni/shops')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Maju Cell');
        $this->assertNotNull($shop->fresh()->verified_at);
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'alumni_shop.moderated', 'target_id' => $shop->id]);
    }

    public function test_rejecting_needs_a_reason(): void
    {
        $shop = $this->shop(['verification_status' => 'approved']);

        $component = $this->manager()->call('showTab', 'approved')->call('startReject', $shop->id)
            ->call('reject')->assertHasErrors('reason');
        $this->assertSame('approved', $shop->fresh()->verification_status);

        $component->set('reason', 'Alamat tidak ditemukan.')->call('reject')->assertHasNoErrors();
        $this->assertSame('rejected', $shop->fresh()->verification_status);
        $this->getJson('/api/v1/alumni/shops')->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('admin_audit_logs', ['target_id' => $shop->id, 'reason' => 'Alamat tidak ditemukan.']);

        Sanctum::actingAs($this->admin());
        $this->putJson("/api/v1/admin/alumni-shops/{$shop->id}/moderate", ['status' => 'rejected'])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
    }

    public function test_changing_the_whatsapp_number_sends_the_shop_back_to_review(): void
    {
        $shop = $this->shop(['verification_status' => 'approved']);
        Sanctum::actingAs($shop->user);
        $form = ['shop_name' => 'Maju Cell', 'address' => 'Jl. Melati 1', 'whatsapp_number' => '081200000001', 'is_public_opt_in' => true];

        $this->putJson('/api/v1/user/alumni-shop', $form)->assertOk()->assertJsonPath('data.verification_status', 'approved');
        $this->putJson('/api/v1/user/alumni-shop', ['whatsapp_number' => '081299999999'] + $form)
            ->assertOk()->assertJsonPath('data.verification_status', 'pending');
        $this->getJson('/api/v1/alumni/shops')->assertJsonCount(0, 'data');
    }

    public function test_the_owner_reads_the_rejection_reason_until_the_shop_is_reviewed_again(): void
    {
        $shop = $this->shop();
        $owner = fn () => $this->actingAs($shop->user, 'sanctum');
        $form = ['shop_name' => 'Maju Cell', 'address' => 'Jl. Melati 1', 'whatsapp_number' => '081200000001', 'is_public_opt_in' => true];
        $owner()->getJson('/api/v1/user/alumni-shop')->assertOk()->assertJsonPath('data.rejection_reason', null)->assertJsonPath('data.shop_name', 'Maju Cell');

        foreach (['Alasan lama.', 'Alamat tidak ditemukan.'] as $reason) {
            $shop->fresh()->moderate('rejected', $this->admin(), $reason);
        }
        $owner()->getJson('/api/v1/user/alumni-shop')->assertJsonPath('data.verification_status', 'rejected')->assertJsonPath('data.rejection_reason', 'Alamat tidak ditemukan.');
        $owner()->putJson('/api/v1/user/alumni-shop', $form)->assertJsonPath('data.rejection_reason', 'Alamat tidak ditemukan.');

        $owner()->putJson('/api/v1/user/alumni-shop', ['address' => 'Jl. Mawar 2'] + $form)
            ->assertOk()->assertJsonPath('data.verification_status', 'pending')->assertJsonPath('data.rejection_reason', null);
        $owner()->getJson('/api/v1/user/alumni-shop')->assertJsonPath('data.rejection_reason', null);
        $this->assertStringNotContainsString('rejection_reason', $this->getJson('/api/v1/alumni/shops')->getContent());

        $this->actingAs(User::factory()->create(), 'sanctum')->getJson('/api/v1/user/alumni-shop')->assertOk()->assertJsonPath('data', null);
    }

    public function test_only_super_admin_reaches_the_page(): void
    {
        $this->actingAs($this->admin())->get('/admin/alumni-shops')->assertOk()->assertSee('Konter Alumni');
        $sponsor = User::factory()->create(['role' => 'sponsor']);
        $this->actingAs($sponsor)->get('/admin/alumni-shops')->assertForbidden();
        Livewire::actingAs($sponsor)->test(AlumniShopManager::class)->assertForbidden();
    }
}
