<?php

namespace App\Services;

use App\Models\Course;
use App\Models\PaymentPackage;
use App\Models\Quiz;

class ClassReadinessService
{
    /**
     * Checklist sebelum kelas diterbitkan.
     *
     * @return list<array{label: string, ok: bool, required: bool, hint: string}>
     */
    public function checklist(Course $course): array
    {
        $item = fn (string $label, bool $ok, string $hint, bool $required = true) => compact('label', 'ok', 'required', 'hint');

        $lessons = $course->lessons()->where('status', 'published')->with('learningMaterials')->get();
        $materials = $course->lessons()->where('status', '!=', 'archived')->with('learningMaterials')->get()
            ->flatMap(fn ($lesson) => $lesson->learningMaterials)->where('status', '!=', 'archived');
        $empty = $materials->filter(fn ($material) => ! match ($material->material_type) {
            'youtube_video' => (bool) $material->youtube_video_id,
            'pdf_document' => (bool) $material->pdf_upload_id,
            'text_content' => trim($material->content_text ?? '') !== '',
            'external_link' => (bool) $material->external_url,
            default => true,
        });

        $items = [
            $item('Judul dan deskripsi terisi', trim($course->title) !== '' && trim($course->description ?? '') !== '', 'Lengkapi di tab Info.'),
            $item('Ada minimal 1 modul terbit berisi materi terbit', $lessons->contains(fn ($lesson) => $lesson->learningMaterials->contains('status', 'published')), 'Terbitkan modul dan materinya di Editor Kurikulum.'),
            $item('Setiap materi punya konten', $materials->isNotEmpty() && $empty->isEmpty(), $empty->isEmpty() ? 'Belum ada materi.' : 'Kosong: '.$empty->pluck('title')->take(5)->join(', ')),
        ];

        if ($course->type === Course::TYPE_HARDWARE_SOLUTION) {
            $items[] = $item('Kelas prasyarat (Android/iPhone) dipilih', (bool) $course->prerequisite_course_id, 'Pilih di tab Info.');
        }
        if ($course->type !== Course::TYPE_FREE_CLASS) {
            $type = $course->type === Course::TYPE_HARDWARE_SOLUTION ? 'premium' : $course->type;
            $linked = PaymentPackage::where('is_active', true)->get()->contains(fn ($package) => in_array($type, $package->courseTypes(), true));
            // Akses HS bisa juga datang dari aturan atau diberikan admin, jadi paket tidak diwajibkan.
            $items[] = $item('Terhubung ke paket penjualan aktif', $linked, 'Buat paket di Paket & Aturan.', $course->type !== Course::TYPE_HARDWARE_SOLUTION);
        }
        $items[] = $item('Kuis akhir (disarankan)', Quiz::where('target_course_id', $course->id)->where('is_active', true)->exists(), 'Tambahkan dari menu kuis.', false);

        return $items;
    }

    /**
     * @param  list<array{label: string, ok: bool, required: bool, hint: string}>  $checklist
     */
    public function isReady(array $checklist): bool
    {
        return collect($checklist)->every(fn (array $item) => $item['ok'] || ! $item['required']);
    }
}
