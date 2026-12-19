<div class="space-y-6 text-[#212121] dark:text-zinc-100">
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach([['Total kelas', $totals['all']], ['Terbit', $totals['published']], ['Draft', $totals['draft']], ['Arsip', $totals['archived']]] as [$label, $value])
            <div class="bg-white dark:bg-zinc-900 rounded-[12px] border border-slate-200/80 dark:border-zinc-800 shadow-sm p-4">
                <p class="text-2xl font-bold">{{ $value }}</p>
                <p class="text-xs text-slate-500 dark:text-zinc-400">{{ $label }}</p>
            </div>
        @endforeach
    </div>

    <div class="bg-white dark:bg-zinc-900 rounded-[12px] border border-slate-200/80 dark:border-zinc-800 shadow-sm p-6 space-y-5">
        <div class="flex flex-wrap items-center gap-3">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari judul atau kode kelas…" aria-label="Cari kelas" class="w-full sm:w-72 rounded-lg border border-slate-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-sm focus:outline-none focus:border-[#1a68f0]">
            <select wire:model.live="type" aria-label="Filter tipe" class="rounded-lg border border-slate-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-sm">
                <option value="">Semua tipe</option>
                @foreach($typeLabels as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
            </select>
            <select wire:model.live="status" aria-label="Filter status" class="rounded-lg border border-slate-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-sm">
                <option value="">Semua status</option>
                <option value="draft">Draft</option>
                <option value="published">Terbit</option>
                <option value="archived">Arsip</option>
            </select>
            <div class="ml-auto flex gap-2">
                <a href="{{ route('admin.bulk-upload') }}" wire:navigate class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-slate-300 dark:border-zinc-700 text-sm font-semibold hover:bg-slate-50 dark:hover:bg-zinc-800"><i class="fas fa-cloud-upload-alt"></i> Import Excel</a>
                <a href="{{ route('admin.classes.create') }}" wire:navigate class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#1a68f0] hover:bg-blue-700 text-white text-sm font-semibold"><i class="fas fa-plus"></i> Kelas Baru</a>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-[11px] uppercase tracking-wider text-slate-500 dark:text-zinc-400 border-b border-slate-200 dark:border-zinc-800">
                        <th class="py-3 pr-4 font-semibold">Kelas</th><th class="py-3 pr-4 font-semibold">Tipe</th><th class="py-3 pr-4 font-semibold">Status</th><th class="py-3 pr-4 font-semibold">Modul</th><th class="py-3 pr-4 font-semibold">Diubah</th><th class="py-3 font-semibold text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($courses as $course)
                        @php
                            $badge = ['published' => 'bg-emerald-50 text-emerald-700', 'archived' => 'bg-amber-50 text-amber-700'][$course->status] ?? 'bg-slate-100 text-slate-600';
                            $statusLabel = ['published' => 'Terbit', 'archived' => 'Arsip'][$course->status] ?? 'Draft';
                        @endphp
                        <tr wire:key="course-{{ $course->id }}" class="border-b border-slate-100 dark:border-zinc-800">
                            <td class="py-3 pr-4"><p class="font-semibold">{{ $course->title }}</p><p class="text-xs text-slate-500 dark:text-zinc-400">{{ $course->code }}</p></td>
                            <td class="py-3 pr-4">{{ $typeLabels[$course->type] ?? $course->type }}</td>
                            <td class="py-3 pr-4"><span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-bold {{ $badge }}">{{ $statusLabel }}</span></td>
                            <td class="py-3 pr-4">{{ $course->lessons_count }}</td>
                            <td class="py-3 pr-4 text-slate-500 dark:text-zinc-400">{{ $course->updated_at?->diffForHumans() }}</td>
                            <td class="py-3 text-right whitespace-nowrap">
                                <a href="{{ route('admin.classes.show', $course->id) }}" wire:navigate class="text-[#1a68f0] font-semibold hover:underline">Kelola</a>
                                <span class="text-slate-300 mx-1">·</span>
                                <a href="{{ route('admin.content', ['course' => $course->id]) }}" class="text-[#1a68f0] font-semibold hover:underline">Kurikulum</a>
                                <span class="text-slate-300 mx-1">·</span>
                                <a href="{{ route('admin.lms.preview', $course->id) }}" target="_blank" rel="noopener" class="text-[#1a68f0] font-semibold hover:underline">Pratinjau</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-slate-500 dark:text-zinc-400">Belum ada kelas yang cocok. Klik <b>Kelas Baru</b> atau <b>Import Excel</b>.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $courses->links() }}
    </div>
</div>
