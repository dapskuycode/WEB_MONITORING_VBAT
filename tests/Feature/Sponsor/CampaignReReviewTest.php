<?php

namespace Tests\Feature\Sponsor;

use App\Models\AdminNotification;
use App\Models\Campaign;
use App\Models\Sponsor;
use App\Models\User;
use Database\Seeders\SponsorTierSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** BUG-009: perubahan konten kampanye yang sudah disetujui mengembalikannya ke review admin. */
class CampaignReReviewTest extends TestCase
{
    use RefreshDatabase;

    private Campaign $campaign;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SponsorTierSeeder::class);
        Storage::fake('public');

        $user = User::factory()->create(['role' => 'sponsor']);
        $sponsor = Sponsor::factory()->create(['user_id' => $user->id, 'tier' => 'diamond']);
        $this->campaign = Campaign::factory()->hero()->create([
            'sponsor_id' => $sponsor->id,
            'status' => 'approved',
            'target_url' => 'https://asli.example',
            'description' => null,
        ]);
        $this->actingAs($user);
    }

    private function edit()
    {
        return Livewire::test('sponsor.sponsor-hero-slider')->call('editCampaign', $this->campaign->id);
    }

    public function test_editing_link_of_approved_campaign_resets_to_pending(): void
    {
        $this->edit()->set('target_url', 'https://lain.example')->call('submit')
            ->assertHasNoErrors()
            ->assertSet('successMessage', 'Perubahan dikirim ulang dan menunggu persetujuan admin.');

        $this->assertSame('pending', $this->campaign->fresh()->status);
        $this->assertSame('https://lain.example', $this->campaign->fresh()->target_url);
    }

    public function test_editing_media_or_title_resets_to_pending(): void
    {
        $this->edit()->set('title', 'Judul baru')->call('submit')->assertHasNoErrors();
        $this->assertSame('pending', $this->campaign->fresh()->status);

        $this->campaign->update(['status' => 'active', 'rejection_reason' => 'lama']);

        $this->edit()->set('mediaFile', UploadedFile::fake()->image('baru.jpg'))->call('submit')->assertHasNoErrors();
        $fresh = $this->campaign->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->assertNull($fresh->rejection_reason);
    }

    /** BUG-034: paused campaigns are shown as public fallback and can be resumed. */
    public function test_editing_link_of_paused_campaign_resets_to_pending(): void
    {
        $this->campaign->update(['status' => 'paused']);

        $this->edit()->set('target_url', 'https://lain.example')->call('submit')->assertHasNoErrors();

        $this->assertSame('pending', $this->campaign->fresh()->status);
    }

    public function test_editing_only_dates_keeps_approved(): void
    {
        $this->edit()->set('end_date', now()->addMonths(2)->format('Y-m-d'))->call('submit')->assertHasNoErrors();

        $this->assertSame('approved', $this->campaign->fresh()->status);
        $this->assertSame(0, AdminNotification::where('type', 'campaign.resubmitted')->count());
    }

    /** BUG-028 */
    public function test_editing_only_dates_of_video_campaign_keeps_custom_thumbnail(): void
    {
        // VideoThumbnailService reads storage_path() directly, so a real video is needed to reach the overwrite.
        $media = 'campaigns/hero/bug028-'.uniqid().'.mp4';
        $full = storage_path('app/public/'.$media);
        @mkdir(dirname($full), 0777, true);
        @exec('ffmpeg -y -f lavfi -i color=c=black:s=16x16:d=2 -pix_fmt yuv420p '.escapeshellarg($full).' 2>&1', $out, $ret);
        if ($ret !== 0 || ! is_file($full)) {
            $this->markTestSkipped('ffmpeg tidak tersedia untuk membuat video uji.');
        }

        try {
            $this->campaign->update([
                'media_type' => 'video',
                'media_path' => $media,
                'thumbnail_path' => 'campaigns/thumbs/kustom.jpg',
            ]);

            $this->edit()->set('end_date', now()->addMonths(2)->format('Y-m-d'))->call('submit')->assertHasNoErrors();

            $fresh = $this->campaign->fresh();
            $this->assertSame('campaigns/thumbs/kustom.jpg', $fresh->thumbnail_path);
            $this->assertSame('approved', $fresh->status);
        } finally {
            @unlink($full);
            @unlink(preg_replace('/\.mp4$/', '_thumb.jpg', $full));
        }
    }

    public function test_pending_campaign_disappears_from_public_banners(): void
    {
        $this->getJson('/api/v1/banners/hero')->assertOk()->assertJsonFragment(['id' => $this->campaign->id]);

        $this->edit()->set('target_url', 'https://lain.example')->call('submit')->assertHasNoErrors();

        $this->assertNotContains($this->campaign->id, $this->getJson('/api/v1/banners/hero')->assertOk()->json('data.*.id'));
    }

    public function test_resubmission_is_recorded(): void
    {
        $this->edit()->set('target_url', 'https://lain.example')->call('submit')->assertHasNoErrors();

        $this->assertDatabaseHas('admin_notifications', [
            'type' => 'campaign.resubmitted',
            'target_type' => 'campaign',
            'target_id' => $this->campaign->id,
        ]);
    }
}
