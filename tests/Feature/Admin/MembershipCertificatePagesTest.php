<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\CertificateManager;
use App\Livewire\Admin\MembershipManager;
use App\Models\AdminAuditLog;
use App\Models\AuditLog;
use App\Models\Certificate;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MembershipCertificatePagesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'super_admin']);
    }

    private function certificate(string $number = 'VBAT-2026-CERT1', string $name = 'Siti'): Certificate
    {
        return Certificate::create([
            'user_id' => User::factory()->create(['role' => 'student', 'name' => $name])->id,
            'title' => 'Kelulusan Android', 'certificate_number' => $number, 'type' => 'course_completion',
            'issued_at' => now(), 'is_public' => true, 'status' => 'valid',
        ]);
    }

    public function test_only_super_admin_may_open_the_pages(): void
    {
        foreach (['sponsor', 'instructor'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get('/admin/memberships')->assertForbidden();
            $this->actingAs($user)->get('/admin/certificates')->assertForbidden();
            Livewire::actingAs($user)->test(MembershipManager::class)->assertForbidden();
            Livewire::actingAs($user)->test(CertificateManager::class)->assertForbidden();
        }

        $this->certificate();
        $this->actingAs($this->admin)->get('/admin/memberships')->assertOk();
        $this->actingAs($this->admin)->get('/admin/certificates')->assertOk()->assertDontSee('Terbitkan Sertifikat');
        $this->assertFalse(method_exists(CertificateManager::class, 'issueCertificate'));
    }

    public function test_issuing_a_card_needs_a_reason_and_is_audited(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $component = Livewire::actingAs($this->admin)->test(MembershipManager::class)
            ->call('openIssueModal', $student->id)
            ->call('issueMembership')
            ->assertHasErrors('reason');
        $this->assertSame(0, Membership::count());

        $component->set('purchaseType', 'Android')->set('reason', 'Alumni angkatan lama')
            ->call('issueMembership')->assertHasNoErrors();

        $card = Membership::where('user_id', $student->id)->sole();
        $this->assertNull($card->expires_at);
        $log = AdminAuditLog::where('action', 'membership.granted_manual')->sole();
        $this->assertSame($card->id, (int) $log->target_id);
        $this->assertSame('Alumni angkatan lama', $log->reason);
    }

    public function test_a_card_is_found_by_its_number(): void
    {
        $holder = User::factory()->create(['role' => 'student', 'name' => 'Pemilik Kartu']);
        User::factory()->create(['role' => 'student', 'name' => 'Orang Lain']);
        Membership::create(['user_id' => $holder->id, 'membership_number' => 'VBAT-202612-ABC123', 'status' => 'active', 'purchase_type' => 'Android', 'issued_at' => now()]);

        Livewire::actingAs($this->admin)->test(MembershipManager::class)->set('search', '202612-ABC')
            ->assertSee('Pemilik Kartu')->assertDontSee('Orang Lain');
    }

    public function test_revoking_needs_a_reason_is_audited_and_invalidates_the_certificate(): void
    {
        $certificate = $this->certificate();
        $this->getJson('/api/v1/certificates/verify/VBAT-2026-CERT1')->assertJsonPath('data.is_valid', true);

        $component = Livewire::actingAs($this->admin)->test(CertificateManager::class)
            ->call('openRevokeModal', $certificate->id)
            ->call('revokeCertificate')
            ->assertHasErrors('revokeReason');
        $this->assertSame('valid', $certificate->refresh()->status);

        $component->set('revokeReason', 'Identitas peserta tidak sesuai')
            ->call('revokeCertificate')->assertHasNoErrors();

        $this->assertSame('revoked', $certificate->refresh()->status);
        $this->assertSame('Identitas peserta tidak sesuai', $certificate->revoke_reason);
        $this->assertSame($this->admin->id, (int) AuditLog::where('action', 'lms.certificate.revoked')->sole()->actor_id);
        $this->getJson('/api/v1/certificates/verify/VBAT-2026-CERT1')->assertJsonPath('data.is_valid', false);
        $this->get('/verify/VBAT-2026-CERT1')->assertOk()->assertSee('Tanggal Dicabut')->assertSee(now()->translatedFormat('d M Y'));
    }

    public function test_search_keeps_the_status_filter(): void
    {
        $this->certificate('VBAT-2026-CERT1', 'Siti');

        Livewire::actingAs($this->admin)->test(CertificateManager::class)
            ->set('status', 'revoked')->set('search', 'Siti')
            ->assertDontSee('VBAT-2026-CERT1');
    }
}
