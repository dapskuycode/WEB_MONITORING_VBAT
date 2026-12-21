@php
    $card = 'bg-white dark:bg-zinc-900 rounded-[12px] border border-slate-200/80 dark:border-zinc-800 shadow-sm p-6';
    $input = 'rounded-lg border border-slate-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-sm focus:outline-none focus:border-[#1a68f0]';
    $secondary = 'inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-slate-300 dark:border-zinc-700 text-sm font-semibold hover:bg-slate-50 dark:hover:bg-zinc-800';
    $link = 'text-[#1a68f0] font-semibold hover:underline';
    $head = 'text-left text-[11px] uppercase tracking-wider text-slate-500 dark:text-zinc-400 border-b border-slate-200 dark:border-zinc-800';
    $muted = 'text-xs text-slate-500 dark:text-zinc-400';
    $labels = ['pending' => 'Menunggu', 'settlement' => 'Lunas', 'failed' => 'Gagal', 'cancelled' => 'Dibatalkan', 'expired' => 'Kedaluwarsa', 'refund' => 'Dikembalikan'];
@endphp
<div class="space-y-6 text-[#212121] dark:text-zinc-100">
    @if($flash)
        <div role="status" class="rounded-lg border border-slate-200 dark:border-zinc-700 bg-slate-50 dark:bg-zinc-800 px-4 py-3 text-sm font-semibold">{{ $flash }}</div>
    @endif

    @if($detail)
        <div class="{{ $card }} space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-base font-bold">{{ $detail->external_reference }}</h2>
                <button type="button" wire:click="closeDetail" class="{{ $secondary }}">Tutup</button>
            </div>
            <dl class="grid md:grid-cols-2 gap-3 text-sm">
                <div><dt class="{{ $muted }}">Pembeli</dt><dd>{{ $detail->user?->name ?? '-' }} ({{ $detail->user?->email ?? '-' }})</dd></div>
                <div><dt class="{{ $muted }}">Paket</dt><dd>{{ $detail->package?->name ?? '-' }}</dd></div>
                <div><dt class="{{ $muted }}">Metode</dt><dd>{{ $detail->payment_method ?? '-' }}</dd></div>
                <div><dt class="{{ $muted }}">Lunas pada</dt><dd>{{ $detail->settled_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y H:i') ?? '-' }}</dd></div>
            </dl>
            <p class="{{ $muted }}">Hak akses manual diberikan dari halaman kelas, lengkap dengan alasannya.</p>
            @if($detail->status === 'refund')
                <p class="{{ $muted }}">Bila pembeli punya perpanjangan lain setelah transaksi ini, masa aksesnya masih memuat hari dari perpanjangan yang dikembalikan. Kurangi tanggal berakhirnya secara manual di halaman kelas.</p>
            @endif
            <h3 class="text-sm font-bold">Log webhook</h3>
            @forelse($logs as $log)
                <div wire:key="log-{{ $log->id }}" class="border-t border-slate-100 dark:border-zinc-800 pt-3 text-sm space-y-1">
                    <p class="font-semibold">{{ $log->created_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y H:i:s') }} · {{ $log->status }} · tanda tangan {{ $log->signature_valid ? 'sah' : 'tidak sah' }}</p>
                    @if($log->error_message)<p class="text-red-600">{{ $log->error_message }}</p>@endif
                    <pre class="overflow-x-auto rounded-lg bg-slate-50 dark:bg-zinc-800 p-3 text-xs">{{ json_encode(\Illuminate\Support\Arr::except($log->payload ?? [], 'signature_key'), JSON_PRETTY_PRINT) }}</pre>
                </div>
            @empty
                <p class="{{ $muted }}">Belum ada webhook untuk transaksi ini.</p>
            @endforelse
        </div>
    @endif

    <div class="{{ $card }} space-y-4">
        <div class="flex flex-wrap gap-3">
            <input type="search" wire:model.live.debounce.300ms="search" aria-label="Cari transaksi" placeholder="Cari email atau nomor referensi..." class="{{ $input }} flex-1 min-w-[220px]">
            <select wire:model.live="status" aria-label="Saring status" class="{{ $input }}">
                <option value="">Semua status</option>
                @foreach($labels as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="{{ $head }}"><th class="py-3 pr-4 font-semibold">Referensi</th><th class="py-3 pr-4 font-semibold">Pembeli</th><th class="py-3 pr-4 font-semibold">Paket</th><th class="py-3 pr-4 font-semibold">Nominal</th><th class="py-3 pr-4 font-semibold">Status</th><th class="py-3 font-semibold text-right">Aksi</th></tr></thead>
                <tbody>
                    @forelse($transactions as $transaction)
                        <tr wire:key="transaction-{{ $transaction->id }}" class="border-b border-slate-100 dark:border-zinc-800">
                            <td class="py-3 pr-4"><p class="font-semibold">{{ $transaction->external_reference }}</p><p class="{{ $muted }}">{{ $transaction->created_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y H:i') }}</p></td>
                            <td class="py-3 pr-4"><p>{{ $transaction->user?->name ?? '-' }}</p><p class="{{ $muted }}">{{ $transaction->user?->email }}</p></td>
                            <td class="py-3 pr-4">{{ $transaction->package?->name ?? '-' }}</td>
                            <td class="py-3 pr-4 whitespace-nowrap">Rp{{ number_format((float) $transaction->amount, 0, ',', '.') }}</td>
                            <td class="py-3 pr-4"><span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-bold {{ $transaction->status === 'settlement' ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-600' }}">{{ $labels[$transaction->status] ?? $transaction->status }}</span></td>
                            <td class="py-3 text-right whitespace-nowrap">
                                <button type="button" wire:click="show({{ $transaction->id }})" class="{{ $link }}">Detail</button>
                                <span class="text-slate-300 mx-1">·</span>
                                <button type="button" wire:click="syncTransaction({{ $transaction->id }})" wire:loading.attr="disabled" class="{{ $link }}">Sinkronkan</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-slate-500">Tidak ada transaksi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $transactions->links() }}
    </div>
</div>
