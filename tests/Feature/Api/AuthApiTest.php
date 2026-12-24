<?php

namespace Tests\Feature\Api;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_token(): void
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
            'role' => 'student',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'test@example.com',
            'password' => 'password123',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'user' => ['id', 'name', 'email', 'role'],
                    'token',
                    'type',
                ],
            ])
            ->assertJsonPath('data.type', 'Bearer');
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'test@example.com',
            'password' => Hash::make('password123'),
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'test@example.com',
            'password' => 'wrongpassword',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_login_requires_email_and_password(): void
    {
        $response = $this->postJson('/api/v1/auth/login', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_logout_revokes_token(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/v1/auth/logout');

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_logout_requires_auth(): void
    {
        $response = $this->postJson('/api/v1/auth/logout');
        $response->assertStatus(401);
    }

    public function test_me_returns_authenticated_user(): void
    {
        $user = User::factory()->create([
            'email' => 'me@example.com',
            'role' => 'super_admin',
            'password' => Hash::make('password123'),
        ]);
        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/me');

        $response->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', 'me@example.com')
            ->assertJsonPath('data.role', 'super_admin');
    }

    public function test_me_requires_auth(): void
    {
        $response = $this->getJson('/api/v1/auth/me');
        $response->assertStatus(401);
    }

    public function test_admin_endpoints_require_super_admin_role(): void
    {
        $student = User::factory()->create([
            'role' => 'student',
            'password' => Hash::make('password123'),
        ]);
        $token = $student->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/admin/notifications');

        $response->assertStatus(403);
    }

    public function test_sponsor_blocked_from_analytics_endpoints(): void
    {
        $sponsor = User::factory()->create([
            'role' => 'sponsor',
            'password' => Hash::make('password123'),
        ]);
        $token = $sponsor->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/admin/analytics/dashboard');

        $response->assertStatus(403);
    }

    public function test_cross_user_access_blocked(): void
    {
        $userA = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);
        $userB = User::factory()->create([
            'password' => Hash::make('password123'),
        ]);

        $tokenA = $userA->createToken('test')->plainTextToken;

        // User A cannot access user B notifications (404 = not found because scope hides it)
        $notificationB = Notification::create([
            'recipient_type' => User::class,
            'recipient_id' => $userB->id,
            'type' => 'test',
            'title' => 'Test',
            'body' => 'Body',
        ]);

        $response = $this->withHeader('Authorization', 'Bearer '.$tokenA)
            ->postJson("/api/v1/user/notifications/{$notificationB->id}/read");

        // Cross-user access blocked via scoping: notification is "not found" for user A
        $response->assertStatus(404);
    }

    public function test_register_creates_an_unverified_student_with_a_working_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Siswa Baru', 'email' => 'baru@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123',
            'role' => 'super_admin', 'email_verified_at' => now()->toDateTimeString(),
        ])->assertCreated()->assertJsonPath('data.user.role', 'student')->assertJsonPath('data.type', 'Bearer');

        $user = User::where('email', 'baru@example.com')->sole();
        $this->assertSame('student', $user->role);
        $this->assertNull($user->email_verified_at);
        $this->assertTrue(Hash::check('secret123', $user->password));
        $this->withHeader('Authorization', 'Bearer '.$response->json('data.token'))
            ->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
    }

    public function test_register_rejects_a_taken_email_and_a_short_or_unconfirmed_password(): void
    {
        User::factory()->create(['email' => 'ada@example.com']);
        $valid = ['name' => 'X', 'email' => 'lain@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123'];

        $this->postJson('/api/v1/auth/register', [...$valid, 'email' => 'ada@example.com'])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->postJson('/api/v1/auth/register', [...$valid, 'password' => '12345', 'password_confirmation' => '12345'])
            ->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->postJson('/api/v1/auth/register', [...$valid, 'password_confirmation' => 'berbeda123'])->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->assertSame(1, User::count());
    }

    /** SQLite compares bytes; on MySQL the collation of users.email makes both sign-up paths see the same address. */
    public function test_register_rejects_a_taken_email_in_another_letter_case(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Needs the case-insensitive collation of MySQL; runs in the mysql job of CI.');
        }
        User::factory()->create(['email' => 'ada@example.com']);
        $input = ['name' => 'X', 'email' => 'Ada@Example.COM', 'password' => 'Rahasia-Baru-123', 'password_confirmation' => 'Rahasia-Baru-123'];

        $this->postJson('/api/v1/auth/register', $input)->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->post(route('register.store'), $input)->assertSessionHasErrors('email');
        $this->assertSame(1, User::count());
    }
}
