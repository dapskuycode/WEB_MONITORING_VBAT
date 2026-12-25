<?php

namespace Tests\Feature\Sponsor;

use App\Livewire\FeedManager;
use App\Models\Campaign;
use App\Models\Sponsor;
use App\Models\SponsorTier;
use App\Models\User;
use Database\Seeders\SponsorTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** BUG-008: media kampanye hanya jpeg/png/webp/mp4/webm; HTML dan SVG ditolak. */
class CampaignMediaUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SponsorTierSeeder::class);
        Storage::fake('public');
        Storage::fake('local');

        $user = User::factory()->create(['role' => 'sponsor']);
        Sponsor::factory()->create(['user_id' => $user->id, 'tier' => 'diamond', 'tier_id' => SponsorTier::where('slug', 'diamond')->value('id')]);
        $this->actingAs($user);
    }

    /** [component, submit action] for the 5 campaign upload components. */
    public static function components(): array
    {
        return [
            'campaigns' => ['sponsor.sponsor-campaigns', 'submitCampaign'],
            'hero' => ['sponsor.sponsor-hero-slider', 'submit'],
            'horizontal' => ['sponsor.sponsor-horizontal-slider', 'submit'],
            'card' => ['sponsor.sponsor-card-slider', 'submit'],
            'popup' => ['sponsor.sponsor-popup-ad', 'submit'],
        ];
    }

    private function submitWith(string $component, string $action, UploadedFile $file)
    {
        $test = Livewire::test($component)
            ->set('title', 'Promo')
            ->set('target_url', 'https://example.com')
            ->set('description', 'Deskripsi promo');

        if ($component !== 'sponsor.sponsor-campaigns') {
            $test->set('start_date', now()->format('Y-m-d'))->set('end_date', now()->addMonth()->format('Y-m-d'));
        }

        return $test->set('mediaFile', $file)->call($action);
    }

    #[DataProvider('components')]
    public function test_html_media_is_rejected(string $component, string $action): void
    {
        $this->submitWith($component, $action, UploadedFile::fake()->createWithContent('x.html', '<script>alert(1)</script>'))
            ->assertHasErrors('mediaFile');

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(0, Campaign::count());
    }

    #[DataProvider('components')]
    public function test_svg_media_is_rejected(string $component, string $action): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';

        $this->submitWith($component, $action, UploadedFile::fake()->createWithContent('x.svg', $svg))
            ->assertHasErrors('mediaFile');

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(0, Campaign::count());
    }

    #[DataProvider('components')]
    public function test_allowed_image_and_video_are_accepted(string $component, string $action): void
    {
        $this->submitWith($component, $action, UploadedFile::fake()->image('b.png'))->assertHasNoErrors();
        $this->assertSame('image', Campaign::latest('id')->first()->media_type);

        $this->submitWith($component, $action, UploadedFile::fake()->create('v.mp4', 100, 'video/mp4'))->assertHasNoErrors();
        $this->assertSame('video', Campaign::latest('id')->first()->media_type);
    }

    #[DataProvider('components')]
    public function test_stored_name_is_random_with_mime_extension(string $component, string $action): void
    {
        $this->submitWith($component, $action, UploadedFile::fake()->image('nama-asli-sponsor.png'))->assertHasNoErrors();

        $path = Campaign::latest('id')->first()->media_path;
        $this->assertStringNotContainsString('nama-asli-sponsor', $path);
        $this->assertStringEndsWith('.png', $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_dashboard_logo_and_header_reject_svg(): void
    {
        $svg = fn () => UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        Livewire::test('sponsor.sponsor-dashboard')->set('logo', $svg())->call('saveLogo')->assertHasErrors('logo');
        Livewire::test('sponsor.sponsor-dashboard')->set('headerImage', $svg())->call('saveHeaderImage')->assertHasErrors('headerImage');

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_admin_feed_manager_rejects_html_media(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));

        Livewire::test(FeedManager::class)
            ->set('campaignTitle', 'Promo')
            ->set('campaignSponsorId', Sponsor::first()->id)
            ->set('campaignPlacementType', 'hero')
            ->set('campaignMediaFile', UploadedFile::fake()->createWithContent('x.html', '<script>alert(1)</script>'))
            ->call('saveCampaign')
            ->assertHasErrors('campaignMediaFile');

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame(0, Campaign::count());
    }
}
