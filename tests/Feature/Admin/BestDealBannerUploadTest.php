<?php

namespace Tests\Feature\Admin;

use App\Livewire\FeedManager;
use App\Models\BestDeal;
use App\Models\User;
use App\Support\CampaignMediaRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Tests\TestCase;

/** BUG-026: banner best deal hanya gambar jpeg/png/webp; HTML dan SVG ditolak. */
class BestDealBannerUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));
    }

    private function save(UploadedFile $file)
    {
        return Livewire::test(FeedManager::class)
            ->set('bestDealTitle', 'Promo')
            ->set('bestDealBannerFile', $file)
            ->call('saveBestDeal');
    }

    public function test_html_banner_rejected(): void
    {
        $this->save(UploadedFile::fake()->createWithContent('x.html', '<script>alert(1)</script>'))
            ->assertHasErrors('bestDealBannerFile');
        $this->assertSame(0, BestDeal::count());
    }

    public function test_svg_banner_rejected(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
        $this->save(UploadedFile::fake()->createWithContent('x.svg', $svg))
            ->assertHasErrors('bestDealBannerFile');
        $this->assertSame(0, BestDeal::count());
    }

    public function test_valid_png_banner_stored(): void
    {
        $this->save(UploadedFile::fake()->image('banner.png'))->assertHasNoErrors();
        $path = BestDeal::firstOrFail()->banner_path;
        $this->assertNotNull($path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_svg_content_named_png_rejected(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'bd');
        file_put_contents($tmp, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $file = new UploadedFile($tmp, 'x.png', null, null, true);

        $v = Validator::make(['f' => $file], ['f' => CampaignMediaRules::thumbnail()]);
        $this->assertTrue($v->fails());
        @unlink($tmp);
    }
}
