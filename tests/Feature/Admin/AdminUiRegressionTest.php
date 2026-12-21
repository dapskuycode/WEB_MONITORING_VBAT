<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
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


    public function test_analytics_shows_the_instructor_name_and_never_the_user_record(): void
    {
        $instructor = User::factory()->create(['role' => 'instructor', 'name' => 'Rina Pengajar', 'email' => 'rina@example.com']);
        Course::factory()->create(['instructor_id' => $instructor->id]);

        $this->actingAs($this->admin())->get(route('admin.analytics'))
            ->assertOk()
            ->assertSee('Rina Pengajar')
            ->assertDontSee('rina@example.com');
    }
}
