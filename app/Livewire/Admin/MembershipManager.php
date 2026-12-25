<?php

namespace App\Livewire\Admin;

use App\Models\AdminAuditLog;
use App\Models\Membership;
use App\Models\User;
use App\Services\MembershipService;
use App\Services\ToastService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class MembershipManager extends Component
{
    use WithPagination;

    public const PURCHASE_TYPES = ['Android', 'iPhone', 'Bundling'];

    public string $search = '';

    #[Locked]
    public ?int $selectedUserId = null;

    public string $purchaseType = 'Android';

    public string $reason = '';

    public function boot(): void
    {
        abort_unless((bool) auth()->user()?->isSuperAdmin(), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function openIssueModal(int $userId): void
    {
        $this->reset('purchaseType', 'reason');
        $this->resetValidation();
        $this->selectedUserId = User::findOrFail($userId)->id;
    }

    public function closeIssueModal(): void
    {
        $this->selectedUserId = null;
    }

    public function issueMembership(): void
    {
        if (! $this->selectedUserId) {
            return;
        }
        $this->validate([
            'purchaseType' => 'required|in:'.implode(',', self::PURCHASE_TYPES),
            'reason' => 'required|string|min:5|max:2000',
        ], attributes: ['reason' => 'alasan']);

        DB::transaction(function () {
            $user = User::whereKey($this->selectedUserId)->lockForUpdate()->firstOrFail();
            $before = $user->membership?->only(['membership_number', 'status', 'purchase_type', 'expires_at']);
            $membership = MembershipService::createFromPurchase($user, ['purchase_type' => $this->purchaseType]);

            AdminAuditLog::create([
                'action' => 'membership.granted_manual',
                'actor_type' => User::class,
                'actor_id' => auth()->id(),
                'target_type' => Membership::class,
                'target_id' => $membership->id,
                'before_state' => $before,
                'after_state' => $membership->only(['membership_number', 'status', 'purchase_type', 'expires_at']),
                'reason' => $this->reason,
                'ip_address' => request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 255),
            ]);
        });

        $this->selectedUserId = null;
        ToastService::success($this, 'KTA Berhasil Diterbitkan', 'Kartu Tanda Anggota telah berhasil diterbitkan.');
    }

    public function render(): View
    {
        $users = User::query()
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', "%{$this->search}%")
                ->orWhere('email', 'like', "%{$this->search}%")
                ->orWhereHas('membership', fn ($q) => $q->where('membership_number', 'like', "%{$this->search}%"))))
            ->with('membership')
            ->paginate(20);

        return view('livewire.admin.membership-manager', [
            'users' => $users,
            'selectedUser' => $this->selectedUserId ? User::find($this->selectedUserId) : null,
        ]);
    }
}
