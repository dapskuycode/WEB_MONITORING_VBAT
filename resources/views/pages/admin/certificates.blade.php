<x-layouts::admin
    :title="__('Sertifikat')"
    :breadcrumb="[['label' => 'Admin', 'url' => route('dashboard')], ['label' => 'Sertifikat']]"
    pageIcon="fa-certificate"
    pageTitle="Sertifikat Kelulusan"
    pageDescription="Cari, verifikasi, dan cabut sertifikat."
>
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        <livewire:admin.certificate-manager />
    </div>
</x-layouts::admin>
