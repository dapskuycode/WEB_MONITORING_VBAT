<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Defects found by looking at the panel in a real browser. */
class AdminUiRegressionTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'super_admin']);
    }

    public function test_feed_page_uses_the_admin_panel_layout(): void
    {
        $this->actingAs($this->admin())->get(route('admin.feed'))
            ->assertOk()
            ->assertSee('Log Audit')
            ->assertSee('sidebarPinned', false);
    }
}
