<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Provinces, regencies and cities from database/data/wilayah.json. Existing rows are matched by name and keep
 * their ids, because users, sponsors and alumni shops point at them. Safe to run again.
 */
class RegionSeeder extends Seeder
{
    /** The everyday forms older data and the app use for these two. */
    private const DISPLAY = [
        'Daerah Khusus Ibukota Jakarta' => 'DKI Jakarta',
        'Daerah Istimewa Yogyakarta' => 'DI Yogyakarta',
    ];

    public function run(): void
    {
        $data = json_decode((string) file_get_contents(database_path('data/wilayah.json')), true, 512, JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($data) {
            $provinces = DB::table('provinces')->pluck('name', 'id')->mapWithKeys(fn (string $name, int $id) => [$this->key($name) => $id])->all();
            $cities = DB::table('cities')->get(['id', 'province_id', 'name', 'type'])
                ->mapWithKeys(fn (object $city) => [$this->key($city->name, $city->type) => $city])->all();

            foreach ($data['provinces'] as $province) {
                $name = self::DISPLAY[$province['name']] ?? $province['name'];
                $provinceId = $this->save('provinces', $provinces[$this->key($name)] ?? null, $province['code'], ['name' => $name]);

                foreach ($province['cities'] as $city) {
                    $type = str_starts_with($city['name'], 'Kota ') ? 'Kota' : 'Kabupaten';
                    // Type and name are unique nationwide, so a region moved by a province split is still found.
                    $current = $cities[$this->key($city['name'])] ?? null;
                    $cityId = $this->save('cities', $current?->id, $city['code'], ['province_id' => $provinceId, 'name' => $city['name'], 'type' => $type]);

                    if ($current && (int) $current->province_id !== $provinceId) {
                        foreach (['users', 'sponsors', 'alumni_shops'] as $table) {
                            DB::table($table)->where('city_id', $cityId)->update(['province_id' => $provinceId]);
                        }
                    }
                }
            }
        });

        $expected = array_sum(array_map(fn (array $province) => count($province['cities']), $data['provinces']));
        if (DB::table('cities')->count() > $expected) {
            $this->command?->warn('Ada baris kota lama yang namanya tidak cocok dengan data wilayah; periksa dan gabungkan secara manual.');
        }
    }

    /**
     * New rows take the official code as id, as the older data did, unless another row already has it.
     *
     * @param  array<string, int|string>  $values
     */
    private function save(string $table, ?int $id, string $code, array $values): int
    {
        if ($id !== null) {
            DB::table($table)->where('id', $id)->update($values + ['updated_at' => now()]);

            return $id;
        }

        $code = (int) str_replace('.', '', $code);
        $values += ['created_at' => now(), 'updated_at' => now()];

        return DB::table($table)->insertGetId(DB::table($table)->where('id', $code)->exists() ? $values : ['id' => $code] + $values);
    }

    /** One spelling per region: "KAB. SLEMAN", "Sleman" (type Kabupaten) and "Kabupaten Sleman" are the same. */
    private function key(string $name, ?string $type = null): string
    {
        $name = Str::of($name)->upper()->replace('.', '')->squish()
            ->replaceMatches('/^KAB /', 'KABUPATEN ')
            ->replaceMatches('/\b(ADMINISTRASI|ADM)\b/', '')
            ->replace(['DAERAH KHUSUS IBUKOTA', 'DAERAH ISTIMEWA'], ['DKI', 'DI']);

        if ($type !== null && ! $name->startsWith(['KABUPATEN ', 'KOTA '])) {
            $name = $name->prepend(Str::upper($type).' ');
        }

        return $name->replaceMatches('/[^A-Z0-9]/', '')->value();
    }
}
