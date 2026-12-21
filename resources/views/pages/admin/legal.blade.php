<x-layouts::admin
    :title="__('Teks Legal')"
    :breadcrumb="[['label' => 'Admin', 'url' => route('dashboard')], ['label' => 'Teks Legal']]"
    pageIcon="fa-scale-balanced"
    pageTitle="Teks Legal"
    pageDescription="Syarat, privasi, dan teks tentang yang dibaca aplikasi."
>
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        <livewire:admin.content-manager tab="legal" />
    </div>
</x-layouts::admin>
