<?php

namespace Tests\Unit;

use App\Models\Sponsor;
use App\Models\User;
use App\Support\CurrentSponsor;
use Database\Seeders\SponsorTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CurrentSponsorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SponsorTierSeeder::class);
    }

    public function test_sponsor_role_resolves_own_sponsor_and_ignores_requested_id(): void
    {
        $other = Sponsor::factory()->create();
        $user = User::factory()->create(['role' => 'sponsor']);
        $own = Sponsor::factory()->create(['user_id' => $user->id]);

        $this->assertTrue(CurrentSponsor::resolve($user)->is($own));
        $this->assertTrue(CurrentSponsor::resolve($user, $other->id)->is($own));
    }

    public function test_sponsor_role_without_profile_resolves_null_even_if_other_sponsors_exist(): void
    {
        Sponsor::factory()->create(['name' => 'Quantum', 'slug' => 'quantum']);
        $user = User::factory()->create(['role' => 'sponsor']);

        $this->assertNull(CurrentSponsor::resolve($user));
        $this->assertNull(CurrentSponsor::resolve($user, Sponsor::first()->id));
    }

    public function test_super_admin_resolves_requested_sponsor_or_null(): void
    {
        Sponsor::factory()->create(['name' => 'Quantum', 'slug' => 'quantum']);
        $b = Sponsor::factory()->create();
        $admin = User::factory()->create(['role' => 'super_admin']);

        $this->assertNull(CurrentSponsor::resolve($admin));
        $this->assertNull(CurrentSponsor::resolve($admin, ''));
        $this->assertNull(CurrentSponsor::resolve($admin, 999999));
        $this->assertTrue(CurrentSponsor::resolve($admin, $b->id)->is($b));
        $this->assertTrue(CurrentSponsor::resolve($admin, (string) $b->id)->is($b));
    }

    public function test_other_roles_and_guests_resolve_null(): void
    {
        $sponsor = Sponsor::factory()->create();
        $teknisi = User::factory()->create(['role' => 'teknisi']);

        $this->assertNull(CurrentSponsor::resolve(null, $sponsor->id));
        $this->assertNull(CurrentSponsor::resolve($teknisi, $sponsor->id));
    }
}
