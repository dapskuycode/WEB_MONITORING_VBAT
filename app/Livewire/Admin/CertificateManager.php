<?php

namespace App\Livewire\Admin;

use App\Models\Certificate;
use App\Services\LmsCredentialService;
use App\Services\ToastService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Certificates are only issued by course completion; admins can look them up and revoke them.
 */
class CertificateManager extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = 'all';

    #[Locked]
    public ?int $revokeId = null;

    public string $revokeReason = '';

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

    public function openRevokeModal(int $certificateId): void
    {
        $this->reset('revokeReason');
        $this->resetValidation();
        $this->revokeId = Certificate::findOrFail($certificateId)->id;
    }

    public function closeRevokeModal(): void
    {
        $this->revokeId = null;
    }

    public function revokeCertificate(LmsCredentialService $credentials): void
    {
        if (! $this->revokeId) {
            return;
        }
        // Same rule and same service as the API (LmsOutcomeController@revoke).
        $this->validate(['revokeReason' => 'required|string|min:5|max:2000'], attributes: ['revokeReason' => 'alasan']);
        $credentials->revoke(auth()->user(), $this->revokeId, $this->revokeReason);

        $this->revokeId = null;
        ToastService::success($this, 'Sertifikat Dicabut', 'Sertifikat tidak lagi berlaku.');
    }

    public function render(): View
    {
        $certificates = Certificate::query()
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q->where('certificate_number', 'like', "%{$this->search}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$this->search}%"))))
            ->when($this->status !== 'all', fn ($q) => $q->where('status', $this->status))
            ->with('user')
            ->latest()
            ->paginate(20);

        return view('livewire.admin.certificate-manager', [
            'certificates' => $certificates,
            'selectedCertificate' => $this->revokeId ? Certificate::find($this->revokeId) : null,
        ]);
    }
}
