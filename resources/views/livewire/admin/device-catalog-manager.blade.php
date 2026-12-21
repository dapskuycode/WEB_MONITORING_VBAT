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

    @if($editingBrand)
        <form wire:submit="saveBrand" class="{{ $card }} space-y-4">
            <h2 class="text-base font-bold">{{ $brandId ? 'Ubah brand' : 'Brand baru' }}</h2>
            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label for="brand-name" class="{{ $label }}">Nama brand</label>
                    <input id="brand-name" type="text" wire:model="name" class="{{ $input }}">
                    @error('name')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="brand-slug" class="{{ $label }}">Slug (kosongkan agar dibuat dari nama)</label>
                    <input id="brand-slug" type="text" wire:model="slug" class="{{ $input }}">
                    @error('slug')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="brand-order" class="{{ $label }}">Urutan (kecil tampil lebih dulu)</label>
                    <input id="brand-order" type="number" min="0" wire:model="sort_order" class="{{ $input }}">
                    @error('sort_order')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="brand-logo" class="{{ $label }}">Logo (JPG, PNG, WEBP, maks 2 MB)</label>
                    <input id="brand-logo" type="file" accept=".jpg,.jpeg,.png,.webp" wire:model="logo" class="{{ $input }}">
                    @error('logo')<p class="{{ $error }}">{{ $message }}</p>@enderror
                </div>
                <label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" wire:model="is_popular"> Brand populer</label>
            </div>
            <div class="flex gap-2">
                <button type="submit" wire:loading.attr="disabled" class="{{ $primary }}">Simpan</button>
                <button type="button" wire:click="closeBrand" class="{{ $secondary }}">Batal</button>
            </div>
        </form>
    @endif

    <div class="{{ $card }} space-y-4">
        <div class="flex justify-between items-center">
            <h2 class="text-base font-bold">Brand</h2>
            <button type="button" wire:click="newBrand" class="{{ $primary }}">Tambah brand</button>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="{{ $head }}"><th class="py-3 pr-4 font-semibold">Urutan</th><th class="py-3 pr-4 font-semibold">Brand</th><th class="py-3 pr-4 font-semibold">Populer</th><th class="py-3 pr-4 font-semibold">Model</th><th class="py-3 pr-4 font-semibold">Status</th><th class="py-3 font-semibold text-right">Aksi</th></tr></thead>
                <tbody>
                    @forelse($brands as $brand)
                        <tr wire:key="brand-{{ $brand->id }}" class="border-b border-slate-100 dark:border-zinc-800">
                            <td class="py-3 pr-4">{{ $brand->sort_order }}</td>
                            <td class="py-3 pr-4 font-semibold">
                                <span class="inline-flex items-center gap-2">
                                    @if($brand->logo_url)<img src="{{ $brand->logo_url }}" alt="" class="w-6 h-6 object-contain">@endif
                                    {{ $brand->name }}
                                </span>
                            </td>
                            <td class="py-3 pr-4">{{ $brand->is_popular ? 'Ya' : 'Tidak' }}</td>
                            <td class="py-3 pr-4">{{ $brand->models_count }}</td>
                            <td class="py-3 pr-4">{{ $brand->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                            <td class="py-3 text-right whitespace-nowrap">
                                <button type="button" wire:click="showModels({{ $brand->id }})" class="{{ $link }}">Model</button>
                                <span class="text-slate-300 mx-1">·</span>
                                <button type="button" wire:click="editBrand({{ $brand->id }})" class="{{ $link }}">Ubah</button>
                                <span class="text-slate-300 mx-1">·</span>
                                <button type="button" wire:click="toggleBrand({{ $brand->id }})" class="{{ $link }}">{{ $brand->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                <span class="text-slate-300 mx-1">·</span>
                                <button type="button" wire:click="deleteBrand({{ $brand->id }})" wire:confirm="Hapus brand {{ $brand->name }}?" class="text-red-600 font-semibold hover:underline">Hapus</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-10 text-center text-slate-500">Belum ada brand.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $brands->links() }}
    </div>

    @if($openBrand)
        <div class="{{ $card }} space-y-4">
            <div class="flex flex-wrap justify-between items-center gap-2">
                <h2 class="text-base font-bold">Model {{ $openBrand->name }}</h2>
                <div class="flex gap-2">
                    <button type="button" wire:click="newModel" class="{{ $primary }}">Tambah model</button>
                    <button type="button" wire:click="closeModels" class="{{ $secondary }}">Tutup</button>
                </div>
            </div>

            @if($editingModel)
                <form wire:submit="saveModel" class="space-y-4">
                    <div class="grid md:grid-cols-2 gap-4">
                        <div>
                            <label for="model-series" class="{{ $label }}">Seri</label>
                            <input id="model-series" type="text" wire:model="series_name" class="{{ $input }}">
                            @error('series_name')<p class="{{ $error }}">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label for="model-name" class="{{ $label }}">Nama model</label>
                            <input id="model-name" type="text" wire:model="model_name" class="{{ $input }}">
                            @error('model_name')<p class="{{ $error }}">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-4 text-sm font-semibold">
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="has_course"> Ada kelas</label>
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="has_sparepart"> Ada sparepart</label>
                        <label class="flex items-center gap-2"><input type="checkbox" wire:model="is_latest"> Model terbaru</label>
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" wire:loading.attr="disabled" class="{{ $primary }}">Simpan</button>
                        <button type="button" wire:click="closeModel" class="{{ $secondary }}">Batal</button>
                    </div>
                </form>
            @endif

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead><tr class="{{ $head }}"><th class="py-3 pr-4 font-semibold">Seri</th><th class="py-3 pr-4 font-semibold">Model</th><th class="py-3 pr-4 font-semibold">Tanda</th><th class="py-3 pr-4 font-semibold">Status</th><th class="py-3 font-semibold text-right">Aksi</th></tr></thead>
                    <tbody>
                        @forelse($models as $model)
                            <tr wire:key="model-{{ $model->id }}" class="border-b border-slate-100 dark:border-zinc-800">
                                <td class="py-3 pr-4">{{ $model->series_name }}</td>
                                <td class="py-3 pr-4 font-semibold">{{ $model->model_name }}</td>
                                <td class="py-3 pr-4">{{ implode(', ', array_keys(array_filter(['Kelas' => $model->has_course, 'Sparepart' => $model->has_sparepart, 'Terbaru' => $model->is_latest]))) ?: '-' }}</td>
                                <td class="py-3 pr-4">{{ $model->is_active ? 'Aktif' : 'Nonaktif' }}</td>
                                <td class="py-3 text-right whitespace-nowrap">
                                    <button type="button" wire:click="editModel({{ $model->id }})" class="{{ $link }}">Ubah</button>
                                    <span class="text-slate-300 mx-1">·</span>
                                    <button type="button" wire:click="toggleModel({{ $model->id }})" class="{{ $link }}">{{ $model->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-10 text-center text-slate-500">Belum ada model.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $models->links() }}
        </div>
    @endif
</div>
