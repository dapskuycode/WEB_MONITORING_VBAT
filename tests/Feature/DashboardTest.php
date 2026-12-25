<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Sponsor;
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

    public function test_the_date_filter_ignores_a_value_that_is_not_a_date(): void
    {
        // The value lands inside a JavaScript expression of the page, where HTML escaping does not help.
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));

        foreach (["2026-12-01'+alert(1)+'", ['x']] as $value) {
            $this->get(route('dashboard', ['start_date' => $value]))->assertOk()
                ->assertDontSee('alert(1)', false)
                ->assertSee("start: '".today()->subDays(29)->toDateString()."'", false);
        }
        $this->get(route('dashboard', ['start_date' => '2026-12-01']))->assertSee("start: '2026-12-01'", false);
    }

    public function test_the_dashboard_counts_the_campaigns_that_are_live(): void
    {
        $sponsor = Sponsor::factory()->create(['is_active' => true]);
        Campaign::factory()->count(2)->create(['sponsor_id' => $sponsor->id, 'status' => 'approved']);
        Campaign::factory()->create(['sponsor_id' => $sponsor->id, 'status' => 'pending']);
        Campaign::factory()->create(['sponsor_id' => $sponsor->id, 'status' => 'approved', 'end_date' => now()->subDay()->toDateString(), 'start_date' => now()->subWeek()->toDateString()]);

        $response = $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get(route('dashboard'))->assertOk();

        $this->assertMatchesRegularExpression('/Total Kampanye Berjalan.{0,900}?>\s*2\s*</si', (string) $response->getContent());
    }
}
