@php
    $card = 'bg-white dark:bg-zinc-900 rounded-[12px] border border-slate-200/80 dark:border-zinc-800 shadow-sm p-6';
    $input = 'w-full rounded-lg border border-slate-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-sm focus:outline-none focus:border-[#1a68f0]';
    $primary = 'inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#1a68f0] hover:bg-blue-700 text-white text-sm font-semibold';
    $secondary = 'inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-slate-300 dark:border-zinc-700 text-sm font-semibold hover:bg-slate-50 dark:hover:bg-zinc-800';
    $head = 'text-left text-[11px] uppercase tracking-wider text-slate-500 dark:text-zinc-400 border-b border-slate-200 dark:border-zinc-800';
@endphp
<div class="space-y-6 text-[#212121] dark:text-zinc-100">
    <div class="{{ $card }} space-y-4">
        <input type="search" wire:model.live.debounce.300ms="search" aria-label="Cari pengguna" placeholder="Cari nama, email, atau nomor KTA..." class="{{ $input }} max-w-md">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="{{ $head }}"><th class="py-3 pr-4 font-semibold">Nama</th><th class="py-3 pr-4 font-semibold">Email</th><th class="py-3 pr-4 font-semibold">Nomor KTA</th><th class="py-3 pr-4 font-semibold">Status</th><th class="py-3 pr-4 font-semibold">Terbit</th><th class="py-3 font-semibold text-right">Aksi</th></tr></thead>
                <tbody>
                    @forelse($users as $user)
                        <tr wire:key="member-{{ $user->id }}" class="border-b border-slate-100 dark:border-zinc-800">
                            <td class="py-3 pr-4 font-semibold">{{ $user->name }}</td>
                            <td class="py-3 pr-4">{{ $user->email }}</td>
                            <td class="py-3 pr-4 whitespace-nowrap">{{ $user->membership?->membership_number ?? '-' }}</td>
                            <td class="py-3 pr-4">
                                @if($user->membership)
                                    <span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-bold {{ $user->membership->status === 'active' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $user->membership->status === 'active' ? 'Aktif' : 'Nonaktif' }}</span>
                                @else
                                    -
                                @endif
                            </td>
                            <td class="py-3 pr-4 whitespace-nowrap">{{ $user->membership?->issued_at?->translatedFormat('d M Y') ?? '-' }}</td>
                            <td class="py-3 text-right whitespace-nowrap">
                                @if(! $user->membership)
                                    <button type="button" wire:click="openIssueModal({{ $user->id }})" class="text-[#1a68f0] font-semibold hover:underline">Terbitkan KTA</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-slate-500">Tidak ada pengguna.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $users->links() }}
    </div>

    @if($selectedUser)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
            <form wire:submit="issueMembership" role="dialog" aria-modal="true" class="{{ $card }} w-full max-w-md space-y-4">
                <h3 class="text-base font-bold">Terbitkan KTA untuk {{ $selectedUser->name }}</h3>
                <label class="block text-sm"><span class="block font-semibold mb-1">Jenis keanggotaan</span>
                    <select wire:model="purchaseType" class="{{ $input }}">
                        @foreach(\App\Livewire\Admin\MembershipManager::PURCHASE_TYPES as $type)<option value="{{ $type }}">{{ $type }}</option>@endforeach
                    </select>
                </label>
                <label class="block text-sm"><span class="block font-semibold mb-1">Alasan</span><textarea wire:model="reason" rows="3" class="{{ $input }}"></textarea></label>
                @error('reason') <p role="alert" class="text-xs text-red-600">{{ $message }}</p> @enderror
                <div class="flex gap-2">
                    <button type="submit" class="{{ $primary }}">Terbitkan</button>
                    <button type="button" wire:click="closeIssueModal" class="{{ $secondary }}">Batal</button>
                </div>
            </form>
        </div>
    @endif
</div>
