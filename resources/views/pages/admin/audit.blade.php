<x-layouts::admin
    :title="__('Log Audit')"
    :breadcrumb="[['label' => 'Admin', 'url' => route('dashboard')], ['label' => 'Log Audit']]"
    pageIcon="fa-clock-rotate-left"
    pageTitle="Log Audit"
    pageDescription="Riwayat perubahan oleh admin dan sistem. Kata sandi, token, dan kunci disembunyikan."
>
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        <livewire:admin.audit-log-viewer />
    </div>
</x-layouts::admin>
