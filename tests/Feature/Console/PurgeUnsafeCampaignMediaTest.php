<?php

namespace Tests\Feature\Console;

use App\Models\Campaign;
use App\Models\Sponsor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** BUG-008: bersihkan media kampanye lama yang tipenya tidak diizinkan. */
class PurgeUnsafeCampaignMediaTest extends TestCase
{
    use RefreshDatabase;

    private const EVIL = 'campaigns/hero/evil.html';

    private const SAFE = 'campaigns/hero/ok.png';

    private Campaign $campaign;

    private Campaign $safeCampaign;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::disk('public')->put(self::EVIL, '<html><body><script>alert(1)</script></body></html>');
        Storage::disk('public')->put(self::SAFE, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j5r8AAAAASUVORK5CYII='));

        $sponsor = Sponsor::factory()->create();
        $this->campaign = Campaign::factory()->create(['sponsor_id' => $sponsor->id, 'media_path' => self::EVIL, 'status' => 'active']);
        $this->safeCampaign = Campaign::factory()->create(['sponsor_id' => $sponsor->id, 'media_path' => self::SAFE, 'status' => 'active']);
    }

    public function test_dry_run_lists_without_deleting(): void
    {
        $this->artisan('campaigns:purge-unsafe-media')
            ->expectsOutputToContain(self::EVIL)
            ->doesntExpectOutputToContain(self::SAFE)
            ->assertSuccessful();

        Storage::disk('public')->assertExists(self::EVIL);
        $this->assertSame('active', $this->campaign->fresh()->status);
    }

    public function test_delete_removes_file_and_rejects_campaign(): void
    {
        $this->artisan('campaigns:purge-unsafe-media', ['--delete' => true])->assertSuccessful();

        Storage::disk('public')->assertMissing(self::EVIL);
        Storage::disk('public')->assertExists(self::SAFE);

        $this->campaign->refresh();
        $this->assertSame('rejected', $this->campaign->status);
        $this->assertSame('Media dihapus: tipe berkas tidak diizinkan.', $this->campaign->rejection_reason);
        $this->assertSame('active', $this->safeCampaign->fresh()->status);
    }
}
