<?php

namespace Tests\Feature\Admin;

use App\Livewire\FeedManager;
use App\Models\Campaign;
use App\Models\Sponsor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FeedManagerIndonesianTextTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
    }

    public function test_every_tab_is_in_indonesian(): void
    {
        $sponsor = Sponsor::factory()->create();
        Campaign::factory()->create(['sponsor_id' => $sponsor->id, 'status' => 'approved']);

        $english = ['Feed & Campaign Manager', 'Manage campaigns', 'No campaigns found', 'No best deals found', 'No placement configs found',
            'No feed configs found', 'Create', 'Cancel', 'Delete', 'Search campaigns', 'Select Sponsor', 'All Status', 'Probability (%)', '>Enabled<', 'Weight (Priority)'];

        foreach (['campaigns' => 'Belum ada kampanye', 'best-deals' => 'Belum ada Best Deal', 'placement' => 'Belum ada konfigurasi penempatan', 'feed' => 'Belum ada konfigurasi feed'] as $tab => $empty) {
            $component = Livewire::test(FeedManager::class)->set('activeTab', $tab);
            if ($tab !== 'campaigns') {
                $component->assertSee($empty);
            }
            foreach ($english as $text) {
                $component->assertDontSee($text, false);
            }
        }
    }

    public function test_the_campaign_status_is_shown_in_indonesian(): void
    {
        Campaign::factory()->create(['sponsor_id' => Sponsor::factory()->create()->id, 'status' => 'approved']);

        Livewire::test(FeedManager::class)->assertSee('Disetujui');
    }

    public function test_the_flash_messages_are_in_indonesian(): void
    {
        $campaign = Campaign::factory()->create(['sponsor_id' => Sponsor::factory()->create()->id]);

        Livewire::test(FeedManager::class)->call('deleteCampaign', $campaign->id)->assertSee('Kampanye dihapus.');
        Livewire::test(FeedManager::class)->set('feedType', 'best_deals')->call('saveFeedConfig')->assertSee('Konfigurasi feed disimpan.');
    }
}
