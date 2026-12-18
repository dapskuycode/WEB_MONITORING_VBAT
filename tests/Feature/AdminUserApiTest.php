<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminUserApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_super_admin_cannot_access_admin_users_endpoints(): void
    {
        $this->getJson('/api/v1/admin/users')->assertStatus(401);

        foreach (['student', 'technician', 'instructor', 'sponsor'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            Sanctum::actingAs($user);

            $this->getJson('/api/v1/admin/users')->assertStatus(403);
            $this->postJson('/api/v1/admin/users', [
                'name' => 'Unauthorized',
                'email' => "unauth_{$role}@vbat.test",
                'password' => 'Secret1234',
                'password_confirmation' => 'Secret1234',
                'role' => 'student',
            ])->assertStatus(403);
        }
    }

    public function test_super_admin_can_create_list_update_grant_membership_and_delete_users(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        Sanctum::actingAs($admin);

        // Invalid role (legacy 'owner' or 'teknisi') is rejected with 422
        $this->postJson('/api/v1/admin/users', [
            'name' => 'Legacy Role',
            'email' => 'legacy@vbat.test',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'role' => 'owner',
        ])->assertStatus(422)->assertJsonValidationErrors(['role']);

        // Weak password rejected
        $this->postJson('/api/v1/admin/users', [
            'name' => 'Weak Pass',
            'email' => 'weak@vbat.test',
            'password' => '12345',
            'password_confirmation' => '12345',
            'role' => 'student',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);

        // Valid creation
        $createRes = $this->postJson('/api/v1/admin/users', [
            'name' => 'Budi Teknisi',
            'email' => 'budi@vbat.test',
            'password' => 'Secret1234',
            'password_confirmation' => 'Secret1234',
            'role' => 'technician',
            'phone' => '081234567890',
        ])->assertStatus(201);

        $createdId = $createRes->json('data.id');
        $this->assertNotNull($createdId);
        $this->assertDatabaseHas('users', ['id' => $createdId, 'role' => 'technician']);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'user.created',
            'actor_id' => $admin->id,
            'target_id' => $createdId,
        ]);

        // List with filter
        $this->getJson('/api/v1/admin/users?role=technician&search=Budi')
            ->assertOk()
            ->assertJsonPath('data.0.email', 'budi@vbat.test');

        // Grant manual membership
        $this->postJson("/api/v1/admin/users/{$createdId}/membership", [
            'purchase_type' => 'manual_alumni',
            'duration_months' => 12,
            'reason' => 'Alumni pelatihan offline batch 5',
        ])->assertOk()->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('memberships', [
            'user_id' => $createdId,
            'status' => 'active',
            'purchase_type' => 'manual_alumni',
        ]);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'membership.granted_manual',
            'actor_id' => $admin->id,
        ]);

        // Token revocation when role changes
        $target = User::findOrFail($createdId);
        $target->createToken('mobile-test');
        $this->assertSame(1, $target->tokens()->count());

        $this->putJson("/api/v1/admin/users/{$createdId}", [
            'role' => 'instructor',
        ])->assertOk()->assertJsonPath('data.role', 'instructor');

        $this->assertSame(0, $target->fresh()->tokens()->count());

        // Self-demotion & self-deletion blocked
        $this->putJson("/api/v1/admin/users/{$admin->id}", [
            'role' => 'student',
        ])->assertStatus(422)->assertJsonPath('error.code', 'CANNOT_MODIFY_OWN_ROLE');

        $this->deleteJson("/api/v1/admin/users/{$admin->id}")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'CANNOT_DELETE_SELF');

        // Delete target user (soft-deleted)
        $this->deleteJson("/api/v1/admin/users/{$createdId}")->assertOk();
        $this->assertSoftDeleted('users', ['id' => $createdId]);
        $this->assertGreaterThanOrEqual(4, AdminAuditLog::where('actor_id', $admin->id)->count());
    }
}
