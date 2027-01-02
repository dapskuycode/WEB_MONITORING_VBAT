<?php

namespace App\Livewire\Admin;

use App\Models\AdminAuditLog;
use App\Models\User;
use App\Services\ToastService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;
use Livewire\WithPagination;

class UserManager extends Component
{
    use WithPagination;

    public $search = '';

    public $roleFilter = '';

    public $showModal = false;

    public $selectedUserId = null;

    public $name = '';

    public $email = '';

    public $role = 'student';

    public $phone = '';

    public $password = '';

    public $password_confirmation = '';

    protected $queryString = ['search', 'roleFilter'];

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'roleFilter'], true)) {
            $this->resetPage();
        }
    }

    public function openCreateModal(): void
    {
        $this->resetValidation();
        $this->reset(['selectedUserId', 'name', 'email', 'phone', 'password', 'password_confirmation']);
        $this->role = 'student';
        $this->showModal = true;
    }

    public function openEditModal($id): void
    {
        $this->resetValidation();
        $user = User::findOrFail($id);
        $this->selectedUserId = $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->role = $user->role;
        $this->phone = $user->phone ?? '';
        $this->password = '';
        $this->password_confirmation = '';
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetValidation();
        $this->reset(['selectedUserId', 'name', 'email', 'role', 'phone', 'password', 'password_confirmation']);
        $this->role = 'student';
    }

    public function save(): void
    {
        $actor = Auth::user();
        abort_unless($actor && $actor->isSuperAdmin(), 403);

        $isCreate = $this->selectedUserId === null;

        $rules = [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => [
                'required',
                'email:rfc',
                'max:255',
                $isCreate
                    ? Rule::unique('users', 'email')
                    : Rule::unique('users', 'email')->ignore($this->selectedUserId),
            ],
            'role' => ['required', Rule::in(User::ROLES)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'password' => $isCreate
                ? ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()]
                : ['nullable', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
        ];

        $this->validate($rules);

        if ($isCreate) {
            $user = new User;
            $user->name = $this->name;
            $user->email = strtolower(trim($this->email));
            $user->role = $this->role;
            $user->phone = $this->phone !== '' ? $this->phone : null;
            $user->password = Hash::make($this->password);
            $user->save();

            AdminAuditLog::create([
                'action' => 'user.created',
                'actor_type' => User::class,
                'actor_id' => $actor->id,
                'target_type' => User::class,
                'target_id' => $user->id,
                'before_state' => null,
                'after_state' => $user->only(['name', 'email', 'role', 'phone']),
                'reason' => 'Created by super_admin via Web Admin',
            ]);

            ToastService::created($this, 'User');
        } else {
            $user = User::whereKey($this->selectedUserId)->firstOrFail();

            if ($user->id === $actor->id && $this->role !== 'super_admin') {
                $this->addError('role', 'Super Admin tidak dapat menurunkan role akunnya sendiri.');

                return;
            }

            $before = $user->only(['name', 'email', 'role', 'phone']);
            $roleChanged = $user->role !== $this->role;

            $user->name = $this->name;
            $user->email = strtolower(trim($this->email));
            $user->role = $this->role;
            $user->phone = $this->phone !== '' ? $this->phone : null;
            if ($this->password !== '') {
                $user->password = Hash::make($this->password);
            }
            $user->save();

            if ($this->password !== '') {
                $user->signOutEverywhere($user->is($actor) ? session()->getId() : null);
            } elseif ($roleChanged) {
                $user->tokens()->delete();
                $user->revokeOfflineLicenses();
            }

            AdminAuditLog::create([
                'action' => 'user.updated',
                'actor_type' => User::class,
                'actor_id' => $actor->id,
                'target_type' => User::class,
                'target_id' => $user->id,
                'before_state' => $before,
                'after_state' => $user->only(['name', 'email', 'role', 'phone']),
                'reason' => 'Updated by super_admin via Web Admin'.($this->password !== '' ? '; kata sandi diganti' : ''),
            ]);

            ToastService::updated($this, 'User');
        }

        $this->closeModal();
    }

    public function delete($id): void
    {
        $actor = Auth::user();
        abort_unless($actor && $actor->isSuperAdmin(), 403);

        $user = User::findOrFail($id);
        if ($user->id === $actor->id) {
            ToastService::error($this, 'Akun tidak dihapus', 'Super Admin tidak dapat menghapus akunnya sendiri.');

            return;
        }

        $before = $user->only(['name', 'email', 'role']);
        $user->tokens()->delete();

        AdminAuditLog::create([
            'action' => 'user.deleted',
            'actor_type' => User::class,
            'actor_id' => $actor->id,
            'target_type' => User::class,
            'target_id' => $user->id,
            'before_state' => $before,
            'after_state' => null,
            'reason' => 'Deleted by super_admin via Web Admin',
        ]);

        $user->delete();
        ToastService::deleted($this, 'User');
    }

    public function render()
    {
        $users = User::query()
            ->when($this->search, fn ($q) => $q->where(function ($q) {
                $q->where('name', 'like', "%{$this->search}%")
                    ->orWhere('email', 'like', "%{$this->search}%");
            }))
            ->when($this->roleFilter, fn ($q) => $q->where('role', $this->roleFilter))
            ->latest()
            ->paginate(10);

        return view('livewire.admin.user-manager', ['users' => $users]);
    }
}
