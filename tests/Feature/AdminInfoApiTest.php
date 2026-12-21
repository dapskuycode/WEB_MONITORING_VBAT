<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminInfoApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_super_admin_can_publish_one_way_info_and_https_url_is_enforced(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        Sanctum::actingAs($student);

        $this->postJson('/api/v1/admin/info', [
            'title' => 'Coba Posting Siswa',
            'category' => 'Pengumuman',
            'body' => 'Siswa tidak boleh membuat postingan informasi.',
        ])->assertStatus(403);

        $admin = User::factory()->create(['role' => 'super_admin']);
        Sanctum::actingAs($admin);

        // Dangerous javascript: or plain http:// URL rejected
        $this->postJson('/api/v1/admin/info', [
            'title' => 'Info Berbahaya',
            'category' => 'Pengumuman',
            'body' => 'Menguji validasi URL agar hanya menerima https.',
            'external_url' => 'javascript:alert(1)',
        ])->assertStatus(422)->assertJsonValidationErrors(['external_url']);

        $this->postJson('/api/v1/admin/info', [
            'title' => 'Info HTTP Tidak Aman',
            'category' => 'Pengumuman',
            'body' => 'Menguji penolakan tautan http tanpa TLS.',
            'external_url' => 'http://example.com/promo',
        ])->assertStatus(422)->assertJsonValidationErrors(['external_url']);

        // Valid publish with YouTube/Facebook HTTPS link
        $res = $this->postJson('/api/v1/admin/info', [
            'title' => 'Live Bedah Skema iPhone 14 di YouTube',
            'category' => 'Upgrade Kelas Offline',
            'body' => 'Saksikan sesi bedah skema langsung bersama instruktur VBAT melalui channel resmi YouTube.',
            'cta_label' => 'Tonton di YouTube',
            'external_url' => 'https://youtube.com/watch?v=vbat123',
            'is_featured_popup' => true,
        ])->assertStatus(201);

        $id = $res->json('data.id');
        $this->assertDatabaseHas('info_contents', [
            'id' => $id,
            'category' => 'Upgrade Kelas Offline',
            'external_url' => 'https://youtube.com/watch?v=vbat123',
        ]);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'info_content.created',
            'actor_id' => $admin->id,
            'target_id' => $id,
        ]);

        // Public guest can read published info via GET /api/v1/info
        $this->getJson('/api/v1/info?category=Upgrade Kelas Offline')
            ->assertOk()
            ->assertJsonPath('data.0.external_url', 'https://youtube.com/watch?v=vbat123');

        // Delete info
        $this->deleteJson("/api/v1/admin/info/{$id}")->assertOk();
        $this->assertDatabaseMissing('info_contents', ['id' => $id]);
    }
}
