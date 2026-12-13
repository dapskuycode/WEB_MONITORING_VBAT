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

    public function test_editing_only_dates_keeps_approved(): void
    {
        $this->edit()->set('end_date', now()->addMonths(2)->format('Y-m-d'))->call('submit')->assertHasNoErrors();

        $this->assertSame('approved', $this->campaign->fresh()->status);
        $this->assertSame(0, AdminNotification::where('type', 'campaign.resubmitted')->count());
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
