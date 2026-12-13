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
}
