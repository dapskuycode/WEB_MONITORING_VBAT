<?php

namespace Tests\Feature;

use App\Livewire\ClassManager;
use App\Models\Course;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ClassManagerPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_manajemen_kelas_menampilkan_daftar_dan_menu_baru(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        Course::factory()->create(['title' => 'MasterClass Android', 'status' => 'draft']);

        $this->actingAs($admin)->get('/admin/classes')
            ->assertOk()
            ->assertSee('Manajemen Kelas')
            ->assertDontSee('Bulk Upload Materi Kelas');

        Livewire::actingAs($admin)->test(ClassManager::class)
            ->assertSee('MasterClass Android')
            ->set('status', 'published')
            ->assertDontSee('MasterClass Android');
    }

    public function test_siswa_tidak_bisa_membuka_manajemen_kelas(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $this->actingAs($student)->get('/admin/classes')->assertForbidden();
    }
}
