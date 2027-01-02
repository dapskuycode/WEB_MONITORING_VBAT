<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignLog;
use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardSponsorNumbersTest extends TestCase
{
    use RefreshDatabase;

    public function test_views_and_clicks_are_counted_and_never_estimated(): void
    {
        $seen = Sponsor::factory()->create(['name' => 'Mitra Dilihat', 'weight' => 100]);
        Sponsor::factory()->create(['name' => 'Mitra Sepi', 'weight' => 100]);
        $campaign = Campaign::factory()->create(['sponsor_id' => $seen->id]);
        $product = SponsorProduct::factory()->create(['sponsor_id' => $seen->id, 'sold_count' => 500]);
        foreach ([['campaign_id' => $campaign->id, 'event_type' => 'impression'], ['campaign_id' => $campaign->id, 'event_type' => 'impression'], ['sponsor_product_id' => $product->id, 'event_type' => 'view'],
            ['campaign_id' => $campaign->id, 'event_type' => 'click'], ['campaign_id' => $campaign->id, 'event_type' => 'selection']] as $log) {
            CampaignLog::create([...$log, 'created_at' => now()]);
        }

        $html = $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get('/dashboard')->assertOk()->assertDontSee('Estimasi')->getContent();

        $this->assertStringContainsString('3 Tayangan', $html);
        $this->assertStringContainsString('1 Klik', $html);
        $this->assertStringContainsString('0 Tayangan', $html);
    }
}
