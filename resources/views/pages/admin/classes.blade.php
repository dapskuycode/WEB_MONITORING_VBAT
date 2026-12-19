<x-layouts::admin
    :title="__('Manajemen Kelas')"
    :breadcrumb="[['label' => 'Admin', 'url' => route('dashboard')], ['label' => 'Manajemen Kelas']]"
    pageIcon="fa-chalkboard-teacher"
    pageTitle="Manajemen Kelas"
    pageDescription="Buat, susun, impor, dan terbitkan kelas belajar mandiri dalam satu tempat."
>
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        @include('pages.admin.partials.class-tabs', ['active' => 'list'])
        <livewire:class-manager />
    </div>
</x-layouts::admin>
