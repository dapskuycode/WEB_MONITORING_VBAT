<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        throw_if(app()->isProduction(), \RuntimeException::class, 'Seeder ini hanya untuk data uji dan tidak boleh dijalankan di produksi.');

        $this->call([
            LegacyDataSeeder::class,
            RegionSeeder::class,
            SponsorTierSeeder::class,
            SponsorTierAccountsSeeder::class,
            BestDealAndCampaignSeeder::class,
            FeedConfigSeeder::class,
            GamificationSeeder::class,
            PaymentPackageSeeder::class,
            AccessRuleSeeder::class,
            LegalContentSeeder::class,
            DeviceBrandSeeder::class,
        ]);
    }
}
