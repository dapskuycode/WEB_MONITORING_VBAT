<?php

use App\Concerns\PasswordValidationRules;
use App\Livewire\Actions\Logout;
use App\Services\AccountDeletionService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\Attributes\Layout;

new #[Layout('layouts.admin')] class extends Component {
    use PasswordValidationRules;

    public string $password = '';

    /**
     * Delete the currently authenticated user.
     */
    public function deleteUser(Logout $logout, AccountDeletionService $deletion): void
    {
        $this->validate([
            'password' => $this->currentPasswordRules(),
        ]);

        if ($deletion->isLastSuperAdmin(Auth::user())) {
            $this->addError('password', 'Tidak dapat menghapus satu-satunya akun Super Admin yang aktif.');

            return;
        }

        $deletion->deleteOwnAccount(tap(Auth::user(), $logout(...)));

        $this->redirect('/', navigate: true);
    }
}; ?>

<flux:modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable class="max-w-lg">
    @if(auth()->user()?->password === null)
        {{-- Signed in with Google only: there is no password to confirm with here. --}}
        <div class="space-y-6">
            <flux:heading size="lg">Hapus akun dari aplikasi</flux:heading>
            <flux:subheading>Akun ini masuk dengan Google dan belum punya kata sandi, jadi akun ini dihapus dari aplikasi VBAT Ponsel: buka Profil, lalu Hapus akun.</flux:subheading>
            <div class="flex justify-end">
                <flux:modal.close>
                    <flux:button variant="filled">Tutup</flux:button>
                </flux:modal.close>
            </div>
        </div>
    @else
    <form method="POST" wire:submit="deleteUser" class="space-y-6">
        <div>
            <flux:heading size="lg">Apakah Anda yakin ingin menghapus akun Anda?</flux:heading>

            <flux:subheading>
                Data pribadi akun dihapus secara permanen: nama, email, nomor HP, alamat, foto, sesi masuk, dan perangkat terdaftar. Catatan transaksi, sertifikat, KTA, dan daftar alumni milik admin tetap disimpan. Masukkan kata sandi Anda untuk mengonfirmasi.
            </flux:subheading>
        </div>

        <flux:input wire:model="password" label="Kata Sandi" type="password" viewable />

        <div class="flex justify-end space-x-2 rtl:space-x-reverse">
            <flux:modal.close>
                <flux:button variant="filled">Batal</flux:button>
            </flux:modal.close>

            <flux:button variant="danger" type="submit" data-test="confirm-delete-user-button">
                Hapus akun
            </flux:button>
        </div>
    </form>
    @endif
</flux:modal>
