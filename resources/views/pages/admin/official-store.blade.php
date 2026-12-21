<x-layouts::admin
    :title="__('Toko Resmi')"
    :breadcrumb="[['label' => 'Admin', 'url' => route('dashboard')], ['label' => 'Toko Resmi']]"
    pageIcon="fa-bag-shopping"
    pageTitle="Toko Resmi VBAT"
    pageDescription="Produk resmi VBAT yang tampil di aplikasi."
>
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        <livewire:admin.official-store-manager />
    </div>
</x-layouts::admin>
