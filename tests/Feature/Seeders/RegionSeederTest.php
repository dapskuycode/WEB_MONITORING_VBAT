<?php

namespace Tests\Feature\Seeders;

use App\Models\City;
use App\Models\Province;
use App\Models\User;
use Database\Seeders\RegionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RegionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_every_province_and_city_once(): void
    {
        $this->seed(RegionSeeder::class);
        $first = DB::table('cities')->orderBy('id')->get(['id', 'province_id', 'name', 'type'])->toJson();
        $this->seed(RegionSeeder::class);

        $this->assertSame(38, Province::count());
        $this->assertSame(514, City::count());
        $this->assertSame(0, Province::doesntHave('cities')->count());
        $this->assertSame($first, DB::table('cities')->orderBy('id')->get(['id', 'province_id', 'name', 'type'])->toJson());
    }

    public function test_rows_that_users_point_at_keep_their_ids(): void
    {
        // Spellings of older data: upper case, short forms, and ids that are not region codes.
        DB::table('provinces')->insert([['id' => 3, 'name' => 'DKI JAKARTA'], ['id' => 4, 'name' => 'D.I. YOGYAKARTA'], ['id' => 91, 'name' => 'PAPUA']]);
        DB::table('cities')->insert([
            ['id' => 7, 'province_id' => 3, 'name' => 'KOTA JAKARTA PUSAT', 'type' => 'Kota'],
            ['id' => 8, 'province_id' => 4, 'name' => 'Sleman', 'type' => 'Kabupaten'],
            // Listed under Papua before the province was split.
            ['id' => 9, 'province_id' => 91, 'name' => 'KABUPATEN MERAUKE', 'type' => 'Kabupaten'],
        ]);
        $jakarta = User::factory()->create(['province_id' => 3, 'city_id' => 7]);
        $merauke = User::factory()->create(['province_id' => 91, 'city_id' => 9]);

        $this->seed(RegionSeeder::class);

        $this->assertSame(38, Province::count());
        $this->assertSame(514, City::count());
        $this->assertSame([3, 7], [$jakarta->refresh()->province_id, $jakarta->city_id]);
        $this->assertSame('DKI Jakarta', $jakarta->province->name);
        $this->assertSame('Kota Administrasi Jakarta Pusat', $jakarta->city->name);
        $this->assertSame('DI Yogyakarta', Province::find(4)->name);
        $this->assertSame('Kabupaten Sleman', City::find(8)->name);
        $this->assertSame('Papua Selatan', $merauke->refresh()->city->province->name);
        $this->assertSame([$merauke->city->province_id, 9], [$merauke->province_id, $merauke->city_id]);
    }

    public function test_saving_a_profile_by_name_picks_exactly_that_city(): void
    {
        $this->seed(RegionSeeder::class);
        $user = User::factory()->create(['role' => 'student']);
        Sanctum::actingAs($user);

        // Each name is also the start of another city's name.
        foreach (['Kota Padang', 'Kabupaten Banjar', 'Kabupaten Kapuas', 'Kabupaten Puncak', 'Kabupaten Batang', 'Kabupaten Padang Lawas'] as $name) {
            $user->forceFill(['province_id' => null, 'city_id' => null])->save();
            $this->postJson('/api/v1/user/demographics', ['city_name' => $name])->assertOk();
            $this->assertSame($name, $user->refresh()->city->name);
        }
    }
}
