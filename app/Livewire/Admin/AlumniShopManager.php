<?php

namespace App\Livewire\Admin;

use App\Models\AlumniShop;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class AlumniShopManager extends Component
{
    use WithPagination;

    public const TABS = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak'];

    public string $tab = 'pending';

    #[Locked]
    public ?int $rejectingId = null;

    public string $reason = '';

    public ?string $flash = null;

    public function boot(): void
    {
        abort_unless((bool) auth()->user()?->isSuperAdmin(), 403);
    }

    public function showTab(string $tab): void
    {
        $this->tab = array_key_exists($tab, self::TABS) ? $tab : 'pending';
        $this->cancelReject();
        $this->resetPage();
    }

    public function approve(int $id): void
    {
        AlumniShop::findOrFail($id)->moderate('approved', auth()->user(), null);
        $this->cancelReject();
        $this->flash = 'Konter disetujui.';
    }

    public function startReject(int $id): void
    {
        $this->cancelReject();
        $this->rejectingId = AlumniShop::findOrFail($id)->id;
    }

    public function cancelReject(): void
    {
        $this->reset(['rejectingId', 'reason']);
        $this->resetValidation();
    }

    public function reject(): void
    {
        $this->validate(
            ['reason' => ['required', 'string', 'max:500']],
            ['reason.required' => 'Alasan penolakan wajib diisi.'],
        );
        AlumniShop::findOrFail($this->rejectingId)->moderate('rejected', auth()->user(), $this->reason);
        $this->cancelReject();
        $this->flash = 'Konter ditolak.';
    }

    public function render(): View
    {
        return view('livewire.admin.alumni-shop-manager', [
            'shops' => AlumniShop::with('user:id,name,email')->where('verification_status', $this->tab)->latest('updated_at')->paginate(20),
        ]);
    }
}
