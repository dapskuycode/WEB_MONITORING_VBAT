{{-- BUG-007: super admin memilih sponsor secara eksplisit; akun sponsor tanpa profil hanya melihat pemberitahuan. --}}
@if (auth()->user()?->isSuperAdmin())
    <div class="p-4 rounded-xl bg-white dark:bg-zinc-900 border border-slate-200/80 dark:border-zinc-800 flex flex-col sm:flex-row sm:items-center gap-3">
        <label for="sponsor-picker" class="text-xs font-bold text-[#212121] dark:text-white">Pilih sponsor untuk dikelola</label>
        <select id="sponsor-picker" wire:model.live="sponsorId" class="text-sm rounded-lg border border-slate-200 dark:border-zinc-700 dark:bg-zinc-800 px-3 py-2 sm:min-w-64">
            <option value="">-- Pilih sponsor --</option>
            @foreach (\App\Models\Sponsor::orderBy('name')->get(['id', 'name']) as $option)
                <option value="{{ $option->id }}">{{ $option->name }}</option>
            @endforeach
        </select>
    </div>
@elseif (! $sponsor)
    <div role="alert" class="p-4 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-amber-900 dark:text-amber-200 text-sm flex items-center gap-2.5">
        <i class="fas fa-triangle-exclamation"></i>
        <span class="font-medium">Profil sponsor Anda belum lengkap. Hubungi admin VBAT.</span>
    </div>
@endif
