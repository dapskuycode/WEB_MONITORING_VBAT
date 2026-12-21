<?php

namespace Database\Seeders;

use App\Models\AccessRule;
use Illuminate\Database\Seeder;

/**
 * Contoh aturan akses. Semuanya nonaktif sampai admin mengaktifkan dari menu Paket & Aturan.
 */
class AccessRuleSeeder extends Seeder
{
    public function run(): void
    {
        AccessRule::firstOrCreate(['name' => 'Alumni Free Premium'], [
            'audience' => 'emails', 'benefit' => 'free', 'period_mode' => 'fixed',
            'starts_at' => '2026-12-01 00:00:00', 'ends_at' => '2027-01-01 23:59:59', 'offer_renewal' => true, 'is_active' => false,
        ]);
        AccessRule::firstOrCreate(['name' => 'Gratis 1 Bulan Pengguna Baru'], [
            'audience' => 'new_users', 'benefit' => 'free', 'period_mode' => 'duration',
            'duration_days' => 30, 'duration_from' => 'registration', 'offer_renewal' => false, 'is_active' => false,
        ]);
    }
}
