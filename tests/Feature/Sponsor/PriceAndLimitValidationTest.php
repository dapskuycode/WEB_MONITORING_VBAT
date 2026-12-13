<?php

namespace Tests\Feature\Sponsor;

use App\Livewire\FeedManager;
use App\Models\Campaign;
use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Models\User;
use Database\Seeders\SponsorTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** BUG-012: harga diskon < harga normal, daily_limit >= 0, weight 1..100. */
class PriceAndLimitValidationTest extends TestCase
{
    use RefreshDatabase;

    private Sponsor $sponsor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SponsorTierSeeder::class);
        $user = User::factory()->create(['role' => 'sponsor']);
        $this->sponsor = Sponsor::factory()->create(['user_id' => $user->id, 'tier' => 'diamond']);
    }

    public static function discountChannels(): array
    {
        $cases = [];
        foreach (['sponsor-products', 'admin product-manager', 'api store'] as $channel) {
            foreach (['lebih besar' => 150000, 'sama' => 100000] as $label => $discount) {
                $cases["{$channel} {$label}"] = [$channel, $discount];
            }
        }

        return $cases;
    }

    #[DataProvider('discountChannels')]
    public function test_discount_must_be_below_price(string $channel, int $discount): void
    {
        $fields = [
            'name' => 'LCD Uji',
            'price' => 100000,
            'discount_price' => $discount,
            'shopee_url' => 'https://shopee.co.id/product/123',
        ];

        if ($channel === 'api store') {
            $this->actingAs($this->sponsor->user)
                ->postJson('/api/v1/products', $fields)
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['discount_price']);
        } else {
            $admin = $channel === 'admin product-manager';
            $this->actingAs($admin ? User::factory()->create(['role' => 'super_admin']) : $this->sponsor->user);
            $component = Livewire::test($admin ? 'admin.product-manager' : 'sponsor.sponsor-products');
            if ($admin) {
                $component->set('sponsor_id', $this->sponsor->id);
            }
            foreach ($fields as $key => $value) {
                $component->set($key, $value);
            }
            $component->call('save')->assertHasErrors(['discount_price']);
        }

        $this->assertSame(0, SponsorProduct::count());
    }

    private function moderation(Campaign $campaign)
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));

        return Livewire::test('admin.campaign-moderation')->call('editLimits', $campaign->id);
    }

    public function test_negative_daily_limit_rejected(): void
    {
        $campaign = Campaign::factory()->hero()->create(['sponsor_id' => $this->sponsor->id, 'daily_limit' => 1000, 'weight' => 2]);

        $this->moderation($campaign)->set('newLimit', -5)->call('saveLimits')->assertHasErrors(['newLimit']);

        $this->assertSame(1000, (int) $campaign->fresh()->daily_limit);
    }

    public function test_weight_below_1_rejected(): void
    {
        $campaign = Campaign::factory()->hero()->create(['sponsor_id' => $this->sponsor->id, 'daily_limit' => 1000, 'weight' => 2]);

        foreach ([-1, 0] as $weight) {
            $this->moderation($campaign)->set('newWeight', $weight)->call('saveLimits')->assertHasErrors(['newWeight']);
        }

        $this->assertSame(2, (int) $campaign->fresh()->weight);
    }

    public function test_weight_above_100_rejected_and_100_accepted(): void
    {
        $campaign = Campaign::factory()->hero()->create(['sponsor_id' => $this->sponsor->id, 'daily_limit' => 1000, 'weight' => 2]);

        $this->moderation($campaign)->set('newWeight', 101)->call('saveLimits')->assertHasErrors(['newWeight']);
        $this->assertSame(2, (int) $campaign->fresh()->weight);

        $this->moderation($campaign)->set('newWeight', 100)->call('saveLimits')->assertHasNoErrors();
        $this->assertSame(100, (int) $campaign->fresh()->weight);
    }

    private function feedCampaign(array $values)
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
        $component = Livewire::test(FeedManager::class)
            ->set('campaignTitle', 'Promo Feed')
            ->set('campaignSponsorId', $this->sponsor->id)
            ->set('campaignPlacementType', 'hero');
        foreach ($values as $key => $value) {
            $component->set($key, $value);
        }

        return $component->call('saveCampaign');
    }

    public function test_feed_manager_rejects_negative_daily_limit(): void
    {
        $this->feedCampaign(['campaignDailyLimit' => -5])->assertHasErrors(['campaignDailyLimit']);
        $this->assertSame(0, Campaign::count());
    }

    public function test_feed_manager_rejects_weight_outside_1_to_100(): void
    {
        foreach ([0, 101] as $weight) {
            $this->feedCampaign(['campaignWeight' => $weight])->assertHasErrors(['campaignWeight']);
        }
        $this->assertSame(0, Campaign::count());
    }

    public function test_feed_manager_accepts_weight_100_with_default_limit(): void
    {
        $this->feedCampaign(['campaignWeight' => 100])->assertHasNoErrors();

        $campaign = Campaign::sole();
        $this->assertSame(100, (int) $campaign->weight);
        $this->assertSame(1000, (int) $campaign->daily_limit);
    }

    public function test_zero_daily_limit_allowed(): void
    {
        $campaign = Campaign::factory()->hero()->create(['sponsor_id' => $this->sponsor->id, 'daily_limit' => 1000, 'weight' => 2]);

        $this->moderation($campaign)->set('newLimit', 0)->call('saveLimits')->assertHasNoErrors();

        $this->assertSame(0, (int) $campaign->fresh()->daily_limit);
    }
}
