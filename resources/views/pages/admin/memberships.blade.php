<x-layouts::admin
    :title="__('KTA Anggota')"
    :breadcrumb="[['label' => 'Admin', 'url' => route('dashboard')], ['label' => 'KTA Anggota']]"
    pageIcon="fa-id-card"
    pageTitle="Kartu Tanda Anggota"
    pageDescription="Lihat dan terbitkan KTA anggota."
>
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        <livewire:admin.membership-manager />
    </div>
</x-layouts::admin>
