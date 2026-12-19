<x-layouts::admin
    :title="__('Manajemen Kelas')"
    :breadcrumb="[['label' => 'Admin', 'url' => route('dashboard')], ['label' => 'Manajemen Kelas', 'url' => route('admin.classes')], ['label' => 'Detail Kelas']]"
    pageIcon="fa-chalkboard-teacher"
    pageTitle="Manajemen Kelas"
    pageDescription="Info, peserta, dan publikasi kelas."
>
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        @include('pages.admin.partials.class-tabs', ['active' => 'list'])
        <livewire:class-detail :course-id="$course ?? null" />
    </div>
</x-layouts::admin>
