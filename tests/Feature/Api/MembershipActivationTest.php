<?php

namespace Tests\Feature\Api;

use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MembershipActivationTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->student = User::factory()->create(['role' => 'student']);
    }

    public function test_guest_gets_401(): void
    {
        $this->postJson('/api/v1/membership/activate', ['package' => 'android'])
            ->assertUnauthorized();

        $this->assertDatabaseCount('memberships', 0);
        $this->assertDatabaseCount('entitlements', 0);
    }

    public function test_authenticated_gets_409_and_nothing_changes(): void
    {
        Sanctum::actingAs($this->student);

        $this->postJson('/api/v1/membership/activate', ['package' => 'android'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'PURCHASE_VERIFICATION_REQUIRED');

        $this->assertDatabaseCount('memberships', 0);
        $this->assertDatabaseCount('entitlements', 0);
    }

    public function test_payload_user_id_and_email_are_ignored(): void
    {
        $other = User::factory()->create(['role' => 'student']);
        $membership = Membership::create([
            'user_id' => $other->id,
            'membership_number' => 'VBAT-TEST-0001',
            'status' => 'suspended',
            'purchase_type' => 'iphone',
            'issued_at' => now()->subYear(),
            'expires_at' => now()->subMonth(),
        ]);

        Sanctum::actingAs($this->student);

        $this->postJson('/api/v1/membership/activate', [
            'package' => 'bundling',
            'user_id' => $other->id,
            'email' => $other->email,
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'PURCHASE_VERIFICATION_REQUIRED');

        $this->assertDatabaseCount('memberships', 1);
        $this->assertDatabaseHas('memberships', [
            'id' => $membership->id,
            'user_id' => $other->id,
            'status' => 'suspended',
            'purchase_type' => 'iphone',
        ]);
        $this->assertDatabaseCount('entitlements', 0);
    }
}
