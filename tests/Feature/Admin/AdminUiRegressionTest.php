<?php

namespace Tests\Feature\Admin;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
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
        $course = Course::factory()->create(['instructor_id' => $instructor->id]);
        // The top courses table lists only courses that someone has started.
        $material = LearningMaterial::factory()->create(['lesson_id' => Lesson::factory()->create(['course_id' => $course->id])->id]);
        DB::table('lms_playback_progress')->insert(['user_id' => User::factory()->create()->id, 'material_id' => $material->id, 'content_hash' => str_repeat('a', 64), 'ranges' => '[]', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($this->admin())->get(route('admin.analytics'))
            ->assertOk()
            ->assertSee('Rina Pengajar')
            ->assertDontSee('rina@example.com');
    }

    public function test_the_panel_speaks_indonesian(): void
    {
        $this->travelTo('2026-12-05 10:00:00');
        Certificate::create(['user_id' => $this->admin()->id, 'title' => 'Sertifikat', 'certificate_number' => 'CERT-1', 'type' => 'completion', 'issued_at' => now(), 'status' => 'active']);

        $this->actingAs($this->admin())->get(route('admin.certificates'))->assertOk()->assertSee('05 Des 2026');

        $this->assertSame('Nama wajib diisi.', validator([], ['name' => 'required'])->errors()->first());
        $this->assertSame(['Kata sandi harus berisi minimal satu angka.'], validator(['password' => 'abcdefgh'], ['password' => Password::min(8)->letters()->numbers()])->errors()->get('password'));
        $this->assertSame('Menampilkan', __('Showing'));
        $this->assertSame('Berikutnya &raquo;', __('pagination.next'));
    }

    public function test_the_password_pages_speak_indonesian(): void
    {
        $this->get('/forgot-password')->assertOk()->assertSee('Lupa kata sandi')->assertSee('Kirim tautan atur ulang')
            ->assertDontSee('Forgot password')->assertDontSee('Email address')->assertDontSee('log in');
        $this->get('/reset-password/token?email=a@example.com')->assertOk()->assertSee('Atur ulang kata sandi')
            ->assertDontSee('Reset password')->assertDontSee('Confirm password');
        $mail = (string) (new ResetPassword('token'))->toMail($this->admin())->render();
        $this->assertStringContainsString('Tautan ini berlaku 60 menit.', $mail);
        foreach (['Hello', 'You are receiving', 'Regards', 'trouble clicking'] as $english) {
            $this->assertStringNotContainsString($english, $mail);
        }
        $this->assertSame('Kode autentikasi dua faktor salah.', __('The provided two factor authentication code was invalid.'));
    }

    public function test_public_membership_page_words_an_expired_card_in_indonesian(): void
    {
        Membership::create(['user_id' => $this->admin()->id, 'membership_number' => 'VBAT-EXP-1', 'status' => 'expired', 'purchase_type' => 'android', 'issued_at' => now()->subYear(), 'expires_at' => now()->subDay()]);

        $this->get('/membership/verify/VBAT-EXP-1')->assertOk()->assertSee('Kedaluwarsa')->assertDontSee('Expired');
    }

    public function test_instructor_logo_link_and_menu_label_match_the_role(): void
    {
        $instructor = User::factory()->create(['role' => 'instructor']);

        $this->actingAs($instructor)->get(route('admin.content'))->assertOk()
            ->assertDontSee('href="'.route('dashboard').'"', false)
            ->assertSee('Instruktur')
            ->assertDontSee('Administrator');
    }
}
