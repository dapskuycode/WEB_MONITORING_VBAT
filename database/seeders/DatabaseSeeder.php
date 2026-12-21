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
