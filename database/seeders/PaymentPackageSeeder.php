<?php

namespace Database\Seeders;

use App\Models\PaymentPackage;
use Illuminate\Database\Seeder;

class PaymentPackageSeeder extends Seeder
{
    public function run(): void
    {
        $packages = [
            [
                'code' => 'android',
                'name' => 'Kelas Android',
                'description' => 'Semua materi kelas Android · Hardware Solution Android · E-sertifikat Android',
                'price' => 800000,
                'original_price' => 1500000,
                'type' => 'one_time',
                'entitlements' => ['course_type' => 'android'],
                'is_active' => true,
                'sort_order' => 1,
            ],
            [
                'code' => 'iphone',
                'name' => 'Kelas iPhone',
                'description' => 'Semua materi kelas iPhone · Hardware Solution iPhone · E-sertifikat iPhone',
                'price' => 2000000,
                'original_price' => 3500000,
                'type' => 'one_time',
                'entitlements' => ['course_type' => 'iphone'],
                'is_active' => true,
                'sort_order' => 2,
            ],
            [
                'code' => 'bundling',
                'name' => 'Paket Bundling',
                'description' => 'Semua materi kelas Android dan iPhone · Hardware Solution Android dan iPhone · E-sertifikat Android dan iPhone',
                'price' => 2500000,
                'original_price' => 5000000,
                'type' => 'one_time',
                'entitlements' => ['course_type' => ['android', 'iphone']],
                'is_active' => true,
                'sort_order' => 3,
            ],
            [
                'code' => 'perpanjangan-tahunan',
                'name' => 'Perpanjangan Tahunan',
                'description' => 'Perpanjang akses semua kelas selama 365 hari',
                'price' => 100000,
                'type' => 'subscription',
                'access_days' => 365,
                'entitlements' => ['course_type' => ['android', 'iphone', 'premium']],
                'metadata' => ['renewal_only' => true],
                'is_active' => false,
                'sort_order' => 4,
            ],
        ];

        foreach ($packages as $data) {
            // Paket yang sudah ada dibiarkan supaya harga atur admin tidak tertimpa.
            PaymentPackage::firstOrCreate(
                ['code' => $data['code']],
                $data
            );
        }
    }
}
