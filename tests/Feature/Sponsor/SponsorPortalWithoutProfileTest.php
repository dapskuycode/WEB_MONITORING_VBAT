<?php

namespace Tests\Feature\Sponsor;

use App\Models\Campaign;
use App\Models\PushNotification;
use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Models\User;
use Database\Seeders\SponsorTierSeeder;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SponsorPortalWithoutProfileTest extends TestCase
{
    use RefreshDatabase;

    private const NOTICE = 'Profil sponsor Anda belum lengkap. Hubungi admin VBAT.';

    private const PICKER = 'Pilih sponsor untuk dikelola';

    private Sponsor $first;

    private SponsorProduct $product;

    private Campaign $campaign;

    private PushNotification $notification;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SponsorTierSeeder::class);

        // Sponsor pertama (dulu target fallback Sponsor::first() / "Quantum").
        $this->first = Sponsor::factory()->create([
            'name' => 'Quantum',
            'slug' => 'quantum',
            'tier' => 'diamond',
            'description' => 'Deskripsi asli',
        ]);
        $this->product = SponsorProduct::factory()->create(['sponsor_id' => $this->first->id]);
        $this->campaign = Campaign::factory()->create(['sponsor_id' => $this->first->id, 'placement_type' => 'hero_slider']);
        $this->notification = PushNotification::create([
            'sponsor_id' => $this->first->id,
            'title' => 'Notif asli',
            'message' => 'Pesan asli',
            'target_audience' => 'all',
            'status' => 'pending',
        ]);
    }

    /** [component, write action, argument kind] for every write action of the 8 portal components. */
    public static function writeActions(): array
    {
        return [
            'dashboard saveProfile' => ['sponsor.sponsor-dashboard', 'saveProfile', null],
            'dashboard saveHeaderImage' => ['sponsor.sponsor-dashboard', 'saveHeaderImage', null],
            'dashboard saveLogo' => ['sponsor.sponsor-dashboard', 'saveLogo', null],
            'products save' => ['sponsor.sponsor-products', 'save', null],
            'products editProduct' => ['sponsor.sponsor-products', 'editProduct', 'product'],
            'products deleteProduct' => ['sponsor.sponsor-products', 'deleteProduct', 'product'],
            'products toggleStatus' => ['sponsor.sponsor-products', 'toggleStatus', 'product'],
            'products submitToBestDeal' => ['sponsor.sponsor-products', 'submitToBestDeal', 'product'],
            'products removeFromBestDeal' => ['sponsor.sponsor-products', 'removeFromBestDeal', 'product'],
            'campaigns submitCampaign' => ['sponsor.sponsor-campaigns', 'submitCampaign', null],
            'hero submit' => ['sponsor.sponsor-hero-slider', 'submit', null],
            'hero editCampaign' => ['sponsor.sponsor-hero-slider', 'editCampaign', 'campaign'],
            'hero deleteCampaign' => ['sponsor.sponsor-hero-slider', 'deleteCampaign', 'campaign'],
            'horizontal submit' => ['sponsor.sponsor-horizontal-slider', 'submit', null],
            'horizontal editCampaign' => ['sponsor.sponsor-horizontal-slider', 'editCampaign', 'campaign'],
            'horizontal deleteCampaign' => ['sponsor.sponsor-horizontal-slider', 'deleteCampaign', 'campaign'],
            'card submit' => ['sponsor.sponsor-card-slider', 'submit', null],
            'card editCampaign' => ['sponsor.sponsor-card-slider', 'editCampaign', 'campaign'],
            'card deleteCampaign' => ['sponsor.sponsor-card-slider', 'deleteCampaign', 'campaign'],
            'popup submit' => ['sponsor.sponsor-popup-ad', 'submit', null],
            'popup editCampaign' => ['sponsor.sponsor-popup-ad', 'editCampaign', 'campaign'],
            'popup deleteCampaign' => ['sponsor.sponsor-popup-ad', 'deleteCampaign', 'campaign'],
            'notifications submit' => ['sponsor.sponsor-notifications', 'submit', null],
            'notifications editNotification' => ['sponsor.sponsor-notifications', 'editNotification', 'notification'],
            'notifications deleteNotification' => ['sponsor.sponsor-notifications', 'deleteNotification', 'notification'],
        ];
    }

    private function args(?string $kind): array
    {
        return match ($kind) {
            'product' => [$this->product->id],
            'campaign' => [$this->campaign->id],
            'notification' => [$this->notification->id],
            default => [],
        };
    }

    private function snapshot(): array
    {
        return [
            'products' => SponsorProduct::withTrashed()->count(),
            'active_products' => SponsorProduct::count(),
            'campaigns' => Campaign::count(),
            'notifications' => PushNotification::count(),
            'first_products' => SponsorProduct::where('sponsor_id', $this->first->id)->count(),
            'first_campaigns' => Campaign::where('sponsor_id', $this->first->id)->count(),
            'first_notifications' => PushNotification::where('sponsor_id', $this->first->id)->count(),
            'product_active' => (bool) $this->product->fresh()->is_active,
            'sponsor' => $this->first->fresh()->only(['description', 'website_url', 'marketplace_url', 'logo_path', 'header_image_url']),
        ];
    }

    #[DataProvider('writeActions')]
    public function test_sponsor_without_profile_sees_notice_and_cannot_mutate(string $component, string $action, ?string $kind): void
    {
        $user = User::factory()->create(['role' => 'sponsor']);
        $before = $this->snapshot();

        Livewire::actingAs($user)
            ->test($component)
            ->assertOk()
            ->assertSet('sponsor', null)
            ->assertSee(self::NOTICE)
            ->assertDontSee(self::PICKER)
            ->call($action, ...$this->args($kind))
            ->assertForbidden();

        $this->assertSame($before, $this->snapshot());
    }

    public function test_sponsor_only_touches_own_records(): void
    {
        $user = User::factory()->create(['role' => 'sponsor']);
        $own = Sponsor::factory()->create(['user_id' => $user->id, 'tier' => 'diamond']);

        // findOrFail scoped to the own sponsor_id: ModelNotFoundException is rendered as HTTP 404.
        $this->assertNotFoundFor(fn () => Livewire::actingAs($user)
            ->test('sponsor.sponsor-products')
            ->assertDontSee(self::NOTICE)
            ->call('deleteProduct', $this->product->id));

        $this->assertNotSoftDeleted('sponsor_products', ['id' => $this->product->id]);

        $this->assertNotFoundFor(fn () => Livewire::actingAs($user)
            ->test('sponsor.sponsor-hero-slider')
            ->call('deleteCampaign', $this->campaign->id));

        $this->assertDatabaseHas('campaigns', ['id' => $this->campaign->id]);

        Livewire::actingAs($user)
            ->test('sponsor.sponsor-products')
            ->set('name', 'Produk Milik Sendiri')
            ->set('price', 10000)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sponsor_products', ['name' => 'Produk Milik Sendiri', 'sponsor_id' => $own->id]);
    }

    private function assertNotFoundFor(callable $callback): void
    {
        try {
            $callback();
        } catch (ModelNotFoundException $e) {
            $this->assertSame(404, $this->app[ExceptionHandler::class]->render(request(), $e)->getStatusCode());

            return;
        }

        $this->fail('Expected a 404 (ModelNotFoundException).');
    }

    #[DataProvider('writeActions')]
    public function test_super_admin_must_pick_sponsor(string $component, string $action, ?string $kind): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $before = $this->snapshot();

        Livewire::actingAs($admin)
            ->test($component)
            ->assertOk()
            ->assertSet('sponsor', null)
            ->assertSee(self::PICKER)
            ->assertDontSee(self::NOTICE)
            ->call($action, ...$this->args($kind))
            ->assertForbidden();

        $this->assertSame($before, $this->snapshot());
    }

    public function test_super_admin_with_sponsor_id_manages_that_sponsor(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $b = Sponsor::factory()->create(['tier' => 'diamond']);

        Livewire::withQueryParams(['sponsor_id' => $b->id])
            ->actingAs($admin)
            ->test('sponsor.sponsor-products')
            ->assertSee(self::PICKER)
            ->set('name', 'Produk Sponsor B')
            ->set('price', 25000)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sponsor_products', ['name' => 'Produk Sponsor B', 'sponsor_id' => $b->id]);
        $this->assertSame(1, SponsorProduct::where('sponsor_id', $this->first->id)->count());
    }

    public function test_super_admin_can_switch_sponsor_from_picker(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $b = Sponsor::factory()->create(['tier' => 'diamond']);

        Livewire::actingAs($admin)
            ->test('sponsor.sponsor-dashboard')
            ->assertSet('sponsor', null)
            ->set('sponsorId', (string) $b->id)
            ->set('description', 'Profil B baru')
            ->call('saveProfile')
            ->assertHasNoErrors();

        $this->assertSame('Profil B baru', $b->fresh()->description);
        $this->assertSame('Deskripsi asli', $this->first->fresh()->description);
    }
}
