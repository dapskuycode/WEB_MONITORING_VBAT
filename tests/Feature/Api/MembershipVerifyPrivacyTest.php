<?php

namespace Tests\Feature\Api;

use App\Models\Course;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** BUG-044: verifikasi membership publik dibatasi 30/menit per IP dan nama disamarkan; register juga di-throttle. */
class MembershipVerifyPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private function membershipFor(string $name, string $number = 'VBAT-2026-0009'): Membership
    {
        return Membership::create([
            'user_id' => User::factory()->create(['name' => $name])->id,
            'membership_number' => $number,
            'status' => 'active',
            'purchase_type' => 'iphone',
            'issued_at' => now(),
        ]);
    }

    public static function names(): array
    {
        return [
            'two words' => ['Andi Tanuwijaya', 'Andi T.'],
            'three words' => ['Andi Budi Tanuwijaya', 'Andi T.'],
            'single word' => ['Andi', 'A***'],
            'single multibyte word' => ['éclair', 'É***'],
            'extra spaces and lowercase' => ['  siti   aminah ', 'siti A.'],
            'multibyte initial' => ['Andi Éclair', 'Andi É.'],
        ];
    }

    #[DataProvider('names')]
    public function test_verify_masks_name(string $name, string $masked): void
    {
        $this->membershipFor($name);

        $this->getJson('/api/v1/membership/verify/VBAT-2026-0009')
            ->assertOk()
            ->assertJsonPath('data.user_name', $masked)
            ->assertJsonPath('data.membership_number', 'VBAT-2026-0009')
            ->assertJsonPath('data.is_active', true);
    }

    public function test_verify_is_throttled_at_30_per_minute(): void
    {
        $this->membershipFor('Andi Tanuwijaya');

        for ($i = 0; $i < 30; $i++) {
            $this->getJson('/api/v1/membership/verify/VBAT-2026-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT))
                ->assertStatus($i === 9 ? 200 : 404);
        }

        $this->getJson('/api/v1/membership/verify/VBAT-2026-0009')->assertStatus(429);
    }

    public function test_register_is_throttled_at_30_per_minute(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->postJson('/api/v1/auth/register', [])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/register', [])->assertStatus(429);
    }

    public function test_verify_and_register_do_not_share_the_login_limit(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->getJson('/api/v1/membership/verify/NOPE-'.$i)->assertNotFound();
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'x@example.com', 'password' => 'wrong'])
            ->assertStatus(422);
    }

    public function test_public_web_pages_do_not_use_up_login_attempts(): void
    {
        $user = User::factory()->create(['role' => 'student', 'password' => 'rahasia-benar']);
        $course = Course::factory()->create();

        for ($i = 0; $i < 10; $i++) {
            $this->get('/verify/ACAK-'.$i)->assertNotFound();
            $this->get('/membership/verify/ACAK-'.$i)->assertNotFound();
            $this->get("/courses/{$course->id}")->assertOk();
        }

        $this->get('/verify/ACAK')->assertStatus(429); // the pages keep their own 30 per minute
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'rahasia-benar'])->assertOk();
    }
}
