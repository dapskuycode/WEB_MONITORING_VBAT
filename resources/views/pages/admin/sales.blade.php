<x-layouts::admin
    :title="__('Paket & Aturan')"
    :breadcrumb="[['label' => 'Admin', 'url' => route('dashboard')], ['label' => 'Manajemen Kelas', 'url' => route('admin.classes')], ['label' => 'Paket & Aturan']]"
    pageIcon="fa-chalkboard-teacher"
    pageTitle="Manajemen Kelas"
    pageDescription="Atur paket penjualan, harga, dan aturan akses."
>
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        @include('pages.admin.partials.class-tabs', ['active' => 'sales'])
        <livewire:sales-manager />
    </div>
</x-layouts::admin>
