<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;

/**
 * Aturan unggah media kampanye (BUG-008): hanya gambar jpeg/png/webp dan video mp4/webm.
 * SVG dan HTML selalu ditolak. Tipe dicek dari isi berkas (MIME server), bukan ekstensi klien.
 */
final class CampaignMediaRules
{
    public const VIDEO_MIMES = ['video/mp4', 'video/webm'];

    public const MESSAGES = [
        'mediaFile.mimes' => 'Format media hanya JPG, PNG, WEBP, MP4, atau WEBM.',
        'mediaFile.mimetypes' => 'Format media hanya JPG, PNG, WEBP, MP4, atau WEBM.',
        'thumbnailFile.image' => 'Thumbnail harus berupa gambar JPG, PNG, atau WEBP.',
        'thumbnailFile.mimes' => 'Thumbnail harus berupa gambar JPG, PNG, atau WEBP.',
        'thumbnailFile.mimetypes' => 'Thumbnail harus berupa gambar JPG, PNG, atau WEBP.',
    ];

    public static function media(bool $required): array
    {
        return [$required ? 'required' : 'nullable', 'file', 'max:20480', 'mimes:jpg,jpeg,png,webp,mp4,webm', 'mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/webm'];
    }

    public static function thumbnail(): array
    {
        return ['nullable', 'image', 'max:5120', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp'];
    }

    public static function isVideo(UploadedFile $file): bool
    {
        return in_array($file->getMimeType(), self::VIDEO_MIMES, true);
    }
}
