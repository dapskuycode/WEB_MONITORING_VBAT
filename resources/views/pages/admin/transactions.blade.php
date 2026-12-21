<x-layouts::admin
    :title="__('Transaksi')"
    :breadcrumb="[['label' => 'Admin', 'url' => route('dashboard')], ['label' => 'Transaksi']]"
    pageIcon="fa-receipt"
    pageTitle="Transaksi Pembayaran"
    pageDescription="Pantau pembayaran dan sinkronkan statusnya dengan Midtrans."
>
    <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
        <livewire:admin.transaction-manager />
    </div>
</x-layouts::admin>
