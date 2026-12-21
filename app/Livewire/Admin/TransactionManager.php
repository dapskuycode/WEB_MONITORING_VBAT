<?php

namespace App\Livewire\Admin;

use App\Exceptions\PaymentAmountMismatchException;
use App\Models\PaymentTransaction;
use App\Models\WebhookLog;
use App\Services\MidtransService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Payment transactions with a manual Midtrans sync. There is deliberately no "mark as paid".
 */
class TransactionManager extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = '';

    public ?string $flash = null;

    #[Locked]
    public ?int $detailId = null;

    public function boot(): void
    {
        abort_unless((bool) auth()->user()?->isSuperAdmin(), 403);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function show(int $id): void
    {
        $this->detailId = PaymentTransaction::findOrFail($id)->id;
    }

    public function closeDetail(): void
    {
        $this->detailId = null;
    }

    public function syncTransaction(int $id): void
    {
        $transaction = PaymentTransaction::findOrFail($id);
        try {
            $status = app(MidtransService::class)->sync($transaction)->status;
            $this->flash = "Status disinkronkan: {$transaction->external_reference} kini {$status}.";
        } catch (PaymentAmountMismatchException) {
            $this->flash = 'Nominal di Midtrans berbeda dengan tagihan. Status tidak diubah.';
        } catch (\RuntimeException $e) {
            report($e);
            $this->flash = 'Gagal menghubungi Midtrans. Status tidak diubah, coba lagi nanti.';
        }
    }

    public function render(): View
    {
        $transactions = PaymentTransaction::with(['user:id,name,email', 'package:id,name'])
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('external_reference', 'like', "%{$this->search}%")
                ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$this->search}%"))))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->latest('id')
            ->paginate(20);

        $detail = $this->detailId ? PaymentTransaction::with(['user:id,name,email', 'package:id,name'])->find($this->detailId) : null;

        return view('livewire.admin.transaction-manager', [
            'transactions' => $transactions,
            'detail' => $detail,
            'logs' => $detail ? WebhookLog::where('external_id', $detail->external_reference)->latest('id')->limit(20)->get() : collect(),
        ]);
    }
}
