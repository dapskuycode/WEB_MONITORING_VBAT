<?php

use App\Livewire\ClassManager;
use App\Models\Course;
use App\Models\User;
use Livewire\Livewire;

test('halaman manajemen kelas menampilkan daftar dan menu baru', function () {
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
});

test('siswa tidak bisa membuka manajemen kelas', function () {
    $student = User::factory()->create(['role' => 'student']);
    $this->actingAs($student)->get('/admin/classes')->assertForbidden();
});
