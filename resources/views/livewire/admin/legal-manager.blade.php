@php
    $card = 'bg-white dark:bg-zinc-900 rounded-[12px] border border-slate-200/80 dark:border-zinc-800 shadow-sm p-6';
    $input = 'w-full rounded-lg border border-slate-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-sm focus:outline-none focus:border-[#1a68f0]';
    $primary = 'inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#1a68f0] text-white text-sm font-semibold hover:bg-blue-700';
    $secondary = 'inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-slate-300 dark:border-zinc-700 text-sm font-semibold hover:bg-slate-50 dark:hover:bg-zinc-800';
    $link = 'text-[#1a68f0] font-semibold hover:underline';
    $head = 'text-left text-[11px] uppercase tracking-wider text-slate-500 dark:text-zinc-400 border-b border-slate-200 dark:border-zinc-800';
    $muted = 'text-xs text-slate-500 dark:text-zinc-400';
    $label = 'block text-sm font-semibold mb-1';
    $error = 'text-xs text-red-600 mt-1';
@endphp
<div class="space-y-6 text-[#212121] dark:text-zinc-100">
    @if($flash)
        <div role="status" class="rounded-lg border border-slate-200 dark:border-zinc-700 bg-slate-50 dark:bg-zinc-800 px-4 py-3 text-sm font-semibold">{{ $flash }}</div>
    @endif

    @if($legalType)
        <form wire:submit="saveLegal" class="{{ $card }} space-y-4">
            <h2 class="text-base font-bold">Versi baru: {{ $types[$legalType] ?? $legalType }}</h2>
            <div class="max-w-xs">
                <label for="legal-version" class="{{ $label }}">Nomor versi</label>
                <input id="legal-version" type="text" wire:model="legalVersion" placeholder="1.1" class="{{ $input }}">
                @error('legalVersion')<p class="{{ $error }}">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="legal-content" class="{{ $label }}">Isi (teks biasa)</label>
                <textarea id="legal-content" wire:model="legalContent" rows="16" class="{{ $input }}"></textarea>
                @error('legalContent')<p class="{{ $error }}">{{ $message }}</p>@enderror
            </div>
            <div class="flex gap-2">
                <button type="submit" wire:loading.attr="disabled" class="{{ $primary }}">Terbitkan</button>
                <button type="button" wire:click="closeLegal" class="{{ $secondary }}">Batal</button>
            </div>
        </form>
    @endif

    <div class="{{ $card }} space-y-3">
        <h2 class="text-base font-bold">Teks yang tampil sekarang</h2>
        @foreach($types as $type => $name)
            <div wire:key="type-{{ $type }}" class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 dark:border-zinc-800 pt-3 text-sm">
                <div>
                    <p class="font-semibold">{{ $name }}</p>
                    <p class="{{ $muted }}">{{ $current[$type] ? 'Versi '.$current[$type]->version : 'Belum ada teks' }}</p>
                </div>
                <button type="button" wire:click="newLegal('{{ $type }}')" class="{{ $link }}">Buat versi baru</button>
            </div>
        @endforeach
    </div>

    <div class="{{ $card }} space-y-4">
        <h2 class="text-base font-bold">Riwayat versi</h2>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="{{ $head }}"><th class="py-3 pr-4 font-semibold">Jenis</th><th class="py-3 pr-4 font-semibold">Versi</th><th class="py-3 font-semibold">Terbit</th></tr></thead>
                <tbody>
                    @forelse($versions as $version)
                        <tr wire:key="version-{{ $version->id }}" class="border-b border-slate-100 dark:border-zinc-800">
                            <td class="py-3 pr-4">{{ $types[$version->type] ?? $version->type }}</td>
                            <td class="py-3 pr-4">{{ $version->version }}</td>
                            <td class="py-3">{{ $version->published_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y H:i') ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-10 text-center text-slate-500">Belum ada teks.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $versions->links() }}
    </div>
</div>
