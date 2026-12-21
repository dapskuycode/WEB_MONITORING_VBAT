<x-layouts::admin
    :title="__('Konter Alumni')"
    :breadcrumb="[['label' => 'Admin', 'url' => route('dashboard')], ['label' => 'Konter Alumni']]"
    pageIcon="fa-store"
    pageTitle="Konter Alumni"
    pageDescription="Moderasi konter alumni sebelum tampil di direktori aplikasi."
>
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        <livewire:admin.alumni-shop-manager />
    </div>
</x-layouts::admin>
