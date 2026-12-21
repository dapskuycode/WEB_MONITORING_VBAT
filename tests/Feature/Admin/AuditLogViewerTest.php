<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\AuditLogViewer;
use App\Models\AdminAuditLog;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AuditLogViewerTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'super_admin', 'name' => 'Admin Pencatat']);
    }

    private function adminRow(array $before, array $after): void
    {
        AdminAuditLog::create([
            'action' => 'user.updated',
            'actor_type' => User::class,
            'actor_id' => $this->admin->id,
            'target_type' => User::class,
            'target_id' => 7,
            'before_state' => $before,
            'after_state' => $after,
            'reason' => 'Alasan tercatat',
        ]);
    }

    private function systemRow(array $old, array $new): void
    {
        AuditLog::create([
            'actor_type' => 'system',
            'action' => 'lms.certificate.issued',
            'auditable_type' => 'App\\Models\\Certificate',
            'auditable_id' => 9,
            'old_values' => $old,
            'new_values' => $new,
        ]);
    }

    public function test_the_page_lists_both_audit_tables(): void
    {
        $this->adminRow(['name' => 'Nama Lama'], ['name' => 'Nama Baru']);
        $this->systemRow([], ['number' => 'CERT-001']);

        $this->actingAs($this->admin)->get('/admin/audit')
            ->assertOk()
            ->assertSee('user.updated')
            ->assertSee('lms.certificate.issued')
            ->assertSee('Admin Pencatat')
            ->assertSee('Nama Lama')
            ->assertSee('Nama Baru')
            ->assertSee('Alasan tercatat')
            ->assertSee('CERT-001');
    }

    public function test_secrets_are_never_shown(): void
    {
        $this->adminRow(
            ['password' => 'sandi-lama-rahasia', 'remember_token' => 'ingat-rahasia', 'key' => 'support_whatsapp'],
            ['payload' => '{"signature_key":"tanda-rahasia","nested":{"api_key":"kunci-rahasia"}}', 'two_factor_secret' => 'dua-faktor-rahasia'],
        );
        $this->systemRow(
            ['config' => ['server_key' => 'server-rahasia', 'AccessToken' => 'akses-rahasia']],
            ['url' => 'https://contoh.test/a?signature=url-rahasia&page=2', 'wrapped_key' => 'bungkus-rahasia'],
        );

        $this->actingAs($this->admin)->get('/admin/audit')
            ->assertOk()
            ->assertDontSee('rahasia')
            // A setting's name is not a secret.
            ->assertSee('support_whatsapp')
            ->assertSee('page=2');
    }

    public function test_filters_by_source_and_search(): void
    {
        $this->adminRow([], ['name' => 'Nama Baru']);
        $this->systemRow([], ['number' => 'CERT-001']);

        Livewire::actingAs($this->admin)->test(AuditLogViewer::class)
            ->set('source', 'system')
            ->assertSee('CERT-001')
            ->assertDontSee('user.updated')
            ->set('source', '')
            ->set('search', 'user.upd')
            ->assertSee('user.updated')
            ->assertDontSee('CERT-001');
    }

    public function test_only_super_admins_can_read_it(): void
    {
        $instructor = User::factory()->create(['role' => 'instructor']);

        $this->actingAs($instructor)->get('/admin/audit')->assertForbidden();
        Livewire::actingAs($instructor)->test(AuditLogViewer::class)->assertForbidden();
    }
}
