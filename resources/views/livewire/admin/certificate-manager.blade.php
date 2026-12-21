@php
    $card = 'bg-white dark:bg-zinc-900 rounded-[12px] border border-slate-200/80 dark:border-zinc-800 shadow-sm p-6';
    $input = 'rounded-lg border border-slate-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-sm focus:outline-none focus:border-[#1a68f0]';
    $secondary = 'inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-slate-300 dark:border-zinc-700 text-sm font-semibold hover:bg-slate-50 dark:hover:bg-zinc-800';
    $head = 'text-left text-[11px] uppercase tracking-wider text-slate-500 dark:text-zinc-400 border-b border-slate-200 dark:border-zinc-800';
@endphp
<div class="space-y-6 text-[#212121] dark:text-zinc-100">
    <div class="{{ $card }} space-y-4">
        <div class="flex flex-wrap gap-3">
            <input type="search" wire:model.live.debounce.300ms="search" aria-label="Cari sertifikat" placeholder="Cari nomor sertifikat atau nama..." class="{{ $input }} flex-1 min-w-[220px]">
            <select wire:model.live="status" aria-label="Saring status" class="{{ $input }}">
                <option value="all">Semua status</option>
                <option value="valid">Berlaku</option>
                <option value="revoked">Dicabut</option>
            </select>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="{{ $head }}"><th class="py-3 pr-4 font-semibold">Nomor</th><th class="py-3 pr-4 font-semibold">Pemegang</th><th class="py-3 pr-4 font-semibold">Status</th><th class="py-3 pr-4 font-semibold">Terbit</th><th class="py-3 font-semibold text-right">Aksi</th></tr></thead>
                <tbody>
                    @forelse($certificates as $cert)
                        <tr wire:key="certificate-{{ $cert->id }}" class="border-b border-slate-100 dark:border-zinc-800">
                            <td class="py-3 pr-4 font-mono">{{ $cert->certificate_number }}</td>
                            <td class="py-3 pr-4">{{ $cert->user?->name ?? '-' }}</td>
                            <td class="py-3 pr-4"><span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-bold {{ $cert->status === 'revoked' ? 'bg-red-50 text-red-700' : 'bg-emerald-50 text-emerald-700' }}">{{ $cert->status === 'revoked' ? 'Dicabut' : 'Berlaku' }}</span></td>
                            <td class="py-3 pr-4 whitespace-nowrap">{{ $cert->issued_at?->translatedFormat('d M Y') ?? '-' }}</td>
                            <td class="py-3 text-right whitespace-nowrap">
                                <a href="{{ route('public.verify.certificate', $cert->certificate_number) }}" target="_blank" rel="noopener" class="text-[#1a68f0] font-semibold hover:underline">Verifikasi</a>
                                @if($cert->status !== 'revoked')
                                    <span class="text-slate-300 mx-1">·</span>
                                    <button type="button" wire:click="openRevokeModal({{ $cert->id }})" class="text-red-600 font-semibold hover:underline">Cabut</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-10 text-center text-slate-500">Tidak ada data.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $certificates->links() }}
    </div>

    @if($selectedCertificate)
        <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50">
            <form wire:submit="revokeCertificate" role="dialog" aria-modal="true" class="{{ $card }} w-full max-w-md space-y-4">
                <h3 class="text-base font-bold">Cabut Sertifikat</h3>
                <p class="text-sm text-slate-500 dark:text-zinc-400">Nomor: {{ $selectedCertificate->certificate_number }}. Pencabutan tidak dapat dibatalkan.</p>
                <label class="block text-sm"><span class="block font-semibold mb-1">Alasan pencabutan</span><textarea wire:model="revokeReason" rows="3" class="{{ $input }} w-full"></textarea></label>
                @error('revokeReason') <p role="alert" class="text-xs text-red-600">{{ $message }}</p> @enderror
                <div class="flex gap-2">
                    <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white text-sm font-semibold">Cabut</button>
                    <button type="button" wire:click="closeRevokeModal" class="{{ $secondary }}">Batal</button>
                </div>
            </form>
        </div>
    @endif
</div>
