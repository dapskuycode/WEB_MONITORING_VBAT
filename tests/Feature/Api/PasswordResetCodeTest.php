<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Notifications\PasswordResetCode;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** BUG-041: lupa password lewat kode 6 digit di email; hash saja yang disimpan, 15 menit, sekali pakai, dibatasi. */
class PasswordResetCodeTest extends TestCase
{
    use RefreshDatabase;

    private const NEW_PASSWORD = 'PasswordBaru123!';

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    private function requestCode(User $user): string
    {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();

        $code = null;
        Notification::assertSentTo($user, PasswordResetCode::class, function (PasswordResetCode $n) use (&$code) {
            $code = $n->code;

            return true;
        });

        return $code;
    }

    private function reset(string $email, string $code, string $password = self::NEW_PASSWORD)
    {
        return $this->postJson('/api/v1/auth/reset-password', [
            'email' => $email,
            'code' => $code,
            'password' => $password,
            'password_confirmation' => $password,
        ]);
    }

    public function test_sends_six_digit_code_and_stores_only_its_hash(): void
    {
        $user = User::factory()->create();

        $code = $this->requestCode($user);

        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $row = DB::table('password_reset_codes')->where('email', $user->email)->sole();
        $this->assertNotSame($code, $row->code_hash);
        $this->assertTrue(Hash::check($code, $row->code_hash));
        $this->assertStringContainsString($code, (new PasswordResetCode($code))->toMail($user)->render());
    }

    public function test_same_response_for_unknown_email(): void
    {
        $user = User::factory()->create();

        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk()->json();
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'tidak-ada@example.com'])->assertOk()->json();

        $this->assertSame($known, $unknown);
        $this->assertSame(1, DB::table('password_reset_codes')->count());
        Notification::assertCount(1);
    }

    public function test_valid_code_resets_password_and_revokes_all_tokens(): void
    {
        $user = User::factory()->create();
        $user->createToken('mobile-app');
        $user->createToken('tablet');
        $code = $this->requestCode($user);

        $this->reset($user->email, $code)->assertOk()->assertJsonPath('success', true);

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => self::NEW_PASSWORD])->assertOk();
    }

    public function test_code_is_single_use(): void
    {
        $user = User::factory()->create();
        $code = $this->requestCode($user);

        $this->reset($user->email, $code)->assertOk();
        $this->reset($user->email, $code, 'LainLagi123!x')->assertStatus(422)->assertJsonValidationErrors(['code']);

        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
    }

    public function test_code_expires_after_15_minutes(): void
    {
        $user = User::factory()->create();
        $code = $this->requestCode($user);

        $this->travel(16)->minutes();

        $this->reset($user->email, $code)->assertStatus(422)->assertJsonValidationErrors(['code']);
        $this->assertFalse(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
    }

    public function test_code_is_burned_after_5_wrong_attempts(): void
    {
        $user = User::factory()->create();
        $code = $this->requestCode($user);
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->reset($user->email, $wrong)->assertStatus(422)->assertJsonValidationErrors(['code']);
        }

        $this->reset($user->email, $code)->assertStatus(422)->assertJsonValidationErrors(['code']);
        $this->assertFalse(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
    }

    public function test_reset_validates_password_and_code_format(): void
    {
        $user = User::factory()->create();
        $code = $this->requestCode($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email, 'code' => 'abc', 'password' => 'short', 'password_confirmation' => 'other',
        ])->assertStatus(422)->assertJsonValidationErrors(['code', 'password']);

        // A rejected request does not spend the code.
        $this->reset($user->email, $code)->assertOk();
    }

    public function test_unknown_email_reset_gets_same_error_as_wrong_code(): void
    {
        $this->reset('tidak-ada@example.com', '123456')->assertStatus(422)->assertJsonValidationErrors(['code']);
    }

    public function test_forgot_is_limited_per_stored_user_without_revealing_it(): void
    {
        $user = User::factory()->create(['email' => 'andi@example.com']);
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'tidak-ada@example.com'])->json();

        // Case variants hit the same stored user, so they share one limit.
        foreach (['andi@example.com', 'ANDI@example.com', 'Andi@Example.com', 'andi@EXAMPLE.com'] as $email) {
            $this->assertSame($unknown, $this->postJson('/api/v1/auth/forgot-password', ['email' => $email])->assertOk()->json());
        }

        Notification::assertSentToTimes($user, PasswordResetCode::class, 3);
    }

    public function test_reset_guesses_are_capped_per_user_across_re_requests(): void
    {
        $user = User::factory()->create();
        $first = $this->requestCode($user);
        $wrong = $first === '000000' ? '111111' : '000000';

        for ($i = 0; $i < 5; $i++) {
            $this->reset($user->email, $wrong)->assertStatus(422);
        }

        // A fresh code does not give 5 more guesses inside the 15-minute window.
        Notification::fake();
        $code = $this->requestCode($user);
        $this->reset($user->email, $code)->assertStatus(422)->assertJsonValidationErrors(['code']);
        $this->assertFalse(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));

        $this->travel(16)->minutes();
        Notification::fake();
        $code = $this->requestCode($user);
        $this->reset($user->email, $code)->assertOk();
    }

    public function test_array_email_is_a_validation_error(): void
    {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => ['a@example.com']])
            ->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->postJson('/api/v1/auth/reset-password', ['email' => ['a@example.com'], 'code' => '123456', 'password' => self::NEW_PASSWORD, 'password_confirmation' => self::NEW_PASSWORD])
            ->assertStatus(422)->assertJsonValidationErrors(['email']);
    }

    public function test_lookup_ignores_email_case(): void
    {
        $user = User::factory()->create(['email' => 'Siti.Aminah@Example.com']);

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'siti.aminah@example.com'])->assertOk();
        $code = null;
        Notification::assertSentTo($user, PasswordResetCode::class, function (PasswordResetCode $n) use (&$code) {
            $code = $n->code;

            return true;
        });

        $this->reset('SITI.AMINAH@EXAMPLE.COM', $code)->assertOk();
        $this->assertTrue(Hash::check(self::NEW_PASSWORD, $user->fresh()->password));
    }

    public function test_reset_rotates_remember_token_and_ends_web_sessions(): void
    {
        $user = User::factory()->create(['remember_token' => 'old-remember-token']);
        $other = User::factory()->create();
        foreach ([[$user->id, 's1'], [$user->id, 's2'], [$other->id, 's3']] as [$id, $sid]) {
            DB::table('sessions')->insert(['id' => $sid, 'user_id' => $id, 'payload' => '', 'last_activity' => time()]);
        }
        $code = $this->requestCode($user);

        $this->reset($user->email, $code)->assertOk();

        $this->assertNotSame('old-remember-token', $user->fresh()->remember_token);
        $this->assertSame(['s3'], DB::table('sessions')->pluck('id')->all());
    }

    public function test_code_notification_is_queued(): void
    {
        $this->assertInstanceOf(ShouldQueue::class, new PasswordResetCode('123456'));
    }

    public function test_forgot_is_throttled_per_ip(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/forgot-password', ['email' => "u{$i}@example.com"])->assertOk();
        }

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'u99@example.com'])->assertStatus(429);
    }

    public function test_reset_is_throttled_per_ip(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->reset("u{$i}@example.com", '123456')->assertStatus(422);
        }

        $this->reset('u99@example.com', '123456')->assertStatus(429);
    }
}
