<?php

namespace App\Services;

use App\Models\LearningMaterial;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class LmsMaterialCompletionService
{
    public const TYPES = ['text_content', 'external_link'];

    public function __construct(private EntitlementService $access, private LmsProgressService $progress) {}

    public static function sourceHash(LearningMaterial $m): string
    {
        return hash('sha256', $m->material_type.'|'.($m->material_type === 'text_content' ? $m->content_text : $m->external_url));
    }

    /** @return array<string, mixed> */
    public function content(User $user, int $materialId): array
    {
        $material = LearningMaterial::findOrFail($materialId);
        $this->authorize($user, $material);

        return [...$this->data($user, $material), 'content_text' => $material->material_type === 'text_content' ? $material->content_text : null,
            'external_url' => $material->material_type === 'external_link' ? $material->external_url : null];
    }

    /** @return array<string, mixed> */
    public function mark(User $user, int $materialId, string $step, string $sourceHash): array
    {
        return DB::transaction(function () use ($user, $materialId, $step, $sourceHash) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $material = LearningMaterial::lockForUpdate()->findOrFail($materialId);
            $this->authorize($user, $material);
            $hash = self::sourceHash($material);
            abort_unless(hash_equals($hash, $sourceHash), 409, 'Materi sudah diperbarui, muat ulang.');
            $identity = ['user_id' => $user->id, 'material_id' => $material->id, 'source_hash' => $hash];
            $progress = DB::table('lms_reading_progress')->where($identity)->lockForUpdate()->first();
            abort_if($step === 'confirm' && ! $progress?->reached_end_at, 422, 'Baca sampai akhir atau buka tautan sebelum menandai selesai.');
            if (! $progress) {
                DB::table('lms_reading_progress')->insert([...$identity, 'reached_end_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            } elseif ($step === 'confirm' && ! $progress->completed_at) {
                DB::table('lms_reading_progress')->where('id', $progress->id)->update(['completed_at' => now(), 'updated_at' => now()]);
                GamificationService::learned($user->id);
            }

            return $this->data($user, $material);
        });
    }

    private function authorize(User $user, LearningMaterial $material): void
    {
        abort_unless(in_array($material->material_type, self::TYPES, true), 422, 'Materi ini tidak memakai penanda selesai manual.');
        $course = $material->lesson?->course;
        abort_unless($course && $material->status === 'published' && $material->lesson->status === 'published' && $this->access->canAccessCourse($user, $course), 403);
        abort_unless($this->progress->curriculum($user, $course)['units'][$material->id]['unlocked'] ?? false, 403, 'Selesaikan aktivitas wajib sebelumnya terlebih dahulu.');
    }

    /** @return array<string, mixed> */
    private function data(User $user, LearningMaterial $material): array
    {
        $hash = self::sourceHash($material);
        $row = DB::table('lms_reading_progress')->where(['user_id' => $user->id, 'material_id' => $material->id, 'source_hash' => $hash])->first();

        return ['id' => $material->id, 'material_type' => $material->material_type, 'title' => $material->title, 'source_hash' => $hash,
            'progress' => ['reached_end' => $row?->reached_end_at !== null, 'completed' => $row?->completed_at !== null]];
    }
}
