<x-layouts::admin
    :title="__('FAQ Bantuan')"
    :breadcrumb="[['label' => 'Admin', 'url' => route('dashboard')], ['label' => 'FAQ Bantuan']]"
    pageIcon="fa-circle-question"
    pageTitle="FAQ Bantuan"
    pageDescription="Pertanyaan yang tampil di Pusat Bantuan aplikasi."
>
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        <livewire:admin.faq-manager />
    </div>
</x-layouts::admin>
