<?php

namespace Database\Seeders;

use App\Models\DeviceBrand;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DeviceBrandSeeder extends Seeder
{
    /** The list the mobile app used to hardcode; true marks its popular row. */
    private const BRANDS = [
        'Advan' => false, 'Apple' => true, 'Asus' => false, 'Infinix' => false, 'Itel' => false, 'Oppo' => true,
        'Realme' => false, 'Samsung' => true, 'Tecno' => false, 'Vivo' => true, 'Xiaomi' => true,
    ];

    public function run(): void
    {
        foreach (self::BRANDS as $name => $popular) {
            DeviceBrand::firstOrCreate(['slug' => Str::slug($name)], ['name' => $name, 'is_popular' => $popular]);
        }
    }
}
