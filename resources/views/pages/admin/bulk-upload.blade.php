<x-layouts::admin
    :title="__('Manajemen Kelas')"
    :breadcrumb="[['label' => 'Admin', 'url' => route('dashboard')], ['label' => 'Manajemen Kelas', 'url' => route('admin.classes')], ['label' => 'Import Excel']]"
    pageIcon="fa-chalkboard-teacher"
    pageTitle="Manajemen Kelas"
    pageDescription="Impor materi massal dari template Excel atau CSV. Hasil import selalu berstatus Draft."
>
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        @include('pages.admin.partials.class-tabs', ['active' => 'import'])
        <livewire:bulk-upload />
    </div>
</x-layouts::admin>
