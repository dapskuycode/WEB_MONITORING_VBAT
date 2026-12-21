<?php

namespace Tests\Feature\Seeders;

use App\Models\User;
use Database\Seeders\BestDealAndCampaignSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\LegacyDataSeeder;
use Database\Seeders\SponsorTierAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProductionSeedGuardTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{class-string}>
     */
    public static function demoSeeders(): array
    {
        return [
            'DatabaseSeeder' => [DatabaseSeeder::class],
            'LegacyDataSeeder' => [LegacyDataSeeder::class],
            'SponsorTierAccountsSeeder' => [SponsorTierAccountsSeeder::class],
            'BestDealAndCampaignSeeder' => [BestDealAndCampaignSeeder::class],
        ];
    }

    #[DataProvider('demoSeeders')]
    public function test_demo_seeders_refuse_to_run_in_production(string $seeder): void
    {
        $this->app['env'] = 'production';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('tidak boleh dijalankan di produksi');

        try {
            (new $seeder)->setContainer($this->app)->run();
        } finally {
            $this->assertSame(0, User::count());
        }
    }

    public function test_db_seed_with_class_and_force_is_refused_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(\RuntimeException::class);

        Artisan::call('db:seed', ['--class' => LegacyDataSeeder::class, '--force' => true]);
    }

    public function test_demo_seeder_still_runs_outside_production(): void
    {
        $this->seed(LegacyDataSeeder::class);

        $this->assertDatabaseHas('users', ['email' => 'admin@vbatponsel.com']);
    }
}
