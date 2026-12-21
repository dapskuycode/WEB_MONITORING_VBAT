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

    @if($editing)
        <form wire:submit="saveFaq" class="{{ $card }} space-y-4">
            <h2 class="text-base font-bold">{{ $faqId ? 'Ubah FAQ' : 'FAQ baru' }}</h2>
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label for="faq-category" class="{{ $label }}">Kategori</label>
                    <input id="faq-category" type="text" wire:model="category" class="{{ $input }}">
                    @error('category')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="faq-order" class="{{ $label }}">Urutan (kecil tampil lebih dulu)</label>
                    <input id="faq-order" type="number" min="0" wire:model="sort_order" class="{{ $input }}">
                    @error('sort_order')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div class="md:col-span-2">
                    <label for="faq-question" class="{{ $label }}">Pertanyaan</label>
                    <input id="faq-question" type="text" wire:model="question" class="{{ $input }}">
                    @error('question')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div class="md:col-span-2">
                    <label for="faq-answer" class="{{ $label }}">Jawaban</label>
                    <textarea id="faq-answer" wire:model="answer" rows="5" class="{{ $input }}"></textarea>
                    @error('answer')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="flex gap-2">
                <button type="submit" wire:loading.attr="disabled" class="{{ $primary }}">Simpan</button>
                <button type="button" wire:click="closeForm" class="{{ $secondary }}">Batal</button>
            </div>
        </form>
    @endif

    <div class="{{ $card }} space-y-4">
        <div class="flex justify-end">
            <button type="button" wire:click="newFaq" class="{{ $primary }}">Tambah FAQ</button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="{{ $head }}"><th class="py-3 pr-4 font-semibold">Urutan</th><th class="py-3 pr-4 font-semibold">Pertanyaan</th><th class="py-3 pr-4 font-semibold">Kategori</th><th class="py-3 pr-4 font-semibold">Status</th><th class="py-3 font-semibold text-right">Aksi</th></tr></thead>
                <tbody>
                    @forelse($faqs as $faq)
                        <tr wire:key="faq-{{ $faq->id }}" class="border-b border-slate-100 dark:border-zinc-800">
                            <td class="py-3 pr-4">{{ $faq->sort_order }}</td>
                            <td class="py-3 pr-4 font-semibold">{{ $faq->question }}</td>
                            <td class="py-3 pr-4">{{ $faq->category }}</td>
                            <td class="py-3 pr-4">{{ $faq->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                            <td class="py-3 text-right whitespace-nowrap">
                                <button type="button" wire:click="editFaq({{ $faq->id }})" class="{{ $link }}">Ubah</button>
                                <span class="text-slate-300 mx-1">·</span>
                                <button type="button" wire:click="toggleFaq({{ $faq->id }})" class="{{ $link }}">{{ $faq->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-10 text-center text-slate-500">Belum ada FAQ.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $faqs->links() }}
    </div>
</div>
