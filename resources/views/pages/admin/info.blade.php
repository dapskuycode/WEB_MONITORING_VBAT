<x-layouts::admin
    :title="__('Pusat Informasi')"
    :breadcrumb="[['label' => 'Admin', 'url' => route('dashboard')], ['label' => 'Pusat Informasi']]"
    pageIcon="fa-circle-info"
    pageTitle="Pusat Informasi"
    pageDescription="Tulis pengumuman, lowongan, dan info lain yang tampil di aplikasi."
>
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        <livewire:admin.content-manager />
    </div>
</x-layouts::admin>
