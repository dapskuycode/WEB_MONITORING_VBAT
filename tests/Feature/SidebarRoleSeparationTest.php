<?php

namespace Tests\Feature;

use App\Livewire\AnalyticsDashboard;
use App\Models\Sponsor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

class SidebarRoleSeparationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sidebar_shows_only_admin_menus_across_all_pages(): void
    {
        $admin = User::factory()->create([
            'role' => 'super_admin',
        ]);

        $pages = [
            '/dashboard',
            '/admin/sponsors',
            '/admin/products',
            '/admin/users',
        ];

        foreach ($pages as $url) {
            $response = $this->actingAs($admin)->get($url);
            $response->assertStatus(200);

            // Harus ada menu admin
            $response->assertSee('Dashboard Utama');
            $response->assertSee('Manajemen');

            // Tidak boleh ada menu portal mitra sponsor
            $response->assertDontSee('Ajukan Kampanye');
            $response->assertDontSee('Hero Slider');
            $response->assertDontSee('Katalog Produk Saya');
            $response->assertDontSee('Ajukan Hero Slide');
        }
    }

    public function test_admin_sidebar_links_every_admin_page(): void
    {
        $response = $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get('/dashboard');

        foreach ($this->adminPages() as $uri) {
            // Creating a class starts from the class list; the export is a button.
            if (in_array($uri, ['admin/classes/create', 'admin/export/analytics'], true)) {
                continue;
            }
            $response->assertSee('href="'.url($uri).'"', false);
        }
    }

    public function test_every_admin_page_opens_for_a_super_admin(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $pages = [...$this->adminPages(), 'settings/profile', 'settings/appearance'];
        $this->assertContains('admin/audit', $pages);
        $this->assertNotContains('admin/modal-ui-kit', $pages);

        foreach ($pages as $uri) {
            $response = $this->actingAs($admin)->get('/'.$uri);
            $this->assertSame(200, $response->getStatusCode(), $uri);
            if ($uri !== 'admin/export/analytics') {
                $this->assertSame(1, substr_count((string) $response->getContent(), '<h1'), $uri.' needs exactly one page title');
            }
        }
    }

    public function test_instructor_sidebar_links_only_the_pages_an_instructor_may_open(): void
    {
        $response = $this->actingAs(User::factory()->create(['role' => 'instructor']))->get('/admin/content');

        $response->assertOk()
            ->assertSee('href="'.url('admin/quizzes').'"', false)
            ->assertSee('href="'.url('admin/lms/reviews').'"', false)
            ->assertDontSee('href="'.url('admin/sponsors').'"', false)
            ->assertDontSee('href="'.url('admin/audit').'"', false);
    }

    public function test_analytics_counts_students_and_defaults_to_the_last_30_days(): void
    {
        $this->travelTo('2027-03-31 10:00:00');
        User::factory()->count(2)->create(['role' => 'student']);

        $component = Livewire::actingAs(User::factory()->create(['role' => 'super_admin']))->test(AnalyticsDashboard::class);

        $component->assertSet('dateStart', '2027-03-02')
            ->assertSet('dateEnd', '2027-03-31')
            ->assertViewHas('totalActiveStudents', 2)
            ->assertViewHas('demographics', fn (array $demographics) => $demographics['technicians']['count'] === 2)
            ->assertViewHas('lmsTrend', fn (array $trend) => end($trend) === 2);

        // The cards are all-time totals: there is no earlier period to compare them with.
        $this->assertDoesNotMatchRegularExpression('/\+\d+([.,]\d+)?\s?%/', $component->html());
    }

    /** @return list<string> web admin GET routes that need no parameter */
    private function adminPages(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => in_array('GET', $route->methods(), true))
            ->map(fn ($route) => $route->uri())
            ->filter(fn (string $uri) => str_starts_with($uri, 'admin/') && ! str_contains($uri, '{'))
            ->values()
            ->all();
    }

    public function test_sponsor_sidebar_shows_only_sponsor_menus(): void
    {
        $sponsorUser = User::factory()->create([
            'role' => 'sponsor',
        ]);

        Sponsor::create([
            'user_id' => $sponsorUser->id,
            'name' => 'Mitra Tech',
            'slug' => 'mitra-tech',
        ]);

        $response = $this->actingAs($sponsorUser)->get('/sponsor/dashboard');
        $response->assertStatus(200);

        // Harus ada menu sponsor
        $response->assertSee('Hero Slider');
        $response->assertSee('Dashboard Sponsor');

        // Tidak boleh ada menu admin
        $response->assertDontSee('Manajemen');
        $response->assertDontSee('Dashboard Utama');
    }
}
