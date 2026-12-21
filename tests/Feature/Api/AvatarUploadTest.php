<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AvatarUploadTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->user = User::factory()->create(['password' => 'MySecret123']);
    }

    /** A real file on disk: Laravel's fake uploads report a MIME type taken from the name. */
    private function upload(string $bytes, string $name, string $mime = 'image/png'): TestResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'avatar');
        file_put_contents($path, $bytes);
        try {
            return $this->post('/api/v1/user/avatar', ['avatar' => new UploadedFile($path, $name, $mime, null, true)], ['Accept' => 'application/json']);
        } finally {
            @unlink($path);
        }
    }

    private function image(string $format, int $width = 60, int $height = 40): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height, (int) imagecolorallocate($image, 255, 0, 0));
        ob_start();
        ("image{$format}")($image);

        return (string) ob_get_clean();
    }

    /** APP1 block with a rotation tag and a text that stands for the location data. */
    private function withExif(string $jpeg, int $orientation): string
    {
        $exif = "Exif\0\0II*\0".pack('V', 8).pack('v', 1).pack('vvVvv', 0x0112, 3, 1, $orientation, 0).pack('V', 0).'GPS-6.2088,106.8456';

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
    }

    private function storedPath(): string
    {
        $this->assertCount(1, Storage::disk('public')->allFiles());

        return Storage::disk('public')->allFiles()[0];
    }

    public function test_guests_are_refused(): void
    {
        $this->postJson('/api/v1/user/avatar')->assertUnauthorized();
        $this->deleteJson('/api/v1/user/avatar')->assertUnauthorized();
    }

    public function test_a_photo_is_stored_shown_in_the_profile_replaced_and_deleted(): void
    {
        Sanctum::actingAs($this->user);
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.avatar_url', null);

        // About 1 MB: the unused bytes after the image also prove that the file is drawn again.
        $response = $this->upload($this->image('png', 1200, 800).str_repeat('hidden', 170000), 'saya.png')->assertOk();
        $first = $this->storedPath();
        $response->assertExactJson(['success' => true, 'data' => ['avatar_url' => asset('storage/'.$first)]]);
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.avatar_url', asset('storage/'.$first));
        $stored = (string) Storage::disk('public')->get($first);
        $this->assertSame([512, 341, IMAGETYPE_JPEG], array_slice((array) getimagesizefromstring($stored), 0, 3));
        $this->assertStringNotContainsString('hidden', $stored);

        $this->upload($this->image('webp'), 'baru.webp', 'image/webp')->assertOk();
        $this->assertNotSame($first, $this->storedPath());

        $this->deleteJson('/api/v1/user/avatar')->assertOk()->assertExactJson(['success' => true, 'data' => ['avatar_url' => null]]);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.avatar_url', null);
        $this->deleteJson('/api/v1/user/avatar')->assertOk();
    }

    /** @return array<string, array{string, string}> */
    public static function badFiles(): array
    {
        $header = "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR';
        $ihdr = fn (int $side) => pack('NNCCCCC', $side, $side, 8, 6, 0, 0, 0);

        return [
            'pdf renamed to png' => ["%PDF-1.4\nbukan foto", 'Gunakan foto JPG, PNG, atau WEBP.'],
            'script renamed to png' => ['<?php echo 1;', 'Gunakan foto JPG, PNG, atau WEBP.'],
            'svg renamed to png' => ['<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'Gunakan foto JPG, PNG, atau WEBP.'],
            'gif' => ['GIF89a'.pack('vvCCC', 1, 1, 0, 0, 0).';', 'Gunakan foto JPG, PNG, atau WEBP.'],
            'png header without pixels' => [$header.$ihdr(10).pack('N', crc32('IHDR'.$ihdr(10))), 'Foto rusak atau tidak dapat dibaca. Pilih foto lain.'],
            'small file that unpacks to 900 megapixels' => [$header.$ihdr(30000).pack('N', crc32('IHDR'.$ihdr(30000))), 'Resolusi foto terlalu besar. Gunakan foto maksimal 16 megapiksel.'],
            '3 MB' => [str_repeat('x', 3 * 1024 * 1024), ''],
        ];
    }

    #[DataProvider('badFiles')]
    public function test_a_bad_file_is_refused_and_the_old_photo_stays(string $bytes, string $message): void
    {
        Sanctum::actingAs($this->user);
        $this->upload($this->image('jpeg'), 'lama.jpg')->assertOk();
        $old = $this->storedPath();

        if ($message === '') {
            $bytes = $this->image('png').$bytes;
            $message = 'Ukuran foto maksimal 2 MB.';
        }
        $this->upload($bytes, 'foto.png')->assertUnprocessable()->assertJsonPath('errors.avatar', [$message]);

        $this->assertSame($old, $this->storedPath());
        $this->assertSame($old, $this->user->fresh()->avatar_url);
    }

    public function test_location_data_is_removed_and_a_sideways_phone_photo_is_turned_upright(): void
    {
        Sanctum::actingAs($this->user);
        $sideways = $this->withExif($this->image('jpeg'), 6);
        $this->assertStringContainsString('GPS-6.2088', $sideways);
        $this->upload($sideways, 'kamera.jpg', 'image/jpeg')->assertOk();

        $stored = (string) Storage::disk('public')->get($this->storedPath());
        foreach (['GPS-6.2088', 'Exif'] as $metadata) {
            $this->assertStringNotContainsString($metadata, $stored);
        }
        // Tag 6 means "turn clockwise": the red left half must end up on top.
        $image = imagecreatefromstring($stored);
        $this->assertSame([40, 60], [imagesx($image), imagesy($image)]);
        $red = fn (int $y) => (imagecolorat($image, 20, $y) >> 16) & 0xFF;
        $this->assertGreaterThan(200, $red(5));
        $this->assertLessThan(60, $red(55));
    }

    public function test_deleting_the_account_deletes_the_photo(): void
    {
        Sanctum::actingAs($this->user);
        $this->upload($this->image('png'), 'saya.png')->assertOk();
        $this->storedPath();
        $this->deleteJson('/api/v1/auth/account', ['current_password' => 'MySecret123'])->assertOk();

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertNull(User::withTrashed()->find($this->user->id)->avatar_url);
    }

    public function test_a_photo_address_from_another_provider_is_shown_as_is_and_never_treated_as_our_file(): void
    {
        $this->user->update(['avatar_url' => 'https://lh3.example.com/a.jpg']);
        Sanctum::actingAs($this->user);
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.avatar_url', 'https://lh3.example.com/a.jpg');
        $this->deleteJson('/api/v1/user/avatar')->assertOk();
        $this->assertNull($this->user->fresh()->avatar_url);
    }
}
