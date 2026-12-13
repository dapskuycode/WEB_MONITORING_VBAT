<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** BUG-018: proxy media publik tidak menyajikan SVG dari disk unggahan. */
class PublicMediaSvgTest extends TestCase
{
    use RefreshDatabase;

    private const SVG = '<svg xmlns="http://www.w3.org/2000/svg" width="1" height="1"><script>alert(1)</script></svg>';

    private ?string $tempAsset = null;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    protected function tearDown(): void
    {
        if ($this->tempAsset && is_file($this->tempAsset)) {
            unlink($this->tempAsset);
        }

        parent::tearDown();
    }

    public function test_svg_from_public_disk_returns_404(): void
    {
        Storage::disk('public')->put('campaigns/x.svg', self::SVG);

        $this->get('/api/v1/storage/campaigns/x.svg')->assertNotFound();
        $this->get('/api/v1/media-file?path=campaigns/x.svg')->assertNotFound();
    }

    public function test_svg_from_public_assets_still_served(): void
    {
        $name = 'bug018-test-'.uniqid().'.svg';
        $this->tempAsset = public_path($name);
        file_put_contents($this->tempAsset, self::SVG);

        $this->get('/api/v1/storage/'.$name)->assertOk();
    }

    public function test_response_has_sandbox_csp(): void
    {
        Storage::disk('public')->put('pixel.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j5r8AAAAASUVORK5CYII='));

        $csp = $this->get('/api/v1/storage/pixel.png')->assertOk()->headers->get('Content-Security-Policy');

        $this->assertStringContainsString('sandbox', (string) $csp);
    }
}
