@php
    $card = 'bg-white dark:bg-zinc-900 rounded-[12px] border border-slate-200/80 dark:border-zinc-800 shadow-sm p-6';
    $input = 'w-full rounded-lg border border-slate-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 px-3 py-2 text-sm focus:outline-none focus:border-[#1a68f0]';
    $primary = 'inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-[#1a68f0] text-white text-sm font-semibold hover:bg-blue-700';
    $secondary = 'inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-slate-300 dark:border-zinc-700 text-sm font-semibold hover:bg-slate-50 dark:hover:bg-zinc-800';
    $link = 'text-[#1a68f0] font-semibold hover:underline';
    $head = 'text-left text-[11px] uppercase tracking-wider text-slate-500 dark:text-zinc-400 border-b border-slate-200 dark:border-zinc-800';
    $label = 'block text-sm font-semibold mb-1';
    $error = 'text-xs text-red-600 mt-1';
@endphp
<div class="space-y-6 text-[#212121] dark:text-zinc-100">
    @if($flash)
        <div role="status" class="rounded-lg border border-slate-200 dark:border-zinc-700 bg-slate-50 dark:bg-zinc-800 px-4 py-3 text-sm font-semibold">{{ $flash }}</div>
    @endif

    @if($editing)
        <form wire:submit="save" class="{{ $card }} space-y-4">
            <h2 class="text-base font-bold">{{ $productId ? 'Ubah produk' : 'Produk baru' }}</h2>
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label for="store-name" class="{{ $label }}">Nama produk</label>
                    <input id="store-name" type="text" wire:model="name" class="{{ $input }}">
                    @error('name')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="store-category" class="{{ $label }}">Kategori</label>
                    <select id="store-category" wire:model="category" class="{{ $input }}">
                        @foreach(\App\Livewire\Admin\OfficialStoreManager::CATEGORIES as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                    @error('category')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="store-price" class="{{ $label }}">Harga (Rp)</label>
                    <input id="store-price" type="number" min="0" wire:model="price" class="{{ $input }}">
                    @error('price')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="store-badge" class="{{ $label }}">Label pada kartu</label>
                    <input id="store-badge" type="text" wire:model="badge" class="{{ $input }}">
                    @error('badge')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div class="md:col-span-2">
                    <label for="store-url" class="{{ $label }}">Link Shopee atau Tokopedia</label>
                    <input id="store-url" type="url" wire:model="marketplace_url" placeholder="https://shopee.co.id/..." class="{{ $input }}">
                    @error('marketplace_url')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div class="md:col-span-2">
                    <label for="store-description" class="{{ $label }}">Deskripsi</label>
                    <textarea id="store-description" wire:model="description" rows="4" class="{{ $input }}"></textarea>
                    @error('description')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="store-image" class="{{ $label }}">Gambar (JPG, PNG, WEBP, maks 2 MB)</label>
                    <input id="store-image" type="file" accept=".jpg,.jpeg,.png,.webp" wire:model="image" class="{{ $input }}">
                    @error('image')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="store-order" class="{{ $label }}">Urutan (kecil tampil lebih dulu)</label>
                    <input id="store-order" type="number" min="0" wire:model="sort_order" class="{{ $input }}">
                    @error('sort_order')<p class="{{ $error }}">{{ $message }}</p>@enderror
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
            <button type="button" wire:click="newProduct" class="{{ $primary }}">Tambah produk</button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="{{ $head }}"><th class="py-3 pr-4 font-semibold">Urutan</th><th class="py-3 pr-4 font-semibold">Produk</th><th class="py-3 pr-4 font-semibold">Kategori</th><th class="py-3 pr-4 font-semibold">Harga</th><th class="py-3 pr-4 font-semibold">Status</th><th class="py-3 font-semibold text-right">Aksi</th></tr></thead>
                <tbody>
                    @forelse($products as $product)
                        <tr wire:key="store-{{ $product->id }}" class="border-b border-slate-100 dark:border-zinc-800">
                            <td class="py-3 pr-4">{{ $product->sort_order }}</td>
                            <td class="py-3 pr-4 font-semibold">
                                <span class="inline-flex items-center gap-2">
                                    @if($product->image_url)<img src="{{ $product->image_url }}" alt="" class="w-8 h-8 rounded object-cover">@endif
                                    {{ $product->name }}
                                </span>
                            </td>
                            <td class="py-3 pr-4">{{ $product->category }}</td>
                            <td class="py-3 pr-4">Rp{{ number_format((float) $product->price, 0, ',', '.') }}</td>
                            <td class="py-3 pr-4">{{ $product->is_active ? 'Tampil' : 'Disembunyikan' }}</td>
                            <td class="py-3 text-right whitespace-nowrap">
                                <button type="button" wire:click="edit({{ $product->id }})" class="{{ $link }}">Ubah</button>
                                <span class="text-slate-300 mx-1">·</span>
                                <button type="button" wire:click="toggle({{ $product->id }})" class="{{ $link }}">{{ $product->is_active ? 'Sembunyikan' : 'Tampilkan' }}</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-slate-500">Belum ada produk.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $products->links() }}
    </div>
</div>
