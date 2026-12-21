<?php

namespace Tests\Feature;

use App\Jobs\DispatchLmsNotificationJob;
use App\Jobs\NotifyUsersJob;
use App\Jobs\SendBroadcastJob;
use App\Livewire\Admin\ContentManager;
use App\Livewire\Admin\PushNotificationManager;
use App\Livewire\Admin\UserManager;
use App\Livewire\FeedManager;
use App\Livewire\SalesManager;
use App\Models\AccessRule;
use App\Models\AdminAuditLog;
use App\Models\Campaign;
use App\Models\FeedConfig;
use App\Models\InfoContent;
use App\Models\PaymentPackage;
use App\Models\PlacementConfig;
use App\Models\PushNotification;
use App\Models\Sponsor;
use App\Models\User;
use App\Services\AccessRuleService;
use App\Services\BroadcastService;
use App\Services\EntitlementService;
use App\Services\LmsNotificationService;
use Firebase\JWT\JWT;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/** Regression tests for the second independent review. */
class SecondReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-22 10:00:00');
    }

    private function alumniRule(string $email = 'alumni@example.com', array $attributes = []): AccessRule
    {
        $rule = AccessRule::create(['name' => 'Alumni', 'audience' => 'emails', 'benefit' => 'free', 'period_mode' => 'fixed', 'starts_at' => '2026-12-01 00:00:00',
            'ends_at' => '2027-01-01 23:59:59', 'is_active' => true, 'activated_at' => '2026-12-01 00:00:00', 'offer_renewal' => true, ...$attributes]);
        $rule->emails()->create(['email' => $email, 'created_at' => now()]);

        return $rule;
    }

    private function hasAlumniAccess(User $user): bool
    {
        return app(EntitlementService::class)->accessForType($user->fresh(), 'android')['has_access'];
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => 'super_admin']);
    }

    /** Sessions, tokens and reset codes of an account, for the revocation tests. */
    private function signedInEverywhere(User $user): void
    {
        $user->createToken('mobile-app');
        DB::table('sessions')->insert([
            ['id' => "web-{$user->id}", 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp],
            ['id' => "other-{$user->id}", 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp],
        ]);
        DB::table('password_reset_codes')->insert(['email' => $user->email, 'code_hash' => Hash::make('123456'), 'attempts' => 0, 'expires_at' => now()->addMinutes(15), 'created_at' => now()]);
    }

    private function assertSignedOutEverywhere(User $user, ?string $keptSession = null): void
    {
        $this->assertSame(0, $user->tokens()->count(), 'app tokens');
        $this->assertSame($keptSession ? [$keptSession] : [], DB::table('sessions')->where('user_id', $user->id)->pluck('id')->all(), 'web sessions');
        $this->assertSame(0, DB::table('password_reset_codes')->where('email', $user->email)->count(), 'reset codes');
        $this->assertSame(0, DB::table('password_reset_tokens')->where('email', $user->email)->count(), 'reset links');
    }

    public function test_i1_the_web_reset_signs_the_squatter_out(): void
    {
        $this->alumniRule();
        $this->postJson('/api/v1/auth/register', ['name' => 'Squat', 'email' => 'alumni@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123'])->assertCreated();
        $user = User::where('name', 'Squat')->sole();
        $this->signedInEverywhere($user);
        $token = $user->createToken('mobile-app')->plainTextToken;

        $resetToken = Password::broker()->createToken($user);
        $this->post('/reset-password', ['token' => $resetToken, 'email' => 'alumni@example.com', 'password' => 'Owner-Pass-12345!', 'password_confirmation' => 'Owner-Pass-12345!'])
            ->assertSessionHasNoErrors();

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertSignedOutEverywhere($user);
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1/entitlements/access')->assertUnauthorized();
    }

    public function test_i1_the_app_reset_also_ends_pending_reset_links(): void
    {
        $user = User::factory()->create();
        $this->signedInEverywhere($user);
        Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/reset-password', ['email' => $user->email, 'code' => '123456', 'password' => 'Rahasia-Baru-123', 'password_confirmation' => 'Rahasia-Baru-123'])->assertOk();

        $this->assertSignedOutEverywhere($user);
    }

    public function test_i1_an_admin_setting_a_password_signs_the_account_out(): void
    {
        $api = User::factory()->create(['role' => 'student']);
        $this->signedInEverywhere($api);
        $this->actingAs($this->admin(), 'sanctum')->putJson("/api/v1/admin/users/{$api->id}", ['password' => 'Baru12345', 'password_confirmation' => 'Baru12345'])->assertOk();
        $this->assertSignedOutEverywhere($api);

        $panel = User::factory()->create(['role' => 'student']);
        $this->signedInEverywhere($panel);
        Livewire::actingAs($this->admin())->test(UserManager::class)->call('openEditModal', $panel->id)
            ->set('password', 'Baru12345')->set('password_confirmation', 'Baru12345')->call('save')->assertHasNoErrors();
        $this->assertSignedOutEverywhere($panel);
    }

    public function test_i1_changing_your_own_password_keeps_only_the_current_session(): void
    {
        $user = User::factory()->create(['password' => 'Lama-12345']);
        $this->signedInEverywhere($user);
        $page = Livewire::actingAs($user)->test('pages::settings.security');
        DB::table('sessions')->where('id', "web-{$user->id}")->update(['id' => session()->getId()]);

        $page->set('current_password', 'Lama-12345')->set('password', 'Baru-12345!')->set('password_confirmation', 'Baru-12345!')->call('updatePassword')->assertHasNoErrors();

        $this->assertSignedOutEverywhere($user, session()->getId());
    }

    public function test_i2_deleting_an_account_keeps_the_address_on_the_alumni_list(): void
    {
        $rule = $this->alumniRule();
        $this->postJson('/api/v1/auth/register', ['name' => 'Squat', 'email' => 'alumni@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123'])->assertCreated();
        $squatter = User::where('name', 'Squat')->sole();

        $this->actingAs($squatter, 'sanctum')->deleteJson('/api/v1/auth/account', ['current_password' => 'secret123'])->assertOk();

        $this->assertSame(['alumni@example.com'], $rule->emails()->pluck('email')->all());
        $this->assertTrue($this->hasAlumniAccess(User::factory()->create(['email' => 'alumni@example.com'])));
    }

    private const GOOGLE_CLIENT = 'web-client.apps.googleusercontent.com';

    private function googleToken(string $email): string
    {
        static $key;
        $conf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        $key ??= openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA] + (is_file($conf) ? ['config' => $conf] : []));
        $rsa = openssl_pkey_get_details($key)['rsa'];
        $b64 = fn (string $bytes) => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
        config(['services.google.client_ids' => [self::GOOGLE_CLIENT]]);
        Http::fake(['www.googleapis.com/*' => Http::response(['keys' => [['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'k', 'n' => $b64($rsa['n']), 'e' => $b64($rsa['e'])]]])]);

        return JWT::encode(['iss' => 'https://accounts.google.com', 'aud' => self::GOOGLE_CLIENT, 'sub' => '9001', 'email' => $email, 'email_verified' => true,
            'name' => 'Pemilik Asli', 'iat' => time(), 'exp' => time() + 3600], $key, 'RS256', 'k');
    }

    public function test_i3_admin_recognition_opens_access_for_that_account_only_and_is_not_mailbox_proof(): void
    {
        $rule = $this->alumniRule('alumni@gmail.com');
        $squatter = User::factory()->unverified()->create(['name' => 'Budi Alumni', 'email' => 'Alumni@gmail.com', 'phone' => '0812-111']);
        $page = Livewire::actingAs($admin = $this->admin())->test(SalesManager::class)->set('tab', 'rules')->call('manageEmails', $rule->id)
            ->assertSee('Budi Alumni')->assertSee('0812-111')->assertSee('Alamat belum terbukti')->assertSee('Nama saja bukan bukti');

        $page->call('confirmAccount', $squatter->id)->assertSee('Dikonfirmasi admin');

        $this->assertTrue($this->hasAlumniAccess($squatter));
        $this->assertNull($squatter->fresh()->email_verified_at, 'admin recognition is not mailbox proof');
        $this->assertDatabaseHas('access_rule_emails', ['email' => 'alumni@gmail.com', 'confirmed_user_id' => $squatter->id, 'confirmed_by' => $admin->id]);
        $this->assertSame(1, AdminAuditLog::where('action', 'alumni.account_confirmed')->where('target_id', $squatter->id)->count());

        // The real owner signs in with Google: never linked into the confirmed account, and the admin is warned.
        $this->postJson('/api/v1/auth/oauth/callback', ['provider' => 'google', 'id_token' => $this->googleToken('alumni@gmail.com')])
            ->assertStatus(409)->assertJsonPath('error.code', 'ACCOUNT_LINK_REQUIRED');
        $this->assertDatabaseCount('oauth_providers', 0);
        $this->assertNotNull($rule->emails()->sole()->google_conflict_at);
        Livewire::actingAs($admin)->test(SalesManager::class)->set('tab', 'rules')->call('manageEmails', $rule->id)->assertSee('mencoba masuk dengan Google');
    }

    public function test_i3_a_confirmation_ends_when_the_address_changes_or_another_account_takes_it(): void
    {
        $rule = $this->alumniRule();
        $first = User::factory()->unverified()->create(['email' => 'alumni@example.com']);
        Livewire::actingAs($this->admin())->test(SalesManager::class)->call('manageEmails', $rule->id)->call('confirmAccount', $first->id);
        $this->assertTrue($this->hasAlumniAccess($first));

        $first->update(['email' => 'lain@example.com']);
        $first->update(['email' => 'alumni@example.com']);
        $this->assertFalse($this->hasAlumniAccess($first));
        $this->assertNull($rule->emails()->sole()->confirmed_user_id);
    }

    public function test_i3_a_proven_address_needs_no_admin(): void
    {
        $this->alumniRule();

        $this->assertTrue($this->hasAlumniAccess(User::factory()->create(['email' => 'alumni@example.com'])));
    }

    public function test_i3_confirming_all_requires_typing_the_number_of_accounts(): void
    {
        $rule = $this->alumniRule('satu@example.com');
        $rule->emails()->create(['email' => 'dua@example.com', 'created_at' => now()]);
        $users = [User::factory()->unverified()->create(['email' => 'satu@example.com']), User::factory()->unverified()->create(['email' => 'dua@example.com'])];
        $page = Livewire::actingAs($this->admin())->test(SalesManager::class)->set('tab', 'rules')->call('manageEmails', $rule->id);

        $page->set('confirmAllCount', '1')->call('confirmAllAccounts', [$users[0]->id, $users[1]->id])->assertHasErrors('confirmAllCount');
        $this->assertFalse($this->hasAlumniAccess($users[0]));
        $page->set('confirmAllCount', '2')->call('confirmAllAccounts', [$users[0]->id, $users[1]->id])->assertHasNoErrors();
        $this->assertTrue($this->hasAlumniAccess($users[0]));
        $this->assertTrue($this->hasAlumniAccess($users[1]));
    }

    private function campaign(array $attributes = []): Campaign
    {
        return Campaign::factory()->create(['status' => 'approved', 'placement_type' => 'hero_slider', 'start_date' => now()->subDay(), 'end_date' => now()->addMonth(), ...$attributes]);
    }

    public function test_i4_placement_values_saved_on_the_page_change_the_banner_endpoint(): void
    {
        $this->campaign(['weight' => 5]);
        $this->campaign(['weight' => 1]);
        $page = Livewire::actingAs($this->admin())->test(FeedManager::class)->set('activeTab', 'placement');

        $page->set('placementType', 'hero_slider')->set('placementMaxSlots', 1)->set('placementProbability', 40)->set('placementInterval', 4)
            ->call('savePlacementConfig')->assertHasNoErrors()
            ->assertSee('Maks. 1 iklan')->assertSee('40%')->assertSee('setiap 4 item');
        $this->getJson('/api/v1/banners/hero')->assertOk()->assertJsonPath('total_slides', 1)
            ->assertJsonPath('placement.max_slots', 1)->assertJsonPath('placement.target_probability', 0.4)->assertJsonPath('placement.insertion_interval', 4);

        $page->call('editPlacementConfig', PlacementConfig::sole()->id)->assertSet('placementProbability', 40)->set('placementEnabled', false)->call('savePlacementConfig');
        $this->assertSame(1, PlacementConfig::count());
        $this->getJson('/api/v1/banners/hero')->assertJsonPath('total_slides', 2)->assertJsonPath('placement.max_slots', 6);
    }

    public function test_i4_feed_values_saved_on_the_page_change_the_feeds(): void
    {
        $page = Livewire::actingAs($this->admin())->test(FeedManager::class)->set('activeTab', 'feed');

        $page->set('feedType', 'home')->set('feedBannerType', 'card_slider')->set('feedInterval', 3)->set('feedMaxBanners', 2)->call('saveFeedConfig')->assertHasNoErrors();
        $page->set('feedType', 'shop')->set('feedBannerType', 'shop_horizontal')->set('feedInterval', 5)->set('feedMaxBanners', 1)->call('saveFeedConfig')->assertHasNoErrors()
            ->assertSee('setiap 3 item')->assertSee('setiap 5 item');

        $this->getJson('/api/v1/feed/home')->assertOk()->assertJsonPath('meta.banner_interval', 3)->assertJsonPath('meta.max_banners', 2)->assertJsonPath('meta.banner_type', 'card_slider');
        $this->getJson('/api/v1/feed/shop')->assertOk()->assertJsonPath('meta.banner_interval', 5)->assertJsonPath('meta.max_banners', 1);

        $page->call('editFeedConfig', FeedConfig::where('feed_type', 'home')->sole()->id)->assertSet('feedInterval', 3)->set('feedInterval', 6)->call('saveFeedConfig');
        $this->assertSame(2, FeedConfig::count());
        $this->getJson('/api/v1/feed/home')->assertJsonPath('meta.banner_interval', 6);
    }

    public function test_i4_the_active_filters_show_approved_and_running_campaigns(): void
    {
        $sponsor = Sponsor::factory()->create(['is_active' => true]);
        Livewire::actingAs($admin = $this->admin())->test(FeedManager::class)
            ->set('campaignTitle', 'Promo Tayang')->set('campaignSponsorId', $sponsor->id)->call('saveCampaign')->assertHasNoErrors();
        $this->campaign(['title' => 'Promo Lama Berjalan', 'status' => 'active']);
        $this->campaign(['title' => 'Promo Dijeda', 'status' => 'paused']);
        $this->campaign(['title' => 'Promo Menunggu', 'status' => 'pending']);

        Livewire::actingAs($admin)->test(FeedManager::class)->set('statusFilter', 'active')
            ->assertSee('Promo Tayang')->assertSee('Promo Lama Berjalan')->assertDontSee('Promo Menunggu')->assertDontSee('Promo Dijeda');
        Livewire::actingAs($admin)->test(FeedManager::class)->set('statusFilter', 'pending')->assertSee('Promo Menunggu')->assertDontSee('Promo Tayang');
        Livewire::actingAs($admin)->test('admin.campaign-moderation')->call('setStatusFilter', 'approved')
            ->assertSee('Promo Tayang')->assertSee('Promo Lama Berjalan')->assertSee('Promo Dijeda')->assertDontSee('Promo Menunggu');
    }

    public function test_ma_editing_a_switched_off_rule_does_not_make_later_users_former_users(): void
    {
        $rule = AccessRule::create(['name' => 'Promo', 'audience' => 'all', 'benefit' => 'free', 'period_mode' => 'fixed', 'starts_at' => '2026-12-01 00:00:00',
            'ends_at' => '2027-01-31 23:59:59', 'is_active' => true, 'activated_at' => '2026-12-01 00:00:00', 'offer_renewal' => true]);
        $early = User::factory()->create(['created_at' => '2026-12-01 09:00:00']);
        $this->travelTo('2026-12-10 10:00:00');
        Livewire::actingAs($this->admin())->test(SalesManager::class)->call('toggleRule', $rule->id);
        $this->assertSame('2026-12-10 10:00:00', $rule->fresh()->deactivated_at?->format('Y-m-d H:i:s'));

        $this->travelTo('2026-12-15 10:00:00');
        $late = User::factory()->create();
        $this->travelTo('2026-12-20 10:00:00');
        $rule->fresh()->update(['name' => 'Promo Desember']);

        $rules = app(AccessRuleService::class);
        $this->assertFalse($rules->renewalEligible($late->fresh(), 'android'));
        $this->assertSame('locked_entitlement', app(EntitlementService::class)->accessForType($late->fresh(), 'android')['state']);
        $this->assertTrue($rules->renewalEligible($early->fresh(), 'android'));
        $this->assertStringStartsWith('2026-12-10', app(EntitlementService::class)->accessForType($early->fresh(), 'android')['expires_at']);

        $rule->fresh()->update(['is_active' => true]);
        $this->assertNull($rule->fresh()->deactivated_at);
    }

    public function test_mb_a_reused_order_also_reports_the_current_price(): void
    {
        config(['services.midtrans.server_key' => 'k']);
        Http::fake(fn (Request $request) => str_contains($request->url(), '/snap/')
            ? Http::response(['token' => 't', 'redirect_url' => 'https://example.test/1'], 201)
            : Http::response(['status_code' => '404'], 404));
        $user = User::factory()->create();
        $package = PaymentPackage::create(['code' => 'android', 'name' => 'Android', 'price' => 800000, 'type' => 'one_time', 'entitlements' => ['course_type' => ['android']], 'is_active' => true]);
        $checkout = fn () => $this->actingAs($user, 'sanctum')->postJson('/api/v1/payment/transactions', ['package_id' => $package->id]);

        $checkout()->assertCreated()->assertJsonPath('data.amount', 800000)->assertJsonPath('data.package_price', 800000);
        $package->update(['price' => 700000]);
        $checkout()->assertOk()->assertJsonPath('data.amount', 800000)->assertJsonPath('data.package_price', 700000);
    }

    public function test_mc_payment_and_access_messages_use_their_own_queue(): void
    {
        Queue::fake();
        $service = app(LmsNotificationService::class);
        $user = User::factory()->create();

        $service->enqueueEvent($user->id, 'payment:1:settled', 'payment_settled', 'Pembayaran berhasil', 'Isi', '/');
        $service->enqueueEvent($user->id, 'access:1', 'access_expiring', 'Akses', 'Isi', '/');
        $service->enqueueEvent($user->id, 'grade:1', 'quiz_graded', 'Nilai', 'Isi', '/');
        $service->notifyUsers(User::query(), 'info:1', 'info_published', 'Info', 'Isi', '/');
        app(BroadcastService::class)->dispatch(PushNotification::create(['title' => 'Siaran', 'message' => 'Isi', 'target_audience' => 'all', 'status' => 'pending', 'kind' => 'announcement']));

        Queue::assertPushedOn('priority', DispatchLmsNotificationJob::class, fn ($job) => true);
        // Only the payment: access notices come in batches and wait on the default queue (review-2 fix check).
        $this->assertSame(1, Queue::pushed(DispatchLmsNotificationJob::class, fn ($job) => $job->queue === 'priority')->count());
        Queue::assertPushedOn('default', DispatchLmsNotificationJob::class);
        Queue::assertPushedOn('bulk', NotifyUsersJob::class);
        Queue::assertPushedOn('bulk', SendBroadcastJob::class);
    }

    public function test_mc_the_scheduled_worker_takes_the_priority_queue_first_and_ops_status_counts_every_queue(): void
    {
        $worker = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'queue:work'));
        $this->assertStringContainsString('--queue=priority,default,bulk', (string) $worker->command);

        $this->artisan('lms:ops-status', ['--wait' => 0])->expectsOutputToContain('"pending_jobs_by_queue"')->assertSuccessful();
    }

    public function test_md_a_message_changed_after_the_admin_looked_is_not_sent(): void
    {
        Queue::fake();
        $notif = PushNotification::create(['title' => 'Promo', 'message' => 'Diskon 10%', 'target_audience' => 'all', 'status' => 'pending', 'sponsor_id' => Sponsor::factory()->create()->id]);
        $seen = $notif->updated_at->toIso8601String();
        $this->travel(1)->minutes();
        $notif->update(['message' => 'Isi lain']);

        Livewire::actingAs($this->admin())->test(PushNotificationManager::class)->call('approve', $notif->id, $seen);
        $this->assertSame('pending', $notif->fresh()->status);

        Livewire::actingAs($this->admin())->test(PushNotificationManager::class)->call('approve', $notif->id, $notif->fresh()->updated_at->toIso8601String());
        $this->assertNotSame('pending', $notif->fresh()->status);
    }

    public function test_me_an_info_post_is_announced_to_app_users_only_and_only_while_published(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $technician = User::factory()->create(['role' => 'technician']);
        foreach (['sponsor', 'instructor', 'super_admin'] as $role) {
            User::factory()->create(['role' => $role]);
        }
        Livewire::actingAs(User::where('role', 'super_admin')->sole())->test(ContentManager::class)->call('newInfo')
            ->set('title', 'Info Baru')->set('category', 'Lowongan')->set('body', 'Dicari teknisi.')->set('publish_now', true)->set('send_notification', true)
            ->call('saveInfo')->assertHasNoErrors();

        $this->assertEqualsCanonicalizing([$student->id, $technician->id], DB::table('lms_notification_dispatches')->pluck('user_id')->all());

        $draft = InfoContent::create(['title' => 'Ditarik', 'slug' => 'ditarik', 'category' => 'Umum', 'body' => 'Isi', 'published_at' => now()]);
        $job = new NotifyUsersJob([$student->id], "info:{$draft->id}", 'info_published', 'Ditarik', 'Isi', '/info/ditarik', $draft->id);
        $draft->update(['published_at' => null]);
        $job->handle(app(LmsNotificationService::class));
        $this->assertSame(0, DB::table('lms_notification_dispatches')->where('event_key', "info:{$draft->id}:{$student->id}")->count());
    }

    public function test_mf_the_web_page_says_where_an_account_without_a_password_is_deleted(): void
    {
        $user = User::factory()->create(['role' => 'sponsor']);
        $user->forceFill(['password' => null])->save();

        Livewire::actingAs($user)->test('pages::settings.delete-user-modal')->assertSee('dihapus dari aplikasi VBAT Ponsel');
    }

    public function test_mh_the_broadcast_migration_can_run_again_after_a_partial_failure(): void
    {
        $migration = require database_path('migrations/2026_12_23_100000_add_delivery_status_to_push_notifications.php');
        $migration->up(); // the column kind exists already, as after a failure halfway

        $this->assertTrue(Schema::hasColumn('push_notifications', 'kind'));
    }

    public function test_mh_the_new_migrations_can_run_again(): void
    {
        foreach (['2026_12_26_100000_add_admin_confirmation_to_access_rule_emails', '2026_12_26_110000_add_deactivated_at_to_access_rules'] as $name) {
            (require database_path("migrations/{$name}.php"))->up();
        }

        $this->assertTrue(Schema::hasColumns('access_rule_emails', ['confirmed_user_id', 'confirmed_by', 'confirmed_at', 'google_conflict_at']));
    }

    public function test_guests_see_the_category_of_a_broadcast(): void
    {
        foreach (['announcement' => null, 'promo' => null] as $kind => $sponsor) {
            PushNotification::create(['title' => "Siaran {$kind}", 'message' => 'Isi', 'target_audience' => 'all', 'status' => 'sent', 'sent_at' => now(), 'kind' => $kind]);
        }
        PushNotification::create(['title' => 'Siaran sponsor', 'message' => 'Isi', 'target_audience' => 'all', 'status' => 'sent', 'sent_at' => now(), 'kind' => 'announcement', 'sponsor_id' => Sponsor::factory()->create()->id]);

        $data = collect($this->getJson('/api/v1/notifications')->assertOk()->json('data'))->pluck('category', 'title')->all();

        $this->assertSame(['Siaran announcement' => 'forum', 'Siaran promo' => 'promo', 'Siaran sponsor' => 'promo'], collect($data)->sortKeys()->all());
    }
}
