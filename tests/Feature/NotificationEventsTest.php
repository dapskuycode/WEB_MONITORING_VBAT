<?php

namespace Tests\Feature;

use App\Livewire\Admin\ContentManager;
use App\Models\AccessRule;
use App\Models\Course;
use App\Models\Entitlement;
use App\Models\InfoContent;
use App\Models\Lesson;
use App\Models\LmsAssignment;
use App\Models\Notification;
use App\Models\PaymentPackage;
use App\Models\PaymentTransaction;
use App\Models\Streak;
use App\Models\User;
use App\Services\FcmAccessToken;
use App\Services\GamificationService;
use App\Services\LmsNotificationService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NotificationEventsTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'SB-Mid-server-test-key';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 10:00:00');
        config(['lms.fcm_project_id' => 'vbat-qa-fixture', 'services.midtrans.server_key' => self::KEY]);
        $this->mock(FcmAccessToken::class, fn ($m) => $m->shouldReceive('get')->andReturn('fixture-access-token'));
        Http::preventStrayRequests();
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'projects/vbat-qa-fixture/messages/ok'])]);
        $this->user = $this->phoneOwner(['name' => 'Budi Santoso']);
    }

    /** @param array<string, mixed> $attributes */
    private function phoneOwner(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        app(LmsNotificationService::class)->registerDeviceToken($user, ['device_id' => "hp-{$user->id}", 'push_token' => "token-of-{$user->id}"]);

        return $user;
    }

    private function pay(): void
    {
        $package = PaymentPackage::firstWhere('code', 'android')
            ?? PaymentPackage::factory()->create(['code' => 'android', 'price' => 800000, 'entitlements' => ['course_type' => 'android']]);
        $order = PaymentTransaction::firstOrCreate(['external_reference' => 'VBAT-1'],
            ['user_id' => $this->user->id, 'payment_package_id' => $package->id, 'amount' => 800000, 'status' => 'pending']);
        $this->postJson('/api/v1/webhooks/midtrans', [
            'order_id' => $order->external_reference, 'status_code' => '200', 'gross_amount' => '800000.00',
            'transaction_status' => 'settlement', 'payment_type' => 'bank_transfer',
            'signature_key' => hash('sha512', $order->external_reference.'200800000.00'.self::KEY),
        ])->assertOk();
    }

    /** @param array<string, mixed> $attributes */
    private function freeRule(array $attributes = [], ?User $alumnus = null): AccessRule
    {
        $rule = AccessRule::create([
            'name' => 'Alumni', 'audience' => 'emails', 'benefit' => 'free', 'period_mode' => 'fixed', 'starts_at' => '2026-12-01 00:00:00',
            'ends_at' => '2027-01-01 23:59:59', 'is_active' => true, 'activated_at' => '2026-12-01 00:00:00', 'offer_renewal' => true, ...$attributes,
        ]);
        $rule->emails()->create(['email' => mb_strtolower(($alumnus ?? $this->user)->email), 'created_at' => now()]);

        return $rule;
    }

    private function grant(string $type, ?string $until, string $status = 'active'): Entitlement
    {
        return Entitlement::create(['user_id' => $this->user->id, 'package_type' => $type, 'status' => $status, 'starts_at' => now()->subYear(), 'expires_at' => $until, 'source' => 'admin']);
    }

    /**
     * Runs the daily command twice every morning.
     *
     * @return array<string, string> moment => title
     */
    private function expiryMessages(string $from, string $to): array
    {
        $sent = [];
        for ($day = now()->parse($from); $day->lessThanOrEqualTo($to); $day = $day->copy()->addDay()) {
            $this->travelTo($day->format('Y-m-d').' 09:00:00');
            $this->artisan('notifications:access-expiry')->assertSuccessful();
            $this->artisan('notifications:access-expiry')->assertSuccessful();
        }
        foreach (Notification::where('recipient_id', $this->user->id)->where('type', 'access_expiring')->orderBy('id')->get() as $message) {
            $this->assertArrayNotHasKey($message->created_at->format('Y-m-d H:i'), $sent);
            $sent[$message->created_at->format('Y-m-d H:i')] = $message->title;
        }

        return $sent;
    }

    public function test_a_settled_payment_is_announced_once_without_private_details(): void
    {
        $this->pay();
        $this->pay();

        $message = $this->actingAs($this->user, 'sanctum')->getJson('/api/v1/user/notifications')->assertOk()->assertJsonCount(1, 'data')->json('data.0');
        $this->assertSame(['payment_settled', '/subscription', 'transaksi'], [$message['type'], $message['deep_link'], $message['category']]);
        $id = PaymentTransaction::sole()->id;
        $this->assertDatabaseHas('lms_notification_dispatches', ['event_key' => "payment:{$id}:settled", 'status' => 'sent', 'channel' => 'in_app_push']);
        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            $this->assertDoesNotMatchRegularExpression('/800|Budi|VBAT-1/', json_encode($request['message']['notification']));
            $this->assertSame(['deep_link', 'event_key'], array_keys($request['message']['data']));

            return true;
        });
    }

    public function test_a_payment_message_reaches_the_inbox_when_its_push_is_switched_off(): void
    {
        $this->user->update(['notification_preferences' => ['transaction' => false]]);
        $this->pay();

        $this->assertSame(1, Notification::where('recipient_id', $this->user->id)->count());
        $this->assertDatabaseHas('lms_notification_dispatches', ['event_type' => 'payment_settled', 'status' => 'sent', 'channel' => 'in_app', 'provider_receipt' => null]);
        Http::assertNothingSent();
    }

    /** @return array<string, array{string, string, string}> */
    public static function events(): array
    {
        return [
            'payment' => ['payment_settled', 'transaction', 'transaksi'],
            'access' => ['access_expiring', 'transaction', 'transaksi'],
            'streak' => ['streak_reminder', 'reminder', 'pengingat_belajar'],
            'assignment reminder' => ['assignment_deadline_reminder', 'reminder', 'pengingat_belajar'],
            'quiz grade' => ['quiz_grade_published', 'reminder', 'pengingat_belajar'],
            'info' => ['info_published', 'forum', 'forum'],
        ];
    }

    #[DataProvider('events')]
    public function test_each_event_follows_its_own_switch_and_always_reaches_the_inbox(string $type, string $preference, string $category): void
    {
        $all = ['reminder' => true, 'transaction' => true, 'forum' => true, 'promo' => true];
        $off = $this->phoneOwner(['notification_preferences' => [...$all, $preference => false]]);
        $on = $this->phoneOwner(['notification_preferences' => [...array_fill_keys(array_keys($all), false), $preference => true]]);
        foreach ([$off, $on, $this->user] as $user) { // the last one never opened the settings
            app(LmsNotificationService::class)->enqueueEvent($user->id, "{$type}:{$user->id}", $type, 'Judul', 'Isi', '/main');
            $this->assertSame($category, Notification::where('recipient_id', $user->id)->sole()->toArray()['category']);
        }

        $sentTo = Http::recorded()->map(fn ($pair) => $pair[0]['message']['token'])->all();
        $this->assertSame(["token-of-{$on->id}", "token-of-{$this->user->id}"], $sentTo);
    }

    public function test_an_alumnus_is_warned_seven_days_and_one_day_before_and_once_after_the_end(): void
    {
        $this->freeRule();

        $this->assertSame([
            '2026-12-25 09:00' => 'Masa akses berakhir 7 hari lagi',
            '2026-12-31 09:00' => 'Masa akses berakhir besok',
            '2027-01-02 09:00' => 'Masa akses telah berakhir',
        ], $this->expiryMessages('2026-12-20', '2027-01-10'));
        $this->assertSame(['access:'.$this->user->id.':20270101:7', 'access:'.$this->user->id.':20270101:1', 'access:'.$this->user->id.':20270101:0'],
            DB::table('lms_notification_dispatches')->orderBy('id')->pluck('event_key')->all());
    }

    public function test_the_end_is_announced_even_when_the_rule_offers_no_renewal_or_was_switched_off_right_after(): void
    {
        $rule = $this->freeRule(['offer_renewal' => false]);
        $this->travelTo('2027-01-02 08:00:00');
        $rule->update(['is_active' => false]);

        $this->assertSame(['2027-01-02 09:00' => 'Masa akses telah berakhir'], $this->expiryMessages('2027-01-02', '2027-01-04'));
    }

    public function test_only_the_last_access_counts(): void
    {
        $this->freeRule();
        $this->grant('bundling', '2027-01-05 23:59:59');
        $this->grant('android', '2027-01-20 12:00:00', 'revoked');

        $this->assertSame(['2026-12-29 09:00', '2027-01-04 09:00', '2027-01-06 09:00'], array_keys($this->expiryMessages('2026-12-20', '2027-01-25')));
    }

    public function test_an_access_that_ends_during_the_day_is_announced_after_it_ended(): void
    {
        $this->grant('android', '2027-01-05 15:30:00');
        $this->travelTo('2027-01-05 15:00:00');
        $this->artisan('notifications:access-expiry');
        $this->assertDatabaseCount('notifications', 0);
        $this->travelTo('2027-01-05 16:00:00');
        $this->artisan('notifications:access-expiry');
        $this->assertSame('Masa akses telah berakhir', Notification::sole()->title);
    }

    public function test_no_expiry_message_without_an_ending_access(): void
    {
        $unconfirmed = User::factory()->unverified()->create();
        $this->freeRule([], $unconfirmed);

        // Bought one class for good while the free alumni access to all classes ends.
        $buyer = User::factory()->create();
        AccessRule::sole()->emails()->create(['email' => mb_strtolower($buyer->email), 'created_at' => now()]);
        Entitlement::create(['user_id' => $buyer->id, 'package_type' => 'android', 'status' => 'active', 'starts_at' => now(), 'expires_at' => null, 'source' => 'purchase']);
        $this->grant('premium', '2027-01-01 23:59:59'); // no class

        $this->expiryMessages('2026-12-20', '2027-01-10');
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_a_renewal_after_the_first_warning_stops_the_next_ones(): void
    {
        $this->freeRule();
        $this->assertCount(1, $this->expiryMessages('2026-12-25', '2026-12-26'));
        $this->grant('bundling', '2028-01-01 23:59:59');
        $this->assertCount(1, $this->expiryMessages('2026-12-27', '2027-01-10'));
    }

    public function test_a_missed_morning_or_evening_is_caught_up_the_same_day(): void
    {
        $due = function (string $command, string $time): bool {
            $this->travelTo("2026-12-25 {$time}:00");
            $event = collect(app(Schedule::class)->events())->sole(fn ($event) => str_contains((string) $event->command, $command));

            return $event->isDue($this->app) && $event->filtersPass($this->app);
        };
        foreach (['notifications:access-expiry' => ['08:00', '09:00'], 'notifications:streak-reminder' => ['18:00', '19:00']] as $command => [$early, $start]) {
            $this->assertFalse($due($command, $early));
            $this->assertTrue($due($command, $start));
            $this->assertTrue($due($command, '20:00'));
            $this->assertTrue($due($command, '23:00'));
        }
    }

    public function test_the_streak_reminder_goes_only_to_people_who_would_lose_their_streak_tonight(): void
    {
        $today = User::factory()->create();
        $broken = User::factory()->create();
        $deleted = User::factory()->create();
        $this->travelTo('2027-01-03 10:00:00');
        GamificationService::recordLearning($broken);
        $this->travelTo('2027-01-04 23:30:00');
        foreach ([$this->user, $today, $deleted] as $user) {
            GamificationService::recordLearning($user);
        }
        $deleted->delete();
        $this->travelTo('2027-01-05 19:00:00');
        GamificationService::recordLearning($today);
        Streak::create(['user_id' => $broken->id, 'type' => 'daily', 'current_streak' => 9, 'last_activity_date' => '2027-01-04']);

        $this->artisan('notifications:streak-reminder')->assertSuccessful();
        $this->artisan('notifications:streak-reminder')->assertSuccessful();

        $message = Notification::sole();
        $this->assertSame([$this->user->id, 'streak_reminder', '/main'], [$message->recipient_id, $message->type, $message->deep_link]);
        $this->assertDatabaseHas('lms_notification_dispatches', ['event_key' => "streak:{$this->user->id}:20270105"]);

        GamificationService::recordLearning($this->user);
        $this->travelTo('2027-01-06 19:00:00');
        $this->artisan('notifications:streak-reminder');
        $this->assertSame(2, Notification::where('recipient_id', $this->user->id)->count());
    }

    public function test_a_technician_receives_the_assignment_reminder(): void
    {
        $this->user->update(['role' => 'technician']);
        $course = Course::factory()->create(['type' => 'android', 'status' => 'published']);
        $lesson = Lesson::factory()->create(['course_id' => $course->id, 'status' => 'published']);
        $this->grant('android', null);
        LmsAssignment::create(['course_id' => $course->id, 'lesson_id' => $lesson->id, 'code' => 'T1', 'title' => 'Tugas', 'instructions' => 'Kerjakan.',
            'status' => 'published', 'is_required' => true, 'max_score' => 100, 'passing_score' => 75, 'weight' => 1, 'published_at' => now(), 'due_at' => now()->addHours(5)]);

        $this->artisan('lms:send-assignment-reminders')->assertSuccessful();

        $this->assertSame('assignment_deadline_reminder', Notification::where('recipient_id', $this->user->id)->sole()->type);
    }

    public function test_an_info_post_is_announced_once_and_only_when_the_admin_ticks_the_box(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $form = fn () => Livewire::actingAs($admin)->test(ContentManager::class);
        $write = fn (string $title) => $form()->call('newInfo')->set('title', $title)->set('category', 'Lowongan')->set('body', 'Dicari teknisi.');

        $write('Tanpa kabar')->call('saveInfo')->assertHasNoErrors();
        $write('Draf')->set('publish_now', false)->set('send_notification', true)->call('saveInfo')->assertHasNoErrors();
        $this->assertDatabaseCount('notifications', 0);

        $write('Lowongan Teknisi')->set('send_notification', true)->call('saveInfo')->assertHasNoErrors()->assertSet('send_notification', false);
        $info = InfoContent::firstWhere('slug', 'lowongan-teknisi');
        $form()->call('editInfo', $info->id)->set('send_notification', true)->call('saveInfo')->assertHasNoErrors();

        // App users only: staff and sponsors are not readers of the info center (review 2, M-e).
        $this->assertDatabaseCount('notifications', User::whereIn('role', ['student', 'technician'])->count());
        $this->assertSame(0, Notification::where('recipient_id', $admin->id)->count());
        $message = Notification::where('recipient_id', $this->user->id)->sole();
        $this->assertSame(['info_published', 'Lowongan Teknisi', '/info/lowongan-teknisi'], [$message->type, $message->title, $message->deep_link]);
        $this->assertDatabaseHas('lms_notification_dispatches', ['event_key' => "info:{$info->id}:{$this->user->id}"]);
    }

    public function test_the_new_links_resolve_and_unknown_ones_do_not(): void
    {
        InfoContent::create(['title' => 'Magang', 'slug' => 'magang-1', 'category' => 'Magang', 'body' => 'Isi.', 'published_at' => now()]);
        InfoContent::create(['title' => 'Draf', 'slug' => 'draf', 'category' => 'Magang', 'body' => 'Isi.']);
        $this->actingAs($this->user, 'sanctum');
        $resolve = fn (string $link) => $this->postJson('/api/v1/lms/notifications/resolve-deep-link', ['deep_link' => $link]);

        foreach (['/subscription', '/main', '/info/magang-1'] as $link) {
            $resolve($link)->assertOk()->assertJsonPath('data.allowed', true)->assertJsonPath('data.deep_link', $link);
        }
        $resolve('/info/draf')->assertNotFound();
        $resolve('/info/tidak-ada')->assertNotFound();
        foreach (['/admin/users', '/info/', '/info/magang-1/x'] as $link) {
            $resolve($link)->assertUnprocessable();
        }
    }

    public function test_two_processes_that_announce_the_same_event_at_once_send_it_once(): void
    {
        $service = app(LmsNotificationService::class);
        $other = false;
        DB::listen(function ($query) use (&$other, $service) {
            if (! $other && str_starts_with($query->sql, 'select * from "lms_notification_dispatches" where "event_key"')) {
                $other = true; // the other process wins between our check and our insert
                $service->enqueueEvent($this->user->id, 'sama', 'streak_reminder', 'Judul', 'Isi', '/main');
            }
        });

        $this->assertTrue($service->enqueueEvent($this->user->id, 'sama', 'streak_reminder', 'Judul', 'Isi', '/main')['idempotent_replay']);
        $this->assertDatabaseCount('notifications', 1);
    }
}
