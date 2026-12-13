<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Tests\TestCase;

/**
 * BUG-005 — students logging into the admin web get an app landing page instead of 403.
 */
final class StudentWebLandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_login_redirects_to_student_app_page(): void
    {
        $student = $this->makeUser('student');

        $this->withSession(['url.intended' => url('/dashboard')])
            ->post('/login', ['email' => $student->email, 'password' => 'password'])
            ->assertRedirect(route('student.app'));

        $this->assertAuthenticatedAs($student);
    }

    public function test_student_app_page_shows_message_and_logout(): void
    {
        $student = $this->makeUser('student');

        config(['services.vbat_app.play_store_url' => 'https://play.google.com/store/apps/details?id=id.vbat.test']);
        config(['services.vbat_app.app_store_url' => null]);

        $this->actingAs($student)->get(route('student.app'))
            ->assertOk()
            ->assertSee('Akun siswa dipakai di aplikasi VBAT Ponsel')
            ->assertSee('method="POST" action="'.route('logout').'"', false)
            ->assertSee('Keluar')
            ->assertSee('https://play.google.com/store/apps/details?id=id.vbat.test', false)
            ->assertDontSee('App Store');

        config(['services.vbat_app.play_store_url' => '']);

        $this->actingAs($student)->get(route('student.app'))
            ->assertOk()
            ->assertDontSee('Play Store');
    }

    public function test_student_app_page_requires_auth(): void
    {
        $this->get(route('student.app'))->assertRedirect(route('login'));
    }

    public function test_student_visiting_root_or_home_lands_on_student_app(): void
    {
        $student = $this->makeUser('student');

        $this->actingAs($student)->get('/')->assertRedirect(route('home.redirect'));
        $this->actingAs($student)->get('/home')->assertRedirect(route('student.app'));
    }

    public function test_student_registration_lands_on_student_app(): void
    {
        $this->skipUnlessFortifyHas(Features::registration());

        $this->post(route('register.store'), [
            'name' => 'Siswa Baru',
            'email' => 'siswa_baru@vbat.id',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect(route('home.redirect', absolute: false));

        $this->get(route('home.redirect'))->assertRedirect(route('student.app'));
    }

    public function test_other_app_roles_hitting_home_land_on_student_app(): void
    {
        foreach (['teknisi', 'unknown_role'] as $role) {
            $this->actingAs($this->makeUser($role))->get('/home')->assertRedirect(route('student.app'));
        }
    }

    public function test_logged_in_student_visiting_guest_page_is_routed_by_role(): void
    {
        $this->actingAs($this->makeUser('student'))->get(route('login'))->assertRedirect('/home');
    }

    public function test_admin_sponsor_instructor_redirects_unchanged(): void
    {
        foreach (['super_admin' => 'dashboard', 'sponsor' => 'sponsor.dashboard', 'instructor' => 'admin.content'] as $role => $routeName) {
            $user = $this->makeUser($role);

            $this->post('/login', ['email' => $user->email, 'password' => 'password'])
                ->assertRedirect(route($routeName));
            $this->get('/home')->assertRedirect(route($routeName));

            $this->post(route('logout'));
        }
    }

    private function makeUser(string $role): User
    {
        return User::create([
            'name' => ucfirst($role).' Test',
            'email' => "{$role}_".uniqid().'@vbat.id',
            'password' => 'password',
            'role' => $role,
        ]);
    }
}
