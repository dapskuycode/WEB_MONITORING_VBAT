<?php

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicMediaProxyTest extends TestCase
{
    use RefreshDatabase;

    private const PNG_1X1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private string $name;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->name = 'bug025-'.uniqid();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        @rmdir(storage_path('app/public/'.$this->name));
        parent::tearDown();
    }

    private function writeTemp(string $path, string $contents): void
    {
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, $contents);
        $this->files[] = $path;
    }

    private function assertBothRoutes(string $path, int $status): void
    {
        $this->get('/api/v1/media-file?path='.rawurlencode($path))->assertStatus($status);
        $this->get('/api/v1/storage/'.str_replace('%2F', '/', rawurlencode($path)))->assertStatus($status);
    }

    public function test_traversal_to_env_is_rejected(): void
    {
        $this->assertFileExists(base_path('.env.example'));

        $this->assertBothRoutes('../.env', 404);
        $this->assertBothRoutes('../../.env', 404);
        $this->assertBothRoutes('../.env.example', 404);
        $this->get('/api/v1/storage/..%2F.env.example')->assertNotFound();
    }

    public function test_absolute_path_is_rejected(): void
    {
        $this->assertBothRoutes(str_replace('\\', '/', base_path('.env.example')), 404);
    }

    public function test_non_image_file_in_public_storage_is_rejected(): void
    {
        $this->writeTemp(storage_path('app/public/'.$this->name.'.txt'), 'secret');

        $this->assertBothRoutes($this->name.'.txt', 404);
    }

    public function test_svg_is_rejected(): void
    {
        $this->writeTemp(storage_path('app/public/'.$this->name.'.svg'), '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

        $this->assertBothRoutes($this->name.'.svg', 404);
    }

    public function test_png_in_public_storage_is_served_with_headers(): void
    {
        $this->writeTemp(storage_path('app/public/'.$this->name.'/logo.png'), base64_decode(self::PNG_1X1));

        $this->assertBothRoutes($this->name.'/logo.png', 200);
        $this->get('/api/v1/media-file?path='.$this->name.'/logo.png')
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Access-Control-Allow-Origin', '*')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    // LMS line: PDFs are private and served only through the signed, entitlement-checked LMS routes,
    // so the public proxy stays image-only (main's PDF/CSV allowance is intentionally not merged).
    public function test_pdf_in_public_storage_is_not_served_by_public_proxy(): void
    {
        $this->writeTemp(storage_path('app/public/'.$this->name.'.pdf'), "%PDF-1.4
1 0 obj
<<>>
endobj
trailer
<<>>
%%EOF
");

        $this->assertBothRoutes($this->name.'.pdf', 404);
    }

    public function test_csv_in_public_storage_is_not_served_by_public_proxy(): void
    {
        $this->writeTemp(storage_path('app/public/'.$this->name.'.csv'), "id,name
1,Andi
2,Budi
");

        $this->assertBothRoutes($this->name.'.csv', 404);
    }

    public function test_plain_text_and_html_are_rejected(): void
    {
        // Same CSV-looking content but wrong extension must still be refused.
        $this->writeTemp(storage_path('app/public/'.$this->name.'.txt'), "id,name\n1,Andi\n");
        $this->writeTemp(storage_path('app/public/'.$this->name.'.html'), '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>');

        $this->assertBothRoutes($this->name.'.txt', 404);
        $this->assertBothRoutes($this->name.'.html', 404);
    }

    public function test_png_in_public_dir_is_served(): void
    {
        $this->writeTemp(public_path($this->name.'.png'), base64_decode(self::PNG_1X1));

        $this->assertBothRoutes($this->name.'.png', 200);
    }
}
