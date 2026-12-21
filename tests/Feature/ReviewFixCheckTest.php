<?php

namespace Tests\Feature;

use App\Livewire\FeedManager;
use App\Livewire\SalesManager;
use App\Models\AccessRule;
use App\Models\Campaign;
use App\Models\FeedConfig;
use App\Models\PlacementConfig;
use App\Models\SponsorTier;
use App\Models\User;
use App\Services\EntitlementService;
use App\Services\LmsNotificationService;
use Database\Seeders\FeedConfigSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Regression tests for the check of the review-2 fixes. */
class ReviewFixCheckTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'super_admin']);
    }

    private function campaign(array $attributes = []): Campaign
    {
        return Campaign::factory()->create(['status' => 'approved', 'placement_type' => 'hero_slider', 'start_date' => now()->subDay(), 'end_date' => now()->addMonth(), ...$attributes]);
    }

    private function feedPage(string $tab): Testable
    {
        return Livewire::actingAs($this->admin())->test(FeedManager::class)->set('activeTab', $tab);
    }

    public function test_feed_an_empty_frequency_saves_the_default_of_ten(): void
    {
        $page = $this->feedPage('placement')->set('placementType', 'popup')->call('savePlacementConfig')->assertHasNoErrors();
        $this->assertSame(10, PlacementConfig::sole()->insertion_interval);

        $page->call('editPlacementConfig', PlacementConfig::sole()->id)->set('placementInterval', 4)->call('savePlacementConfig');
        $page->call('editPlacementConfig', PlacementConfig::sole()->id)->set('placementInterval', '')->call('savePlacementConfig')->assertHasNoErrors();
        $this->assertSame(10, PlacementConfig::sole()->insertion_interval);
    }

    /** @param array<string, mixed> $values */
    #[DataProvider('badValues')]
    public function test_feed_out_of_range_values_get_a_clear_message(string $tab, string $action, array $values, string $field, string $message): void
    {
        $page = $this->feedPage($tab);
        foreach ($values as $property => $value) {
            $page->set($property, $value);
        }

        $page->call($action)->assertHasErrors($field)->assertSee($message);
        $this->assertSame(0, PlacementConfig::count() + FeedConfig::count());
    }

    /** @return array<string, array{0: string, 1: string, 2: array<string, mixed>, 3: string, 4: string}> */
    public static function badValues(): array
    {
        return [
            'no ad' => ['placement', 'savePlacementConfig', ['placementMaxSlots' => 0], 'placementMaxSlots', 'antara 1 dan 20'],
            'too many ads' => ['placement', 'savePlacementConfig', ['placementMaxSlots' => 21], 'placementMaxSlots', 'antara 1 dan 20'],
            'frequency zero' => ['placement', 'savePlacementConfig', ['placementInterval' => 0], 'placementInterval', 'antara 1 dan 100'],
            'share over 100' => ['placement', 'savePlacementConfig', ['placementProbability' => 101], 'placementProbability', 'antara 0 dan 100'],
            'not a number' => ['placement', 'savePlacementConfig', ['placementMaxSlots' => 'tiga'], 'placementMaxSlots', 'antara 1 dan 20'],
            'feed frequency' => ['feed', 'saveFeedConfig', ['feedInterval' => 101], 'feedInterval', 'antara 1 dan 100'],
            'feed banners' => ['feed', 'saveFeedConfig', ['feedMaxBanners' => -1], 'feedMaxBanners', 'antara 0 dan 20'],
        ];
    }

    public function test_feed_campaigns_without_weight_never_break_the_placements_endpoint(): void
    {
        $this->campaign(['weight' => 5]);
        $this->campaign(['weight' => 0]);
        $this->campaign(['weight' => 0]);
        $this->feedPage('placement')->set('placementType', 'hero_slider')->set('placementMaxSlots', 2)->set('placementProbability', 100)->set('placementInterval', 5)
            ->call('savePlacementConfig')->assertHasNoErrors();

        for ($i = 0; $i < 25; $i++) {
            $this->getJson('/api/v1/placements/hero_slider')->assertOk();
        }
        Campaign::query()->update(['weight' => 0]);
        for ($i = 0; $i < 10; $i++) {
            $this->getJson('/api/v1/placements/hero_slider')->assertOk();
        }
    }

    public function test_feed_the_page_edits_the_row_the_feed_reads_next_to_the_seeded_rows(): void
    {
        $this->seed(FeedConfigSeeder::class);
        $page = $this->feedPage('feed');

        $page->set('feedType', 'home')->set('feedBannerType', 'card_slider')->set('feedInterval', 3)->set('feedMaxBanners', 2)->call('saveFeedConfig')->assertHasNoErrors();
        $this->getJson('/api/v1/feed/home')->assertOk()->assertJsonPath('meta.banner_type', 'card_slider')->assertJsonPath('meta.banner_interval', 3);
        $this->assertSame(1, FeedConfig::where('feed_type', 'home')->where('is_active', true)->count());

        // Back to the seeded banner type: that row is used again, no duplicate is made.
        $page->set('feedType', 'home')->set('feedBannerType', 'hero_slider')->set('feedInterval', 6)->set('feedMaxBanners', 1)->call('saveFeedConfig')->assertHasNoErrors();
        $this->getJson('/api/v1/feed/home')->assertJsonPath('meta.banner_type', 'hero_slider')->assertJsonPath('meta.banner_interval', 6);
        $this->assertSame(1, FeedConfig::where('feed_type', 'home')->count(), 'the row in use is edited, not copied');
        $this->getJson('/api/v1/feed/shop')->assertJsonPath('meta.banner_type', 'shop_horizontal');
    }

    public function test_feed_the_banner_endpoint_reads_the_general_row_the_page_saves(): void
    {
        $this->campaign();
        $this->campaign();
        $tier = SponsorTier::factory()->create();
        PlacementConfig::create(['placement_type' => 'hero_slider', 'tier_id' => $tier->id, 'max_slots' => 5, 'target_probability' => 0.5, 'share_of_voice' => 0.2, 'is_active' => true, 'sort_order' => 0]);

        $this->feedPage('placement')->set('placementType', 'hero_slider')->set('placementMaxSlots', 1)->call('savePlacementConfig')->assertHasNoErrors();

        $this->getJson('/api/v1/banners/hero')->assertOk()->assertJsonPath('placement.max_slots', 1)->assertJsonPath('total_slides', 1);
    }

    public function test_account_app_users_stay_out_of_the_web_account_pages_and_credential_routes(): void
    {
        foreach (['student', 'technician'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user);
            foreach (['/settings/profile', '/settings/appearance', '/settings/security', '/user/passkeys/options'] as $url) {
                $this->get($url)->assertRedirect(route('student.app'));
            }
            foreach (['/user/passkeys', '/user/two-factor-authentication', '/user/confirm-password'] as $url) {
                $this->post($url)->assertRedirect(route('student.app'));
            }
            $this->assertSame(0, DB::table('passkeys')->count());
            $this->assertNull($user->fresh()->two_factor_secret);
        }

        foreach (['sponsor', 'instructor', 'super_admin'] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get('/settings/profile')->assertOk();
        }
    }

    public function test_account_changing_the_address_on_the_web_needs_the_current_password(): void
    {
        $user = User::factory()->create(['role' => 'sponsor', 'email' => 'lama@example.com', 'password' => 'Rahasia-123']);
        $page = Livewire::actingAs($user)->test('pages::settings.profile');

        $page->set('email', 'baru@example.com')->call('updateProfileInformation')->assertHasErrors('current_password');
        $page->set('current_password', 'salah')->call('updateProfileInformation')->assertHasErrors('current_password');
        $this->assertSame('lama@example.com', $user->fresh()->email);

        $page->set('current_password', 'Rahasia-123')->call('updateProfileInformation')->assertHasNoErrors();
        $this->assertSame('baru@example.com', $user->fresh()->email);

        // A name alone needs no password.
        Livewire::actingAs($user->fresh())->test('pages::settings.profile')->set('name', 'Nama Baru')->call('updateProfileInformation')->assertHasNoErrors();
    }

    private function giveCredentials(User $user): void
    {
        DB::table('passkeys')->insert(['user_id' => $user->id, 'name' => 'kunci', 'credential_id' => "cred-{$user->id}", 'credential' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('lms_device_push_tokens')->insert(['user_id' => $user->id, 'device_id' => "hp-{$user->id}", 'push_token' => "fcm-{$user->id}", 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $user->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()])->save();
    }

    public function test_account_a_reset_removes_every_credential_of_an_app_user_and_keeps_staff_two_factor(): void
    {
        $student = User::factory()->create(['role' => 'student']);
        $admin = User::factory()->create(['role' => 'super_admin']);
        foreach ([$student, $admin] as $user) {
            $this->giveCredentials($user);
            $user->signOutEverywhere();
        }

        $this->assertSame(0, DB::table('lms_device_push_tokens')->count(), 'push tokens of everyone');
        $this->assertSame([$admin->id], DB::table('passkeys')->pluck('user_id')->all(), 'only staff keep passkeys');
        $this->assertNull($student->fresh()->two_factor_secret);
        $this->assertNull($student->fresh()->two_factor_confirmed_at);
        $this->assertNotNull($admin->fresh()->two_factor_confirmed_at);
    }

    public function test_queue_access_notices_wait_behind_payments(): void
    {
        $this->assertSame('default', LmsNotificationService::queueFor('access_expiring'));
        $this->assertSame('priority', LmsNotificationService::queueFor('payment_settled'));
    }

    /** SQLite compares bytes, so this cannot fail there; on MySQL the unicode collation treats both addresses as equal. */
    public function test_alumni_a_look_alike_address_never_matches_the_list(): void
    {
        $rule = AccessRule::create(['name' => 'Alumni', 'audience' => 'emails', 'benefit' => 'free', 'period_mode' => 'fixed', 'is_active' => true]);
        $rule->emails()->create(['email' => 'budi@gmail.com', 'created_at' => now()]);
        $access = fn (string $email) => app(EntitlementService::class)->accessForType(User::factory()->create(['email' => $email]), 'android')['has_access'];

        $this->assertFalse($access('budi@gmäil.com'));
        $this->assertTrue($access(' Budi@Gmail.com'));
    }

    public function test_confirm_all_confirms_exactly_the_accounts_that_were_shown(): void
    {
        $rule = AccessRule::create(['name' => 'Alumni', 'audience' => 'emails', 'benefit' => 'free', 'period_mode' => 'fixed', 'is_active' => true]);
        foreach (['satu', 'dua', 'tiga'] as $name) {
            $rule->emails()->create(['email' => "{$name}@example.com", 'created_at' => now()]);
        }
        $one = User::factory()->unverified()->create(['email' => 'satu@example.com']);
        $two = User::factory()->unverified()->create(['email' => 'dua@example.com']);
        $page = Livewire::actingAs($this->admin())->test(SalesManager::class)->set('tab', 'rules')->call('manageEmails', $rule->id);
        $shown = [$one->id, $two->id];

        // While the page was open, one account left the list and a new one arrived: same count, other people.
        $two->update(['email' => 'pergi@example.com']);
        $three = User::factory()->unverified()->create(['email' => 'tiga@example.com']);
        $page->set('confirmAllCount', '2')->call('confirmAllAccounts', $shown)->assertHasErrors('confirmAllCount');
        $this->assertSame(0, $rule->emails()->whereNotNull('confirmed_user_id')->count());

        $page->set('confirmAllCount', '2')->call('confirmAllAccounts', [$one->id, $three->id])->assertHasNoErrors();
        $this->assertEqualsCanonicalizing([$one->id, $three->id], $rule->emails()->whereNotNull('confirmed_user_id')->pluck('confirmed_user_id')->all());
    }

    public function test_delete_the_web_dialog_says_what_is_deleted_and_what_is_kept(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'sponsor']))->get('/settings/profile')->assertOk()
            ->assertSee('Data pribadi akun dihapus')->assertSee('tetap disimpan')->assertDontSee('semua data Anda akan dihapus secara permanen');
    }
}
