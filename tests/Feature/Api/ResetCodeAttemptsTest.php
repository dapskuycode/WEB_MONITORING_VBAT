<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ResetCodeAttemptsTest extends TestCase
{
    use RefreshDatabase;

    private function code(User $user): void
    {
        DB::table('password_reset_codes')->updateOrInsert(['email' => $user->email], ['code_hash' => Hash::make('123456'), 'attempts' => 0, 'expires_at' => now()->addMinutes(15), 'created_at' => now()]);
    }

    public function test_four_typing_errors_still_allow_the_right_code_to_set_the_new_password(): void
    {
        $user = User::factory()->create(['email' => 'siswa@example.com']);
        $this->code($user);
        $try = fn (string $code) => $this->postJson('/api/v1/auth/verify-reset-code', ['email' => $user->email, 'code' => $code]);

        foreach (range(1, 4) as $ignored) {
            $try('000000')->assertUnprocessable();
        }
        $try('123456')->assertOk();
        $this->postJson('/api/v1/auth/reset-password', ['email' => $user->email, 'code' => '123456', 'password' => 'Sandi-Baru-2027!', 'password_confirmation' => 'Sandi-Baru-2027!'])->assertOk();

        $this->assertTrue(Hash::check('Sandi-Baru-2027!', $user->fresh()->password));
    }

    public function test_five_wrong_codes_block_even_the_right_one(): void
    {
        $user = User::factory()->create(['email' => 'siswa@example.com']);
        $this->code($user);
        foreach (range(1, 5) as $ignored) {
            $this->postJson('/api/v1/auth/verify-reset-code', ['email' => $user->email, 'code' => '000000'])->assertUnprocessable();
        }
        $this->code($user); // a new code does not give new guesses

        $this->postJson('/api/v1/auth/verify-reset-code', ['email' => $user->email, 'code' => '123456'])->assertUnprocessable();
    }
}
