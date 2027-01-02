<?php

namespace Tests\Feature\Api;

use App\Models\City;
use App\Models\Course;
use App\Models\Province;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Defects found by the black-box run of 2 January 2027 (docs/testing/black-box.md). */
class BlackBoxFindingsTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('wildcards')]
    public function test_a_wildcard_in_the_search_box_is_an_ordinary_character(string $text): void
    {
        Course::factory()->create(['title' => 'Kelas Android', 'status' => 'published']);

        $this->getJson('/api/v1/search?q='.urlencode($text))->assertOk()->assertJsonCount(0, 'data.courses');
        $this->getJson('/api/v1/search?q=android')->assertOk()->assertJsonCount(1, 'data.courses');
    }

    /** @return array<string, array{string}> */
    public static function wildcards(): array
    {
        return ['percent' => ['%'], 'underscore' => ['_'], 'both' => ['A%d_oid']];
    }

    public function test_an_alumni_shop_needs_a_city_of_its_own_province(): void
    {
        $west = Province::create(['id' => 32, 'name' => 'Jawa Barat']);
        $jakarta = Province::create(['id' => 31, 'name' => 'DKI Jakarta']);
        $city = City::create(['id' => 3171, 'province_id' => $jakarta->id, 'name' => 'Jakarta Selatan']);
        $shop = ['shop_name' => 'Konter Uji', 'address' => 'Jl. Uji No. 1', 'city_id' => $city->id, 'is_public_opt_in' => true];
        $this->actingAs(User::factory()->create());

        $this->putJson('/api/v1/user/alumni-shop', [...$shop, 'province_id' => $west->id])->assertUnprocessable()->assertJsonValidationErrors('city_id');
        $this->putJson('/api/v1/user/alumni-shop', [...$shop, 'province_id' => $jakarta->id])->assertOk();
    }

    public function test_pages_cannot_be_framed_by_another_site(): void
    {
        foreach (['/login', '/api/v1/app-config'] as $url) {
            $this->get($url)->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
    }

    public function test_the_api_explains_a_blocked_login_in_indonesian(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'salah']);
        }

        $blocked = $this->postJson('/api/v1/auth/login', ['email' => 'a@example.com', 'password' => 'salah'])->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertStringStartsWith('Terlalu banyak percobaan', $blocked->json('message'));
    }
}
