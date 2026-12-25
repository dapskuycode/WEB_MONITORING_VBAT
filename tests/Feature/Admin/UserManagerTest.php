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
}
