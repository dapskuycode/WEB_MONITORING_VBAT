@php
    $card = 'bg-white dark:bg-zinc-900 rounded-[12px] border border-slate-200/80 dark:border-zinc-800 shadow-sm p-6';
    $input = 'rounded-lg border border-slate-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-sm focus:outline-none focus:border-[#1a68f0]';
    $head = 'text-left text-[11px] uppercase tracking-wider text-slate-500 dark:text-zinc-400 border-b border-slate-200 dark:border-zinc-800';
    $muted = 'text-xs text-slate-500 dark:text-zinc-400';
    $pre = 'mt-1 max-w-md overflow-x-auto rounded-lg bg-slate-50 dark:bg-zinc-800 p-3 text-xs';
@endphp
<div class="space-y-6 text-[#212121] dark:text-zinc-100">
    <div class="{{ $card }} space-y-4">
        <div class="flex flex-wrap gap-3">
            <input type="search" wire:model.live.debounce.300ms="search" aria-label="Cari log audit" placeholder="Cari aksi atau jenis data..." class="{{ $input }} flex-1 min-w-[220px]">
            <select wire:model.live="source" aria-label="Saring sumber" class="{{ $input }}">
                <option value="">Semua sumber</option>
                <option value="admin">Panel admin</option>
                <option value="system">Sistem</option>
            </select>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="{{ $head }}"><th class="py-3 pr-4 font-semibold">Waktu (WIB)</th><th class="py-3 pr-4 font-semibold">Pelaku</th><th class="py-3 pr-4 font-semibold">Aksi</th><th class="py-3 pr-4 font-semibold">Data</th><th class="py-3 font-semibold">Perubahan</th></tr></thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr wire:key="{{ $row['key'] }}" class="border-b border-slate-100 dark:border-zinc-800 align-top">
                            <td class="py-3 pr-4 whitespace-nowrap"><p>{{ $row['time'] }}</p><p class="{{ $muted }}">{{ $row['source'] }}</p></td>
                            <td class="py-3 pr-4"><p class="font-semibold">{{ $row['actor'] }}</p><p class="{{ $muted }}">{{ $row['ip'] }}</p></td>
                            <td class="py-3 pr-4"><p class="font-semibold">{{ $row['action'] }}</p>@if($row['reason'])<p class="{{ $muted }}">{{ $row['reason'] }}</p>@endif</td>
                            <td class="py-3 pr-4 whitespace-nowrap">{{ $row['target'] }}</td>
                            <td class="py-3">
                                @if($row['before'] || $row['after'])
                                    <details wire:ignore.self>
                                        <summary class="cursor-pointer text-[#1a68f0] font-semibold">Lihat</summary>
                                        @if($row['before'])<p class="{{ $muted }} mt-2">Sebelum</p><pre class="{{ $pre }}">{{ $row['before'] }}</pre>@endif
                                        @if($row['after'])<p class="{{ $muted }} mt-2">Sesudah</p><pre class="{{ $pre }}">{{ $row['after'] }}</pre>@endif
                                    </details>
                                @else
                                    <span class="{{ $muted }}">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-10 text-center text-slate-500">Belum ada catatan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $logs->links() }}
    </div>
</div>
