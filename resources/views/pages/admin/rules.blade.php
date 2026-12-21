<x-layouts::admin
    :title="__('Pengaturan Aplikasi')"
    :breadcrumb="[['label' => 'Admin', 'url' => route('dashboard')], ['label' => 'Pengaturan Aplikasi']]"
    pageIcon="fa-sliders"
    pageTitle="Pengaturan Aplikasi"
    pageDescription="Nomor WhatsApp, versi minimum, pencarian populer, dan sakelar fitur aplikasi."
>
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        <livewire:rule-config-manager />
    </div>
</x-layouts::admin>
