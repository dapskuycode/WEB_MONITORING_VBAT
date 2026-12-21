<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** BUG-043: komponen lama tanpa validasi upload dihapus; halaman admin tetap memakai admin.sponsor-manager. */
class LegacySponsorManagerRemovedTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_component_and_view_are_gone(): void
    {
        // File check, not class_exists: the shared Composer classmap can still list a deleted class.
        $this->assertFileDoesNotExist(app_path('Livewire/SponsorManager.php'));
        $this->assertFalse(view()->exists('livewire.sponsor-manager'));
    }

    public function test_admin_sponsor_manager_still_renders(): void
    {
        Livewire::actingAs(User::factory()->create(['role' => 'super_admin']))
            ->test('admin.sponsor-manager')
            ->assertOk();
    }
}
