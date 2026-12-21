<?php

namespace Tests\Feature;

use App\Livewire\Admin\PushNotificationManager;
use App\Models\AccessRule;
use App\Models\Entitlement;
use App\Models\Notification;
use App\Models\PushNotification;
use App\Models\Sponsor;
use App\Models\User;
use App\Services\BroadcastService;
use App\Services\FcmAccessToken;
use App\Services\LmsNotificationService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BroadcastTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    /** @var array<string, list<int|string>> what FCM answers per token, in order; 200 when nothing is planned */
    private array $answers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-05 08:00:00');
        // The real queue: a failed push is retried by the worker instead of failing the request.
        config(['queue.default' => 'database', 'lms.fcm_project_id' => 'vbat-qa-fixture']);
        $this->mock(FcmAccessToken::class, fn ($m) => $m->shouldReceive('get')->andReturn('fixture-access-token'));
        Http::preventStrayRequests();
        Http::fake(['fcm.googleapis.com/*' => function ($request) {
            $token = substr($request['message']['token'], 6);

            $this->answers[$token] ??= [];

            return match (array_shift($this->answers[$token]) ?? 200) {
                200 => Http::response(['name' => "projects/vbat-qa-fixture/messages/{$token}"]),
                'UNREGISTERED' => Http::response(['error' => ['details' => [['@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError', 'errorCode' => 'UNREGISTERED']]]], 404),
                default => Http::response([], 503),
            };
        }]);
        $this->admin = User::factory()->create(['role' => 'super_admin']);
    }

    /** @param array<string, mixed> $attributes */
    private function phoneOwner(string $token, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        app(LmsNotificationService::class)->registerDeviceToken($user, ['device_id' => "device-{$token}", 'push_token' => "token-{$token}"]);

        return $user;
    }

    private function grant(User $user, string $type, ?string $until = null): void
    {
        Entitlement::create(['user_id' => $user->id, 'package_type' => $type, 'status' => 'active', 'starts_at' => now()->subYear(), 'expires_at' => $until, 'source' => 'admin']);
    }

    private function work(): void
    {
        // The same queues, in the same order, as the scheduled worker.
        $this->artisan('queue:work', ['--queue' => implode(',', LmsNotificationService::QUEUES), '--stop-when-empty' => true, '--tries' => 3, '--sleep' => 0, '--memory' => 2048])->run();
    }

    /** @param array<string, mixed> $attributes */
    private function broadcast(array $attributes = []): PushNotification
    {
        return PushNotification::create([...['title' => 'Judul', 'message' => 'Isi', 'target_audience' => 'all', 'status' => 'pending', 'kind' => 'announcement'], ...$attributes]);
    }

    private function send(PushNotification $broadcast): PushNotification
    {
        app(BroadcastService::class)->dispatch($broadcast);
        $this->work();

        return $broadcast->fresh();
    }

    private function panel(): Testable
    {
        return Livewire::actingAs($this->admin)->test(PushNotificationManager::class);
    }

    /** @return list<int> */
    private function inboxOwners(): array
    {
        return Notification::orderBy('recipient_id')->pluck('recipient_id')->all();
    }

    /** @return list<string> */
    private function pushedTokens(): array
    {
        return Http::recorded()->map(fn ($pair) => substr($pair[0]['message']['token'], 6))->sort()->values()->all();
    }

    public function test_a_targeted_broadcast_reaches_exactly_the_people_with_that_access(): void
    {
        $android = $this->phoneOwner('android-owner');
        $this->grant($android, 'android');
        $bundling = $this->phoneOwner('bundling-owner');
        $this->grant($bundling, 'bundling', '2027-02-01 00:00:00');
        $free = $this->phoneOwner('alumni-free');
        AccessRule::create(['name' => 'Alumni', 'audience' => 'emails', 'benefit' => 'free', 'period_mode' => 'fixed', 'course_types' => ['android'], 'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(), 'is_active' => true, 'activated_at' => now()])->emails()->create(['email' => mb_strtolower($free->email), 'created_at' => now()]);
        $this->grant($this->phoneOwner('iphone-owner'), 'iphone');
        $this->grant($this->phoneOwner('android-ended'), 'android', '2027-01-04 00:00:00');
        $this->phoneOwner('no-access');

        $sent = $this->send($this->broadcast(['target_audience' => 'android', 'deep_link' => '/shop']));

        $this->assertSame([$android->id, $bundling->id, $free->id], $this->inboxOwners());
        $this->assertSame(['alumni-free', 'android-owner', 'bundling-owner'], $this->pushedTokens());
        $this->assertSame(['sent', 3, 0], [$sent->status, $sent->success_count, $sent->failure_count]);
        $this->actingAs($android, 'sanctum')->getJson('/api/v1/user/notifications')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Judul')->assertJsonPath('data.0.body', 'Isi')->assertJsonPath('data.0.deep_link', '/shop')
            ->assertJsonPath('data.0.type', 'broadcast_announcement')->assertJsonPath('data.0.data.broadcast_id', $sent->id);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(0, 'data');
    }

    /** @return array<string, array{string, list<string>}> */
    public static function audiences(): array
    {
        return [
            'iphone' => ['iphone', ['iphone']],
            'premium is anyone with a running class or premium' => ['premium', ['iphone', 'premium']],
            'student' => ['student', ['iphone', 'premium', 'student']],
            'sponsor' => ['sponsor', ['sponsor']],
        ];
    }

    /** @param list<string> $expected */
    #[DataProvider('audiences')]
    public function test_each_other_audience(string $audience, array $expected): void
    {
        $people = [];
        foreach (['iphone', 'premium'] as $type) {
            $people[$type] = User::factory()->create();
            $this->grant($people[$type], $type);
        }
        $people['student'] = User::factory()->create();
        $people['sponsor'] = User::factory()->create(['role' => 'sponsor']);

        $this->send($this->broadcast(['target_audience' => $audience]));

        $this->assertSame(array_map(fn ($name) => $people[$name]->id, $expected), $this->inboxOwners());
    }

    public function test_a_promo_is_pushed_only_to_people_who_want_promos_but_everyone_finds_it_in_the_inbox(): void
    {
        $this->phoneOwner('wants-promo', ['notification_preferences' => ['promo' => true, 'forum' => false]]);
        $this->phoneOwner('no-promo', ['notification_preferences' => ['promo' => false]]);
        $this->phoneOwner('never-chose');
        $sponsor = Sponsor::factory()->create();

        $promo = $this->send($this->broadcast(['kind' => 'promo']));
        $this->assertSame(['wants-promo'], $this->pushedTokens());
        $this->assertSame([1, 0], [$promo->success_count, $promo->failure_count]);
        $this->assertDatabaseCount('notifications', User::count());
        $this->assertSame('promo', Notification::first()->category);

        // A sponsor message is a promo, whatever the row says.
        $this->send($this->broadcast(['sponsor_id' => $sponsor->id, 'kind' => 'announcement']));
        $this->assertSame(['wants-promo', 'wants-promo'], $this->pushedTokens());

        $this->send($this->broadcast(['kind' => 'announcement']));
        $this->assertSame(['never-chose', 'no-promo', 'wants-promo', 'wants-promo'], $this->pushedTokens());
    }

    public function test_the_counts_are_what_fcm_answered_and_a_retry_skips_devices_that_already_have_it(): void
    {
        $this->phoneOwner('good');
        $this->phoneOwner('uninstalled');
        $this->phoneOwner('flaky');
        $this->answers = ['uninstalled' => ['UNREGISTERED'], 'flaky' => [503, 503]];

        $broadcast = $this->send($this->broadcast());
        $this->assertSame([1, 2], [$broadcast->success_count, $broadcast->failure_count]);
        $this->assertDatabaseHas('lms_device_push_tokens', ['push_token' => 'token-uninstalled', 'status' => 'invalid']);

        foreach ([[1, 2], [2, 1]] as $expected) { // the worker's own retries
            $this->travel(10)->minutes();
            $this->work();
            $this->assertSame($expected, array_values($broadcast->fresh()->only(['success_count', 'failure_count'])));
        }

        // The same jobs once more: nothing new is sent, counted or written.
        app(BroadcastService::class)->deliver($broadcast, User::pluck('id')->all());
        foreach (DB::table('lms_notification_dispatches')->pluck('id') as $id) {
            app(LmsNotificationService::class)->processDispatch($id);
        }
        $this->work();
        $this->assertSame(['flaky', 'flaky', 'flaky', 'good', 'uninstalled'], $this->pushedTokens());
        $this->assertSame([2, 1], array_values($broadcast->fresh()->only(['success_count', 'failure_count'])));
        $this->assertDatabaseCount('notifications', User::count());
    }

    public function test_a_broadcast_is_split_into_groups_and_sent_once_when_two_admins_click(): void
    {
        User::factory()->count(200)->create();
        $first = $this->broadcast();
        $second = $first->fresh();
        app(BroadcastService::class)->dispatch($first);
        app(BroadcastService::class)->dispatch($second);

        $this->assertSame(2, DB::table('jobs')->count()); // 201 people
        $this->assertSame(['sent', 'sent'], [$first->status, $second->status]);

        // Deleted by the admin before the worker started: nothing goes out.
        $first->delete();
        $this->work();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_a_scheduled_broadcast_goes_out_once_and_not_before_its_time(): void
    {
        $this->phoneOwner('phone');
        $this->panel()->set('title', 'Terjadwal')->set('message', 'Isi')->set('sendType', 'scheduled')
            ->call('send')->assertHasErrors('scheduled_at')
            ->set('scheduled_at', '2027-01-04T10:00')->call('send')->assertHasErrors('scheduled_at')
            ->set('scheduled_at', '2027-01-05T10:00')->call('send')->assertHasNoErrors();
        $missed = $this->broadcast(['status' => 'scheduled', 'scheduled_at' => '2026-12-24 10:00:00']);
        $run = function (string $time) {
            $this->travelTo("2027-01-05 {$time}:00");
            $this->artisan('notifications:send-scheduled')->assertSuccessful();
            $this->work();
        };

        $run('09:59');
        $this->assertDatabaseCount('notifications', 0);
        $this->assertNull(PushNotification::firstWhere('title', 'Terjadwal')->success_count);
        $run('10:03');
        $run('10:04');

        $this->assertSame(['phone'], $this->pushedTokens());
        $this->assertDatabaseCount('notifications', User::count());
        $this->assertSame('scheduled', $missed->fresh()->status); // too old to still make sense
        $this->panel()->set('activeTab', 'history')->assertSee('Terlewat')->assertSee('Terkirim');
        $this->assertSame('* * * * *', collect(app(Schedule::class)->events())->sole(fn ($event) => str_contains((string) $event->command, 'notifications:send-scheduled'))->expression);
    }

    public function test_a_sponsor_message_waits_for_the_admin_and_cannot_change_after_it_was_sent(): void
    {
        $this->phoneOwner('phone', ['notification_preferences' => ['promo' => true]]);
        $owner = User::factory()->create(['role' => 'sponsor']);
        Sponsor::factory()->create(['user_id' => $owner->id]);
        $portal = fn () => Livewire::actingAs($owner)->test('sponsor.sponsor-notifications');
        $portal()->set('title', 'Diskon')->set('message', 'Isi')->set('deep_link', 'https://toko.test')->call('submit')->assertHasNoErrors();
        $submission = PushNotification::sole();

        $this->work();
        $this->assertSame(['pending', null, 'promo'], [$submission->status, $submission->sent_at, $submission->kind]);
        $this->getJson('/api/v1/notifications')->assertJsonCount(0, 'data');
        $this->assertDatabaseCount('notifications', 0);

        $this->panel()->call('approve', $submission->id, $submission->fresh()->updated_at->toIso8601String());
        $this->work();
        $this->assertSame('sent', $submission->fresh()->status);
        $this->assertSame(['phone'], $this->pushedTokens());
        $this->assertDatabaseCount('notifications', User::count());

        $portal()->call('editNotification', $submission->id)->assertNotFound();
        $portal()->set('editingId', $submission->id)->set('title', 'Lain')->set('message', 'Lain')->call('submit')->assertNotFound();
        $this->assertSame('Diskon', $submission->fresh()->title);
    }

    public function test_an_approved_sponsor_message_keeps_its_schedule_and_a_decided_one_stays_decided(): void
    {
        $planned = $this->broadcast(['scheduled_at' => '2027-01-06 10:00:00']);
        $rejected = $this->broadcast(['status' => 'rejected']);
        $this->panel()->call('approve', $planned->id, $planned->fresh()->updated_at->toIso8601String());
        $this->work();
        $this->assertSame('scheduled', $planned->fresh()->status);
        $this->assertDatabaseCount('notifications', 0);

        $this->panel()->call('approve', $rejected->id)->assertNotFound();
        $this->panel()->call('reject', $planned->id)->assertNotFound();
        $this->assertSame(['scheduled', 'rejected'], [$planned->fresh()->status, $rejected->fresh()->status]);
    }

    public function test_the_public_list_and_the_personal_inbox_never_show_the_same_broadcast_to_one_person(): void
    {
        $member = User::factory()->create();
        $old = $this->broadcast(['title' => 'Lama', 'status' => 'sent', 'sent_at' => now()->subMonth()]); // from before the inbox entries existed
        $new = $this->send($this->broadcast(['title' => 'Baru']));
        $this->broadcast(['title' => 'Belum disetujui', 'sent_at' => now()]);
        $this->travel(1)->hours();
        $newcomer = User::factory()->create();

        $titles = function (?User $user) {
            $this->app['auth']->forgetGuards();
            $headers = $user ? ['Authorization' => 'Bearer '.$user->createToken('hp')->plainTextToken] : [];

            return $this->getJson('/api/v1/notifications', $headers)->assertOk()->json('data.*.title');
        };
        $this->assertSame(['Baru', 'Lama'], $titles(null));
        $this->assertSame(['Lama'], $titles($member));
        $this->assertSame(['Baru', 'Lama'], $titles($newcomer));
        $member->forceFill(['created_at' => null])->save(); // an account from an old import
        $this->assertSame(['Lama'], $titles($member));
        $this->assertSame([$member->id], Notification::where('recipient_id', $member->id)->pluck('recipient_id')->all());
        $this->assertSame(0, Notification::where('recipient_id', $newcomer->id)->count());
        $this->assertNull($old->fresh()->success_count);
        $this->assertSame(0, $new->success_count);
    }

    public function test_the_admin_form_sends_directly_with_the_chosen_kind_and_a_long_title(): void
    {
        $sponsor = Sponsor::factory()->create();
        $title = str_repeat('J', 255);
        $this->panel()->assertDontSee('Jenis pesan')->call('openCreateModal')->assertSee('Jenis pesan')
            ->set('title', $title)->set('message', 'Isi')->set('kind', 'promo')->call('send')->assertHasNoErrors();
        $this->panel()->set('title', 'Pemeliharaan')->set('message', 'Isi')->call('send')->assertHasNoErrors();
        $this->panel()->set('title', 'Mitra')->set('message', 'Isi')->set('sponsor_id', $sponsor->id)->call('send')->assertHasNoErrors();
        $this->panel()->set('title', 'Salah')->set('message', 'Isi')->set('kind', 'lain')->call('send')->assertHasErrors('kind');
        $this->work();

        $this->assertSame(['promo', 'announcement', 'promo'], PushNotification::orderBy('id')->pluck('kind')->all());
        $this->assertSame(['broadcast_promo', 'broadcast_announcement', 'broadcast_promo'], Notification::where('recipient_id', $this->admin->id)->orderBy('id')->pluck('type')->all());
        $this->assertSame($title, Notification::orderBy('id')->first()->title);
    }

    public function test_the_admin_api_broadcast_reaches_people_too(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $this->actingAs($this->admin)->postJson('/api/v1/admin/push-broadcast', ['title' => 'Kabar', 'body' => 'Isi', 'target_role' => 'student',
            'deep_link_type' => 'product', 'deep_link_id' => 42])->assertCreated()->assertJsonPath('data.status', 'sent');
        $this->postJson('/api/v1/admin/push-broadcast', ['title' => 'Kabar', 'body' => 'Isi', 'kind' => 'lain'])->assertJsonValidationErrors('kind');
        $this->work();

        $this->assertSame([$student->id], $this->inboxOwners());
        $this->assertSame('product:42', Notification::sole()->deep_link);
    }

    public function test_invented_counts_of_old_broadcasts_are_removed_and_shown_as_not_recorded(): void
    {
        $migration = require database_path('migrations/2026_12_23_100000_add_delivery_status_to_push_notifications.php');
        $migration->down();
        DB::table('push_notifications')->insert([
            ['title' => 'Lama', 'message' => 'Isi', 'status' => 'sent', 'sent_at' => now(), 'success_count' => 137, 'failure_count' => 2],
            ['title' => 'Menunggu', 'message' => 'Isi', 'status' => 'pending', 'sent_at' => now(), 'success_count' => 0, 'failure_count' => 0],
        ]);
        $migration->up();

        [$old, $pending] = PushNotification::orderBy('id')->get();
        $this->assertSame([null, null], [$old->success_count, $old->failure_count]);
        $this->assertNotNull($old->sent_at);
        $this->assertNull($pending->sent_at);
        $this->panel()->set('activeTab', 'history')->assertSee('tidak tercatat')->assertDontSee('137');
    }
}
