<?php

namespace Tests\Feature\Admin;

use App\Models\Sponsor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SponsorAccountValidationTest extends TestCase
{
    use RefreshDatabase;

    private function form(array $overrides = [])
    {
        $admin = User::factory()->create(['role' => 'super_admin']);

        $component = Livewire::actingAs($admin)->test('admin.sponsor-manager')
            ->set('name', 'Sponsor Uji')
            ->set('tier', 'gold')
            ->set('createUserAccount', true)
            ->set('userEmail', 'sponsor-baru@example.com')
            ->set('userPassword', 'RahasiaKuat123');

        foreach ($overrides as $key => $value) {
            $component->set($key, $value);
        }

        return $component;
    }

    public function test_duplicate_email_shows_validation_error_not_500(): void
    {
        User::factory()->create(['email' => 'dipakai@example.com']);
        $component = $this->form(['userEmail' => 'dipakai@example.com']);
        $users = User::count();
        $sponsors = Sponsor::count();

        $component->call('save')
            ->assertHasErrors(['userEmail' => 'unique']);

        $this->assertSame('Email sudah digunakan.', $component->errors()->first('userEmail'));
        $this->assertSame($users, User::count());
        $this->assertSame($sponsors, Sponsor::count());
    }

    public function test_user_and_sponsor_created_atomically(): void
    {
        $this->form()->call('save')->assertHasNoErrors();

        $user = User::where('email', 'sponsor-baru@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('sponsor', $user->role);
        $this->assertSame(1, Sponsor::count());
        $this->assertSame($user->id, Sponsor::first()->user_id);
    }

    public function test_invalid_email_rejected(): void
    {
        $component = $this->form(['userEmail' => 'abc'])->call('save')->assertHasErrors(['userEmail']);
        $this->assertSame('Format email login tidak valid.', $component->errors()->first('userEmail'));
        $this->assertSame(0, Sponsor::count());
    }

    public function test_short_password_rejected(): void
    {
        $component = $this->form(['userPassword' => '1'])->call('save')->assertHasErrors(['userPassword']);
        $this->assertStringStartsWith('Password minimal', $component->errors()->first('userPassword'));
        $this->assertSame(0, Sponsor::count());
    }

    public function test_account_checkbox_requires_email_and_password(): void
    {
        $this->form(['userEmail' => '', 'userPassword' => ''])->call('save')
            ->assertHasErrors(['userEmail', 'userPassword']);
        $this->assertSame(0, Sponsor::count());
    }

    public function test_invalid_contact_email_rejected(): void
    {
        $this->form(['contact_email' => 'abc'])->call('save')->assertHasErrors(['contact_email']);
    }
}
