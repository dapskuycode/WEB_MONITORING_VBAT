<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\Province;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase2SecurityAndIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_verify_reset_code_validates_without_consuming_code_and_rejects_wrong_codes(): void
    {
        $user = User::factory()->create(['email' => 'otp@vbat.test', 'role' => 'student']);

        DB::table('password_reset_codes')->insert([
            'email' => $user->email,
            'code_hash' => Hash::make('482910'),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(10),
            'created_at' => now(),
        ]);

        // Wrong code rejected with 422
        $this->postJson('/api/v1/auth/verify-reset-code', [
            'email' => $user->email,
            'code' => '000000',
        ])->assertStatus(422);

        // Correct code passes and remains available for reset-password
        $this->postJson('/api/v1/auth/verify-reset-code', [
            'email' => $user->email,
            'code' => '482910',
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseHas('password_reset_codes', ['email' => $user->email]);
    }

    public function test_demographics_rejects_city_not_belonging_to_selected_province(): void
    {
        $jateng = Province::create(['name' => 'Jawa Tengah']);
        $jatim = Province::create(['name' => 'Jawa Timur']);
        $semarang = City::create(['province_id' => $jateng->id, 'name' => 'Kota Semarang']);
        $surabaya = City::create(['province_id' => $jatim->id, 'name' => 'Kota Surabaya']);

        $user = User::factory()->create(['role' => 'student']);
        Sanctum::actingAs($user);

        // Mismatch: Jateng + Surabaya -> 422
        $this->postJson('/api/v1/user/demographics', [
            'province_id' => $jateng->id,
            'city_id' => $surabaya->id,
        ])->assertStatus(422)->assertJsonValidationErrors(['city_id']);

        // Valid pair: Jateng + Semarang -> 200
        $this->postJson('/api/v1/user/demographics', [
            'province_id' => $jateng->id,
            'city_id' => $semarang->id,
        ])->assertOk();
    }
}
