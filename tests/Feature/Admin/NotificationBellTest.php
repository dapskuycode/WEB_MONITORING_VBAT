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

    public function test_mark_all_as_read_works(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $mine = AdminNotification::factory()->create(['is_read' => false, 'recipient_admin_id' => null]);
        $other = AdminNotification::factory()->create(['is_read' => false, 'recipient_admin_id' => User::factory()->create(['role' => 'super_admin'])->id]);

        Livewire::actingAs($admin)->test('admin.notification-center')->call('markAllAsRead')->assertSet('unreadCount', 0);

        $this->assertTrue($mine->refresh()->is_read);
        $this->assertFalse($other->refresh()->is_read);
    }

    public function test_the_links_stored_in_notifications_open_an_existing_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin']));

        $this->get('/admin/products/7')->assertRedirect('/admin/products');
        $this->get('/admin/campaigns/7')->assertRedirect('/admin/campaigns');
        $this->get('/admin/sponsors/7/benefits')->assertRedirect('/admin/sponsors?sponsor_id=7');
    }
}
