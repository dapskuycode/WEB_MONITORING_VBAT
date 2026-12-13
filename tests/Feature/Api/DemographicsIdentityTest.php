<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DemographicsIdentityTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_gets_401_and_no_user_changes(): void
    {
        $victim = User::factory()->create(['role' => 'student', 'name' => 'Korban', 'phone' => '0811']);

        $this->postJson('/api/v1/user/demographics', [
            'email' => $victim->email,
            'user_id' => $victim->id,
            'name' => 'Diubah',
            'phone' => '0800',
        ])->assertUnauthorized();

        $this->assertDatabaseHas('users', ['id' => $victim->id, 'name' => 'Korban', 'phone' => '0811']);
    }

    public function test_guest_without_identity_does_not_fall_back_to_first_student(): void
    {
        $first = User::factory()->create(['role' => 'student', 'name' => 'Siswa Pertama']);

        $this->postJson('/api/v1/user/demographics', ['name' => 'Diubah'])->assertUnauthorized();

        $this->assertDatabaseHas('users', ['id' => $first->id, 'name' => 'Siswa Pertama']);
    }

    // LMS line rejects payload identity with 422 (`prohibited`) instead of ignoring it; either way only the token owner can change.
    public function test_payload_identity_of_another_user_is_rejected_and_token_owner_only_is_updated(): void
    {
        $first = User::factory()->create(['role' => 'student', 'name' => 'Siswa Pertama', 'phone' => '0811']);
        $victim = User::factory()->create(['role' => 'student', 'name' => 'Korban', 'phone' => '0822']);
        $actor = User::factory()->create(['role' => 'student', 'name' => 'Pemilik Token', 'phone' => '0833']);

        Sanctum::actingAs($actor);

        $this->postJson('/api/v1/user/demographics', [
            'email' => $victim->email,
            'user_id' => $victim->id,
            'name' => 'Diubah',
            'phone' => '0800',
        ])->assertUnprocessable()->assertJsonValidationErrors(['user_id', 'email']);

        $this->assertDatabaseHas('users', ['id' => $actor->id, 'name' => 'Pemilik Token', 'phone' => '0833']);

        $this->postJson('/api/v1/user/demographics', ['name' => 'Diubah', 'phone' => '0800'])
            ->assertOk()->assertJsonPath('data.user_id', $actor->id);

        $this->assertDatabaseHas('users', ['id' => $actor->id, 'name' => 'Diubah', 'phone' => '0800']);
        $this->assertDatabaseHas('users', ['id' => $victim->id, 'name' => 'Korban', 'phone' => '0822']);
        $this->assertDatabaseHas('users', ['id' => $first->id, 'name' => 'Siswa Pertama', 'phone' => '0811']);
    }
}
