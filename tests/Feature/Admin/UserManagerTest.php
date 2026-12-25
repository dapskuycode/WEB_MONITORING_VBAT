<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\UserManager;
use App\Models\AdminAuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UserManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_your_own_account_is_refused_with_a_message(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);

        Livewire::actingAs($admin)->test(UserManager::class)->call('delete', $admin->id)
            ->assertDispatched('toast-show', fn (string $event, array $params) => str_contains((string) json_encode($params), 'Super Admin tidak dapat menghapus akunnya sendiri.'));

        $this->assertNotSoftDeleted($admin);
    }

    public function test_the_audit_log_says_that_a_password_was_changed_but_never_shows_it(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $page = Livewire::actingAs(User::factory()->create(['role' => 'super_admin']))->test(UserManager::class);
        $page->call('openEditModal', $student->id)->set('password', 'Rahasia123')->set('password_confirmation', 'Rahasia123')->call('save')->assertHasNoErrors();
        $page->call('openEditModal', $student->id)->set('name', 'Nama Baru')->call('save')->assertHasNoErrors();

        [$password, $name] = AdminAuditLog::where('action', 'user.updated')->orderBy('id')->get()->all();
        $this->assertStringContainsString('kata sandi diganti', $password->reason);
        $this->assertStringNotContainsString('Rahasia123', (string) $password->toJson());
        $this->assertStringNotContainsString('kata sandi', $name->reason);
    }
}
