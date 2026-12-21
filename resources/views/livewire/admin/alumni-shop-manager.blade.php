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

    @if($rejectingId)
        <form wire:submit="reject" class="{{ $card }} space-y-4">
            <div>
                <label for="reject-reason" class="{{ $label }}">Alasan penolakan</label>
                <textarea id="reject-reason" wire:model="reason" rows="3" class="{{ $input }}"></textarea>
                @error('reason')<p class="{{ $error }}">{{ $message }}</p>@enderror
            </div>
            <div class="flex gap-2">
                <button type="submit" wire:loading.attr="disabled" class="{{ $primary }}">Tolak konter</button>
                <button type="button" wire:click="cancelReject" class="{{ $secondary }}">Batal</button>
            </div>
        </form>
    @endif

    <div class="{{ $card }} space-y-4">
        <div class="flex flex-wrap gap-2">
            @foreach(\App\Livewire\Admin\AlumniShopManager::TABS as $key => $name)
                <button type="button" wire:click="showTab('{{ $key }}')" @if($tab === $key) aria-current="page" @endif class="{{ $tab === $key ? $primary : $secondary }}">{{ $name }}</button>
            @endforeach
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="{{ $head }}"><th class="py-3 pr-4 font-semibold">Konter</th><th class="py-3 pr-4 font-semibold">Pemilik</th><th class="py-3 pr-4 font-semibold">WhatsApp</th><th class="py-3 pr-4 font-semibold">Tampil publik</th><th class="py-3 font-semibold text-right">Aksi</th></tr></thead>
                <tbody>
                    @forelse($shops as $shop)
                        <tr wire:key="shop-{{ $shop->id }}" class="border-b border-slate-100 dark:border-zinc-800 align-top">
                            <td class="py-3 pr-4">
                                <div class="font-semibold">{{ $shop->shop_name }}</div>
                                <div class="{{ $muted }}">{{ $shop->address }}{{ $shop->city_name ? ', '.$shop->city_name : '' }}</div>
                                @if($shop->specialties)<div class="{{ $muted }}">{{ implode(', ', $shop->specialties) }}</div>@endif
                            </td>
                            <td class="py-3 pr-4">
                                <div>{{ $shop->user?->name ?? '-' }}</div>
                                <div class="{{ $muted }}">{{ $shop->user?->email }}</div>
                            </td>
                            <td class="py-3 pr-4">{{ $shop->whatsapp_number ?: '-' }}</td>
                            <td class="py-3 pr-4">{{ $shop->is_public_opt_in ? 'Diizinkan' : 'Tidak diizinkan' }}</td>
                            <td class="py-3 text-right whitespace-nowrap">
                                @if($tab !== 'approved')
                                    <button type="button" wire:click="approve({{ $shop->id }})" class="{{ $link }}">Setujui</button>
                                @endif
                                @if($tab !== 'rejected')
                                    <button type="button" wire:click="startReject({{ $shop->id }})" class="ml-2 text-red-600 font-semibold hover:underline">Tolak</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-10 text-center text-slate-500">Tidak ada konter di tab ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $shops->links() }}
    </div>
</div>
