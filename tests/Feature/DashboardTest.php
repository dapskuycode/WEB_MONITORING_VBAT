<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page(): void
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard(): void
    {
        $user = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_the_date_filter_starts_with_the_last_30_days(): void
    {
        $this->travelTo('2027-03-31 10:00:00');
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));

        foreach (['dashboard', 'admin.analytics'] as $page) {
            $this->get(route($page))->assertOk()
                ->assertSee("start: '2027-03-02'", false)->assertSee("end: '2027-03-31'", false)
                ->assertSee('start_date=2027-03-02&amp;end_date=2027-03-31', false)
                ->assertSee("start = '2027-03-01'; end = '2027-03-31'", false) // this month
                ->assertDontSee('2026-10-01');
        }
    }
}
