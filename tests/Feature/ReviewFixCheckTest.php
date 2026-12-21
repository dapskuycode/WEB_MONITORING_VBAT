<?php

namespace Tests\Feature;

use App\Livewire\FeedManager;
use App\Models\Campaign;
use App\Models\FeedConfig;
use App\Models\PlacementConfig;
use App\Models\SponsorTier;
use App\Models\User;
use Database\Seeders\FeedConfigSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Regression tests for the check of the review-2 fixes. */
class ReviewFixCheckTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'super_admin']);
    }

    private function campaign(array $attributes = []): Campaign
    {
        return Campaign::factory()->create(['status' => 'approved', 'placement_type' => 'hero_slider', 'start_date' => now()->subDay(), 'end_date' => now()->addMonth(), ...$attributes]);
    }

    private function feedPage(string $tab): Testable
    {
        return Livewire::actingAs($this->admin())->test(FeedManager::class)->set('activeTab', $tab);
    }

    public function test_feed_an_empty_frequency_saves_the_default_of_ten(): void
    {
        $page = $this->feedPage('placement')->set('placementType', 'popup')->call('savePlacementConfig')->assertHasNoErrors();
        $this->assertSame(10, PlacementConfig::sole()->insertion_interval);

        $page->call('editPlacementConfig', PlacementConfig::sole()->id)->set('placementInterval', 4)->call('savePlacementConfig');
        $page->call('editPlacementConfig', PlacementConfig::sole()->id)->set('placementInterval', '')->call('savePlacementConfig')->assertHasNoErrors();
        $this->assertSame(10, PlacementConfig::sole()->insertion_interval);
    }

    /** @param array<string, mixed> $values */
    #[DataProvider('badValues')]
    public function test_feed_out_of_range_values_get_a_clear_message(string $tab, string $action, array $values, string $field, string $message): void
    {
        $page = $this->feedPage($tab);
        foreach ($values as $property => $value) {
            $page->set($property, $value);
        }

        $page->call($action)->assertHasErrors($field)->assertSee($message);
        $this->assertSame(0, PlacementConfig::count() + FeedConfig::count());
    }

    /** @return array<string, array{0: string, 1: string, 2: array<string, mixed>, 3: string, 4: string}> */
    public static function badValues(): array
    {
        return [
            'no ad' => ['placement', 'savePlacementConfig', ['placementMaxSlots' => 0], 'placementMaxSlots', 'antara 1 dan 20'],
            'too many ads' => ['placement', 'savePlacementConfig', ['placementMaxSlots' => 21], 'placementMaxSlots', 'antara 1 dan 20'],
            'frequency zero' => ['placement', 'savePlacementConfig', ['placementInterval' => 0], 'placementInterval', 'antara 1 dan 100'],
            'share over 100' => ['placement', 'savePlacementConfig', ['placementProbability' => 101], 'placementProbability', 'antara 0 dan 100'],
            'not a number' => ['placement', 'savePlacementConfig', ['placementMaxSlots' => 'tiga'], 'placementMaxSlots', 'antara 1 dan 20'],
            'feed frequency' => ['feed', 'saveFeedConfig', ['feedInterval' => 101], 'feedInterval', 'antara 1 dan 100'],
            'feed banners' => ['feed', 'saveFeedConfig', ['feedMaxBanners' => -1], 'feedMaxBanners', 'antara 0 dan 20'],
        ];
    }

    public function test_feed_campaigns_without_weight_never_break_the_placements_endpoint(): void
    {
        $this->campaign(['weight' => 5]);
        $this->campaign(['weight' => 0]);
        $this->campaign(['weight' => 0]);
        $this->feedPage('placement')->set('placementType', 'hero_slider')->set('placementMaxSlots', 2)->set('placementProbability', 100)->set('placementInterval', 5)
            ->call('savePlacementConfig')->assertHasNoErrors();

        for ($i = 0; $i < 25; $i++) {
            $this->getJson('/api/v1/placements/hero_slider')->assertOk();
        }
        Campaign::query()->update(['weight' => 0]);
        for ($i = 0; $i < 10; $i++) {
            $this->getJson('/api/v1/placements/hero_slider')->assertOk();
        }
    }

    public function test_feed_the_page_edits_the_row_the_feed_reads_next_to_the_seeded_rows(): void
    {
        $this->seed(FeedConfigSeeder::class);
        $page = $this->feedPage('feed');

        $page->set('feedType', 'home')->set('feedBannerType', 'card_slider')->set('feedInterval', 3)->set('feedMaxBanners', 2)->call('saveFeedConfig')->assertHasNoErrors();
        $this->getJson('/api/v1/feed/home')->assertOk()->assertJsonPath('meta.banner_type', 'card_slider')->assertJsonPath('meta.banner_interval', 3);
        $this->assertSame(1, FeedConfig::where('feed_type', 'home')->where('is_active', true)->count());

        // Back to the seeded banner type: that row is used again, no duplicate is made.
        $page->set('feedType', 'home')->set('feedBannerType', 'hero_slider')->set('feedInterval', 6)->set('feedMaxBanners', 1)->call('saveFeedConfig')->assertHasNoErrors();
        $this->getJson('/api/v1/feed/home')->assertJsonPath('meta.banner_type', 'hero_slider')->assertJsonPath('meta.banner_interval', 6);
        $this->assertSame(1, FeedConfig::where('feed_type', 'home')->count(), 'the row in use is edited, not copied');
        $this->getJson('/api/v1/feed/shop')->assertJsonPath('meta.banner_type', 'shop_horizontal');
    }

    public function test_feed_the_banner_endpoint_reads_the_general_row_the_page_saves(): void
    {
        $this->campaign();
        $this->campaign();
        $tier = SponsorTier::factory()->create();
        PlacementConfig::create(['placement_type' => 'hero_slider', 'tier_id' => $tier->id, 'max_slots' => 5, 'target_probability' => 0.5, 'share_of_voice' => 0.2, 'is_active' => true, 'sort_order' => 0]);

        $this->feedPage('placement')->set('placementType', 'hero_slider')->set('placementMaxSlots', 1)->call('savePlacementConfig')->assertHasNoErrors();

        $this->getJson('/api/v1/banners/hero')->assertOk()->assertJsonPath('placement.max_slots', 1)->assertJsonPath('total_slides', 1);
    }
}
