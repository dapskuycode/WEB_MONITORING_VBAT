<?php

namespace Tests\Feature\Admin;

use App\Models\AdminNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NotificationBellTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string}> */
    public static function otherStaff(): array
    {
        return ['sponsor' => ['sponsor', '/sponsor/dashboard'], 'instructor' => ['instructor', '/admin/content']];
    }

    #[DataProvider('otherStaff')]
    public function test_only_a_super_admin_gets_the_admin_notifications(string $role, string $page): void
    {
        AdminNotification::factory()->create(['title' => 'Rahasia admin']);
        $user = User::factory()->create(['role' => $role]);

        $this->actingAs($user)->get($page)->assertOk()
            ->assertDontSee('Rahasia admin')->assertDontSee(route('admin.notifications'));
        Livewire::actingAs($user)->test('admin.notification-center')->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'super_admin']))->get('/dashboard')->assertSee('Rahasia admin');
    }
}
