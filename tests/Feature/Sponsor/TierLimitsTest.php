<?php

namespace Tests\Feature\Sponsor;

use App\Models\BestDeal;
use App\Models\Campaign;
use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Models\SponsorTier;
use App\Models\User;
use Database\Seeders\SponsorTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TierLimitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SponsorTierSeeder::class);
        Storage::fake('public');
    }

    private function sponsor(string $tier): Sponsor
    {
        return Sponsor::factory()->create([
            'user_id' => User::factory()->create(['role' => 'sponsor'])->id,
            'tier' => $tier, 'tier_id' => SponsorTier::where('slug', $tier)->value('id'),
        ]);
    }

    /** @return array<string, array{string, string}> component and the lowest tier that includes it */
    public static function limitedTypes(): array
    {
        return [
            'hero' => ['sponsor.sponsor-hero-slider', 'silver'],
            'horizontal' => ['sponsor.sponsor-horizontal-slider', 'bronze'],
            'popup' => ['sponsor.sponsor-popup-ad', 'silver'],
        ];
    }

    #[DataProvider('limitedTypes')]
    public function test_a_sponsor_can_only_request_the_campaign_types_of_its_tier(string $component, string $tier): void
    {
        $request = fn (Sponsor $sponsor) => Livewire::actingAs($sponsor->user)->test($component)
            ->call('openCreateModal')
            ->set('title', 'Promo')->set('target_url', 'https://example.com')->set('mediaFile', UploadedFile::fake()->image('a.jpg'))
            ->call('submit');

        $request($this->sponsor('kontribusi'))->assertHasErrors('title');
        $this->assertSame(0, Campaign::count());

        $request($this->sponsor($tier))->assertHasNoErrors();
        $this->assertSame(1, Campaign::count());
    }

    public function test_best_deal_stops_at_the_slots_of_the_tier(): void
    {
        $sponsor = $this->sponsor('bronze'); // one slot
        [$first, $second] = SponsorProduct::factory()->count(2)->create(['sponsor_id' => $sponsor->id]);
        $page = Livewire::actingAs($sponsor->user)->test('sponsor.sponsor-products');

        $page->call('submitToBestDeal', $first->id)->call('submitToBestDeal', $second->id)
            ->assertSet('flashMessage', 'Slot Best Deal tier Anda sudah penuh (1 slot). Tarik satu produk atau hubungi admin untuk upgrade tier.');
        $this->postJson("/api/v1/products/{$second->id}/best-deal")->assertUnprocessable();
        $this->postJson("/api/v1/products/{$first->id}/best-deal")->assertOk(); // already in: no extra slot
        $this->assertSame([$first->id], BestDeal::active()->first()->products->modelKeys());

        $page->call('removeFromBestDeal', $first->id)->call('submitToBestDeal', $second->id);
        $this->assertSame([$second->id], BestDeal::active()->first()->products->modelKeys());
    }
}
