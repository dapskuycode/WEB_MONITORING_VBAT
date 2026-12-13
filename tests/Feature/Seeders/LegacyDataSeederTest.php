<?php

namespace Tests\Feature\Seeders;

use App\Models\User;
use Database\Seeders\LegacyDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LegacyDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_separate_admin_and_owner_accounts(): void
    {
        $this->seed(LegacyDataSeeder::class);

        $admin = User::where('email', 'admin@vbatponsel.com')->firstOrFail();
        $owner = User::where('email', 'owner@vbatponsel.com')->firstOrFail();

        $this->assertNotSame($admin->id, $owner->id);
        $this->assertSame('super_admin', $admin->role);
        $this->assertSame('Super Admin VBAT', $admin->name);
    }

    public function test_both_documented_passwords_work(): void
    {
        $this->seed(LegacyDataSeeder::class);

        $this->assertTrue(Hash::check('admin123', User::where('email', 'admin@vbatponsel.com')->value('password')));
        $this->assertTrue(Hash::check('owner123', User::where('email', 'owner@vbatponsel.com')->value('password')));
    }
}
