<?php

namespace App\Services;

use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AvatarService
{
    private const FOLDER = 'avatars/';

    private const MAX_SIDE = 512;

    /** Decoding takes about 4 bytes of memory per pixel, whatever the size of the file. */
    private const MAX_PIXELS = 4096 * 4096;

    /** Store the photo, or remove it with null, and delete the file it replaces. */
    public function replace(User $user, ?UploadedFile $photo): void
    {
        $path = $photo ? $this->store($photo) : null;

        try {
            $old = DB::transaction(function () use ($user, $path) {
                $row = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                $old = $row->avatar_url;
                $row->update(['avatar_url' => $path]);

                return $old;
            });
        } catch (\Throwable $e) {
            $this->deleteFile($path);
            throw $e;
        }

        $user->refresh();
        $this->deleteFile($old);
    }

    /** The column may also hold a full address from another provider: that is not our file. */
    public function deleteFile(?string $path): void
    {
        if ($path !== null && str_starts_with($path, self::FOLDER)) {
            Storage::disk('public')->delete($path);
        }
    }

    /** Only newly drawn pixels are stored, so location data and anything else hidden in the file is gone. */
    private function store(UploadedFile $photo): string
    {
        $bytes = (string) $photo->get();
        [$width, $height] = @getimagesizefromstring($bytes) ?: [0, 0];
        if ($width * $height > self::MAX_PIXELS) {
            throw ValidationException::withMessages(['avatar' => 'Resolusi foto terlalu besar. Gunakan foto maksimal 16 megapiksel.']);
        }
        $source = $width * $height > 0 ? @imagecreatefromstring($bytes) : false;
        if ($source === false) {
            throw ValidationException::withMessages(['avatar' => 'Foto rusak atau tidak dapat dibaca. Pilih foto lain.']);
        }

        $path = self::FOLDER.Str::random(40).'.jpg';
        $stored = Storage::disk('public')->put($path, $this->jpeg($source, $width, $height, $this->orientation($bytes)));
        abort_if($stored === false, 503, 'Foto belum dapat disimpan. Coba lagi.');

        return $path;
    }

    private function jpeg(GdImage $source, int $width, int $height, int $orientation): string
    {
        $scale = min(1, self::MAX_SIDE / max($width, $height));
        $w = max(1, (int) round($width * $scale));
        $h = max(1, (int) round($height * $scale));
        $image = imagecreatetruecolor($w, $h);
        // JPEG has no transparency.
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 255, 255, 255));
        imagecopyresampled($image, $source, 0, 0, 0, 0, $w, $h, $width, $height);

        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, $orientation === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL);
        }
        $degrees = [3 => 180, 5 => 90, 6 => 270, 7 => 270, 8 => 90][$orientation] ?? 0;
        if ($degrees !== 0) {
            $image = imagerotate($image, $degrees, 0) ?: $image;
        }

        ob_start();
        imagejpeg($image, null, 85);

        return (string) ob_get_clean();
    }

    /** Phones store a portrait photo sideways with a rotation tag; the tag is lost with the metadata, so apply it. */
    private function orientation(string $bytes): int
    {
        // shortcut: JPEG only, read by hand because the exif extension is not installed; phones save camera photos as JPEG.
        $start = str_starts_with($bytes, "\xFF\xD8") ? strpos(substr($bytes, 0, 65536), "Exif\0\0") : false;
        if ($start === false) {
            return 1;
        }
        $tiff = substr($bytes, $start + 6, 65536);
        [$short, $long] = str_starts_with($tiff, 'II') ? ['v', 'V'] : ['n', 'N'];
        $read = fn (string $format, int $offset, int $size): int => strlen($tiff) >= $offset + $size ? (int) (unpack($format, $tiff, $offset)[1] ?? 0) : 0;
        $directory = $read($long, 4, 4);
        for ($i = 0, $count = $read($short, $directory, 2); $i < $count; $i++) {
            $entry = $directory + 2 + $i * 12;
            if ($read($short, $entry, 2) === 0x0112) {
                return $read($short, $entry + 8, 2);
            }
        }

        return 1;
    }
}
