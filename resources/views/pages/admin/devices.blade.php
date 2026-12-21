<x-layouts::admin
    :title="__('Brand HP')"
    :breadcrumb="[['label' => 'Admin', 'url' => route('dashboard')], ['label' => 'Brand HP']]"
    pageIcon="fa-mobile-screen"
    pageTitle="Brand HP"
    pageDescription="Brand dan model yang tampil di aplikasi."
>
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        <livewire:admin.device-catalog-manager />
    </div>
</x-layouts::admin>
