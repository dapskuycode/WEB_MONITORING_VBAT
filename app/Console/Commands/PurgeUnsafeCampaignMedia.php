<?php

namespace App\Console\Commands;

use App\Models\Campaign;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * BUG-008: laporkan (dan dengan --delete hapus) berkas di storage/campaigns yang MIME-nya
 * di luar allowlist media kampanye, lalu tolak kampanye yang merujuknya.
 */
class PurgeUnsafeCampaignMedia extends Command
{
    protected $signature = 'campaigns:purge-unsafe-media {--delete : Hapus berkas dan tolak kampanye terkait (tanpa opsi ini hanya dry-run)}';

    protected $description = 'Laporkan atau hapus media kampanye dengan tipe berkas yang tidak diizinkan';

    private const ALLOWED = ['image/jpeg', 'image/png', 'image/webp', 'video/mp4', 'video/webm'];

    public const REJECTION_REASON = 'Media dihapus: tipe berkas tidak diizinkan.';

    public function handle(): int
    {
        $disk = Storage::disk('public');
        $rows = [];

        foreach ($disk->allFiles('campaigns') as $path) {
            $mime = mime_content_type($disk->path($path)) ?: 'unknown';
            if (in_array($mime, self::ALLOWED, true)) {
                continue;
            }

            $campaignIds = Campaign::where('media_path', $path)->orWhere('thumbnail_path', $path)->pluck('id')->all();
            $rows[] = [$path, $mime, implode(',', $campaignIds) ?: '-'];

            if ($this->option('delete')) {
                $disk->delete($path);
                // Query builder update: tanpa event model, agar tidak memicu notifikasi "diedit sponsor".
                Campaign::whereIn('id', $campaignIds)->update(['status' => 'rejected', 'rejection_reason' => self::REJECTION_REASON]);
            }
        }

        if ($rows === []) {
            $this->info('Tidak ada media kampanye dengan tipe berkas terlarang.');

            return self::SUCCESS;
        }

        $this->table(['Path', 'MIME', 'Campaign ID'], $rows);
        $this->info($this->option('delete')
            ? count($rows).' berkas dihapus; kampanye terkait ditolak.'
            : count($rows).' berkas terlarang ditemukan (dry-run). Jalankan ulang dengan --delete untuk menghapus.');

        return self::SUCCESS;
    }
}
