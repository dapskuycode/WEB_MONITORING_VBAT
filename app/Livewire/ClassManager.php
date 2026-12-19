<?php

namespace App\Livewire;

use App\Models\Course;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Daftar kelas untuk menu "Manajemen Kelas": satu pintu untuk melihat status,
 * isi, dan peserta semua kelas. Penyusunan kurikulum tetap lewat ContentCms.
 */
class ClassManager extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url]
    public string $type = '';

    #[Url]
    public string $status = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'type', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        abort_unless(auth()->user()?->isSuperAdmin() || auth()->user()?->isInstructor(), 403);

        $courses = Course::query()
            ->withCount('lessons')
            ->when($this->search !== '', function ($q) {
                $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $this->search).'%';
                $q->where(fn ($w) => $w->where('title', 'like', $term)->orWhere('code', 'like', $term));
            })
            ->when(in_array($this->type, Course::TYPES, true), fn ($q) => $q->where('type', $this->type))
            ->when(in_array($this->status, ['draft', 'published', 'archived'], true), fn ($q) => $q->where('status', $this->status))
            ->latest('updated_at')
            ->paginate(10);

        return view('livewire.class-manager', [
            'courses' => $courses,
            'totals' => [
                'all' => Course::count(),
                'published' => Course::where('status', 'published')->count(),
                'draft' => Course::where('status', 'draft')->count(),
                'archived' => Course::where('status', 'archived')->count(),
            ],
            'typeLabels' => [
                Course::TYPE_ANDROID => 'Android',
                Course::TYPE_IPHONE => 'iPhone',
                Course::TYPE_FREE_CLASS => 'Free Class',
                Course::TYPE_HARDWARE_SOLUTION => 'Hardware Solution',
            ],
        ]);
    }
}
