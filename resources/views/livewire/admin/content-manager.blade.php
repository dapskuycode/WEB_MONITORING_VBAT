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
        <form wire:submit="saveInfo" class="{{ $card }} space-y-4">
            <h2 class="text-base font-bold">{{ $infoId ? 'Ubah informasi' : 'Informasi baru' }}</h2>
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label for="info-title" class="{{ $label }}">Judul</label>
                    <input id="info-title" type="text" wire:model="title" class="{{ $input }}">
                    @error('title')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="info-category" class="{{ $label }}">Kategori</label>
                    <select id="info-category" wire:model="category" class="{{ $input }}">
                        @foreach($categories as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach
                    </select>
                    @error('category')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div class="md:col-span-2">
                    <label for="info-body" class="{{ $label }}">Isi (teks biasa)</label>
                    <textarea id="info-body" wire:model="body" rows="8" class="{{ $input }}"></textarea>
                    @error('body')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="info-cta" class="{{ $label }}">Label tombol (opsional)</label>
                    <input id="info-cta" type="text" wire:model="cta_label" class="{{ $input }}">
                    @error('cta_label')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="info-url" class="{{ $label }}">Tautan (opsional, https://)</label>
                    <input id="info-url" type="url" wire:model="external_url" class="{{ $input }}">
                    @error('external_url')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="info-wa" class="{{ $label }}">Nomor WhatsApp (opsional)</label>
                    <input id="info-wa" type="text" wire:model="whatsapp_number" placeholder="62812..." class="{{ $input }}">
                    @error('whatsapp_number')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="info-image" class="{{ $label }}">Gambar (opsional, JPG/PNG/WEBP, maks 2 MB)</label>
                    <input id="info-image" type="file" wire:model="image" accept=".jpg,.jpeg,.png,.webp" class="{{ $input }}">
                    <p wire:loading wire:target="image" class="{{ $muted }}">Mengunggah...</p>
                    @error('image')<p class="{{ $error }}">{{ $message }}</p>@enderror
                    @if($image_url)
                        <label class="flex items-center gap-2 text-sm mt-2"><input type="checkbox" wire:model="remove_image"> Hapus gambar yang sekarang</label>
                    @endif
                </div>
            </div>
            <div class="flex flex-wrap gap-4 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" wire:model="is_premium"> Khusus premium</label>
                <label class="flex items-center gap-2"><input type="checkbox" wire:model="is_featured_popup"> Tampilkan sebagai popup</label>
                <label class="flex items-center gap-2"><input type="checkbox" wire:model="publish_now"> Terbitkan (kosongkan untuk draf)</label>
                <label class="flex items-center gap-2"><input type="checkbox" wire:model="send_notification"> Kirim notifikasi (sekali per pengguna, hanya bila terbit)</label>
            </div>
            <div class="flex gap-2">
                <button type="submit" wire:loading.attr="disabled" class="{{ $primary }}">Simpan</button>
                <button type="button" wire:click="closeForm" class="{{ $secondary }}">Batal</button>
            </div>
        </form>
    @endif

    <div class="{{ $card }} space-y-4">
        <div class="flex justify-end">
            <button type="button" wire:click="newInfo" class="{{ $primary }}">Tambah informasi</button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="{{ $head }}"><th class="py-3 pr-4 font-semibold">Judul</th><th class="py-3 pr-4 font-semibold">Kategori</th><th class="py-3 pr-4 font-semibold">Akses</th><th class="py-3 pr-4 font-semibold">Status</th><th class="py-3 font-semibold text-right">Aksi</th></tr></thead>
                <tbody>
                    @forelse($items as $item)
                        <tr wire:key="info-{{ $item->id }}" class="border-b border-slate-100 dark:border-zinc-800">
                            <td class="py-3 pr-4"><p class="font-semibold">{{ $item->title }}</p><p class="{{ $muted }}">{{ $item->slug }}</p></td>
                            <td class="py-3 pr-4">{{ $item->category }}</td>
                            <td class="py-3 pr-4">{{ $item->is_premium ? 'Premium' : 'Umum' }}</td>
                            <td class="py-3 pr-4">{{ $item->published_at ? 'Terbit '.$item->published_at->timezone('Asia/Jakarta')->translatedFormat('d M Y H:i') : 'Draf' }}</td>
                            <td class="py-3 text-right whitespace-nowrap">
                                <button type="button" wire:click="editInfo({{ $item->id }})" class="{{ $link }}">Ubah</button>
                                <span class="text-slate-300 mx-1">·</span>
                                <button type="button" wire:click="deleteInfo({{ $item->id }})" wire:confirm="Hapus informasi ini?" class="text-red-600 font-semibold hover:underline">Hapus</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-10 text-center text-slate-500">Belum ada informasi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $items->links() }}
    </div>
</div>
