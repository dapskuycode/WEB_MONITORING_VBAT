@php
    $card = 'bg-white dark:bg-zinc-900 rounded-[12px] border border-slate-200/80 dark:border-zinc-800 shadow-sm p-6';
    $input = 'w-full rounded-lg border border-slate-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-sm focus:outline-none focus:border-[#1a68f0]';
    $primary = 'inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#1a68f0] text-white text-sm font-semibold hover:bg-blue-700';
    $secondary = 'inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-slate-300 dark:border-zinc-700 text-sm font-semibold hover:bg-slate-50 dark:hover:bg-zinc-800';
    $link = 'text-[#1a68f0] font-semibold hover:underline';
    $head = 'text-left text-[11px] uppercase tracking-wider text-slate-500 dark:text-zinc-400 border-b border-slate-200 dark:border-zinc-800';
    $muted = 'text-xs text-slate-500 dark:text-zinc-400';
@endphp
<div class="space-y-6 text-[#212121] dark:text-zinc-100">
    @if($flash)
        <div role="status" class="rounded-lg border border-slate-200 dark:border-zinc-700 bg-slate-50 dark:bg-zinc-800 px-4 py-3 text-sm font-semibold">{{ $flash }}</div>
    @endif

    @if($editingKey)
        @php($type = $rows[$editingKey]['type'])
        <form wire:submit="save" class="{{ $card }} space-y-4">
            <h2 class="text-base font-bold">{{ $rows[$editingKey]['label'] }}</h2>
            <div>
                <label for="rule-value" class="block text-sm font-semibold mb-1">Nilai</label>
                @if($type === 'boolean')
                    <select id="rule-value" wire:model="value" class="{{ $input }}">
                        <option value="">Bawaan server</option>
                        <option value="true">Aktif</option>
                        <option value="false">Mati</option>
                    </select>
                @elseif($type === 'list')
                    <textarea id="rule-value" wire:model="value" rows="8" class="{{ $input }}"></textarea>
                    <p class="{{ $muted }} mt-1">Satu kata kunci per baris.</p>
                @else
                    <input id="rule-value" type="text" wire:model="value" class="{{ $input }}">
                @endif
                @error('value')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                <p class="{{ $muted }} mt-1">Kosongkan untuk kembali ke bawaan server.</p>
            </div>
            <div class="flex gap-2">
                <button type="submit" wire:loading.attr="disabled" class="{{ $primary }}">Simpan</button>
                <button type="button" wire:click="closeForm" class="{{ $secondary }}">Batal</button>
            </div>
        </form>
    @endif

    <div class="{{ $card }}">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="{{ $head }}"><th class="py-3 pr-4 font-semibold">Pengaturan</th><th class="py-3 pr-4 font-semibold">Berlaku sekarang</th><th class="py-3 pr-4 font-semibold">Sumber</th><th class="py-3 font-semibold text-right">Aksi</th></tr></thead>
                <tbody>
                    @foreach($rows as $key => $row)
                        <tr wire:key="rule-{{ $key }}" class="border-b border-slate-100 dark:border-zinc-800">
                            <td class="py-3 pr-4"><p class="font-semibold">{{ $row['label'] }}</p><p class="{{ $muted }}">{{ $key }}</p></td>
                            <td class="py-3 pr-4">{{ $row['current'] }}</td>
                            <td class="py-3 pr-4">{{ $row['custom'] ? 'Diatur admin' : 'Bawaan server' }}</td>
                            <td class="py-3 text-right"><button type="button" wire:click="edit('{{ $key }}')" class="{{ $link }}">Ubah</button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
