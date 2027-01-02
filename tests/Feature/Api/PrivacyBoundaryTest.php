<?php

namespace Tests\Feature\Api;

use App\Models\AccessRule;
use App\Models\AdminAuditLog;
use App\Models\AlumniShop;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Entitlement;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\Membership;
use App\Models\OAuthProvider;
use App\Models\PaymentPackage;
use App\Models\Sponsor;
use App\Models\SponsorProduct;
use App\Models\User;
use App\Services\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class PrivacyBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private const VIDEO = 'https://www.youtube.com/watch?v=dQw4w9WgXcQ';

    private const TOKEN = '0b6f1c1e-5f0a-4a53-9b43-2f1f6f7d9a10';

    /** @param array<string, mixed> $attributes */
    private function material(Course $course, array $attributes = [], string $lessonStatus = 'published'): LearningMaterial
    {
        $lesson = Lesson::factory()->create(['course_id' => $course->id, 'status' => $lessonStatus]);

        return LearningMaterial::factory()->youtube()->create([
            'lesson_id' => $lesson->id, 'status' => 'published',
            'pdf_path' => 'learning/pdfs/rahasia.pdf', 'external_url' => 'https://rahasia.example/materi', ...$attributes,
        ]);
    }

    public function test_home_feed_hides_media_links_of_paid_materials(): void
    {
        $course = Course::factory()->create(['instructor_id' => User::factory()->create(['name' => 'Pak Budi', 'role' => 'instructor'])->id]);
        $paid = $this->material($course, ['thumbnail_path' => 'https://img.youtube.com/vi/dQw4w9WgXcQ/mqdefault.jpg']);

        $response = $this->getJson('/api/v1/feed/home')->assertOk()->assertJsonCount(1, 'data');

        $item = $response->json('data.0');
        $this->assertEqualsCanonicalizing([
            'content_type', 'id', 'course_id', 'title', 'description', 'material_type', 'thumbnail',
            'duration_seconds', 'is_free', 'is_preview', 'instructor_name', 'created_at',
        ], array_keys($item));
        $this->assertSame([$paid->id, $course->id, false, false, 'Pak Budi'],
            [$item['id'], $item['course_id'], $item['is_free'], $item['is_preview'], $item['instructor_name']]);
        $this->assertStringNotContainsString('dQw4w9WgXcQ', $response->getContent());
        $this->assertStringNotContainsString('rahasia', $response->getContent());
    }

    public function test_home_feed_gives_the_video_only_for_previews_and_free_classes(): void
    {
        $preview = $this->material(Course::factory()->create(), ['is_preview' => true]);
        $free = $this->material(Course::factory()->freeClass()->create());

        $response = $this->getJson('/api/v1/feed/home')->assertOk()->assertJsonCount(2, 'data');

        $items = collect($response->json('data'))->keyBy('id');
        $this->assertSame([self::VIDEO, true, false], [$items[$preview->id]['youtube_url'], $items[$preview->id]['is_preview'], $items[$preview->id]['is_free']]);
        $this->assertSame([self::VIDEO, false, true], [$items[$free->id]['youtube_url'], $items[$free->id]['is_preview'], $items[$free->id]['is_free']]);
        $this->assertStringNotContainsString('rahasia', $response->getContent());
    }

    public function test_home_feed_picture_is_the_video_then_the_class_cover_then_nothing(): void
    {
        $free = $this->material(Course::factory()->freeClass()->create(), ['youtube_video_id' => 'dQw4w9WgXcQ', 'thumbnail_path' => null]);
        $covered = Course::factory()->create(['thumbnail_path' => 'learning/covers/android.jpg']);
        $paid = $this->material($covered, ['youtube_video_id' => 'SECRETvideo', 'thumbnail_path' => null]);
        $bare = $this->material(Course::factory()->create(['thumbnail_path' => null]), ['youtube_video_id' => 'SECRETvideo', 'thumbnail_path' => null]);

        $pictures = collect($this->getJson('/api/v1/feed/home?per_page=30')->assertOk()->json('data'))
            ->where('content_type', 'material')->pluck('thumbnail', 'id');

        $this->assertSame('https://img.youtube.com/vi/dQw4w9WgXcQ/mqdefault.jpg', $pictures[$free->id]);
        $this->assertSame(url('storage/learning/covers/android.jpg'), $pictures[$paid->id]);
        $this->assertNull($pictures[$bare->id]);
    }

    public function test_home_feed_skips_materials_outside_a_published_module_and_course(): void
    {
        $this->material(Course::factory()->freeClass()->create(), ['status' => 'draft']);
        $this->material(Course::factory()->freeClass()->create(), [], 'draft');
        $this->material(Course::factory()->freeClass()->create(['status' => 'draft']));
        $this->material(Course::factory()->freeClass()->create(['archived_at' => now()]));
        $visible = $this->material(Course::factory()->freeClass()->create());

        $this->getJson('/api/v1/feed/home')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $visible->id);
    }

    /** @param array<string, mixed> $attributes */
    private function certificate(array $attributes = []): Certificate
    {
        return Certificate::create([
            'user_id' => User::factory()->create(['name' => 'Nama Akun'])->id, 'title' => 'Kelulusan Android',
            'certificate_number' => 'VBAT-2026-CERT1', 'verification_token' => self::TOKEN, 'type' => 'course_completion',
            'issued_at' => now(), 'is_public' => true, 'status' => 'valid',
            'identity_snapshot' => ['name' => 'Nama Sertifikat', 'course_title' => 'Kelas Lama'], ...$attributes,
        ]);
    }

    public function test_private_certificates_are_not_found_by_number_or_token(): void
    {
        $certificate = $this->certificate(['is_public' => false]);

        foreach (['VBAT-2026-CERT1', self::TOKEN] as $code) {
            $this->get("/verify/{$code}")->assertNotFound()->assertDontSee('Nama Sertifikat')->assertDontSee('Nama Akun');
        }

        $certificate->update(['is_public' => true]);
        foreach (['VBAT-2026-CERT1', self::TOKEN] as $code) {
            $this->get("/verify/{$code}")->assertOk()->assertSee('Sertifikat Terverifikasi')
                ->assertSee('Nama Sertifikat')->assertSee('Kelas Lama')->assertDontSee('Nama Akun');
        }
    }

    public function test_only_a_public_revoked_certificate_is_shown_as_revoked(): void
    {
        $certificate = $this->certificate(['status' => 'revoked']);
        $this->get('/verify/'.self::TOKEN)->assertOk()->assertSee('Sertifikat Dicabut');

        $certificate->update(['is_public' => false]);
        $this->get('/verify/'.self::TOKEN)->assertNotFound();
    }

    public function test_the_old_verification_link_opens_the_web_page_for_browsers_and_json_for_clients(): void
    {
        $this->certificate();
        $old = '/api/v1/lms/credentials/verify/'.self::TOKEN;

        $browser = 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,*/*;q=0.8';
        $this->get($old, ['Accept' => $browser])->assertRedirect('/verify/'.self::TOKEN);
        foreach (['application/json', '*/*', ''] as $accept) {
            $this->get($old, ['Accept' => $accept])->assertOk()->assertJsonPath('data.learner_name', 'Nama Sertifikat');
        }
    }

    /** A user whose name, contacts, social accounts and push token are spread over every table that stores them. */
    private function userWithPersonalData(): User
    {
        $user = User::factory()->withTwoFactor()->create([
            'name' => 'Rahasia Nama', 'email' => 'Rahasia@contoh.test', 'phone' => '0811-rahasia', 'whatsapp' => '0812-rahasia',
            'address' => 'Jl. Rahasia 1', 'district' => 'Kec. Rahasia', 'village' => 'Desa Rahasia', 'birth_date' => '1990-01-01', 'gender' => 'male',
            'instagram' => '@rahasia', 'facebook' => 'fb.rahasia', 'tiktok' => 'tt.rahasia', 'youtube' => 'yt.rahasia',
            'avatar_url' => 'avatars/rahasia.jpg', 'notification_preferences' => ['promo' => true], 'profile_completed' => true,
            'password' => 'MySecret123',
        ]);
        $now = now();
        $user->createToken('HP Rahasia');
        AlumniShop::create(['user_id' => $user->id, 'shop_name' => 'Rahasia Cell', 'address' => 'Jl. Rahasia 2', 'whatsapp_number' => '0813-rahasia']);
        OAuthProvider::create(['user_id' => $user->id, 'provider' => 'google', 'provider_id' => 'g-rahasia', 'provider_email' => 'rahasia@contoh.test']);
        DB::table('passkeys')->insert(['user_id' => $user->id, 'name' => 'HP Rahasia', 'credential_id' => 'cred-1', 'credential' => '{}', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('sessions')->insert(['id' => 'sesi-1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => $now->timestamp]);
        DB::table('password_reset_tokens')->insert(['email' => $user->email, 'token' => 'x', 'created_at' => $now]);
        DB::table('password_reset_codes')->insert(['email' => $user->email, 'code_hash' => 'x', 'expires_at' => $now]);
        DB::table('lms_device_push_tokens')->insert(['user_id' => $user->id, 'device_id' => 'device-1', 'push_token' => 'push-rahasia', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('lms_offline_devices')->insert(['user_id' => $user->id, 'device_id' => 'device-1', 'device_name' => 'HP Rahasia', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('lms_notification_dispatches')->insert(['user_id' => $user->id, 'event_key' => 'k1', 'event_type' => 't', 'device_tokens' => '["push-rahasia"]', 'title' => 'Judul', 'body' => 'Isi', 'deep_link' => '/', 'created_at' => $now, 'updated_at' => $now]);
        $rule = AccessRule::create(['name' => 'Alumni', 'audience' => 'emails', 'benefit' => 'free', 'period_mode' => 'fixed', 'is_active' => true]);
        $rule->emails()->createMany([['email' => 'rahasia@contoh.test', 'created_at' => $now], ['email' => 'lain@contoh.test', 'created_at' => $now]]);
        AdminAuditLog::create(['action' => 'user.updated', 'actor_type' => User::class, 'actor_id' => 999, 'target_type' => User::class, 'target_id' => $user->id,
            'before_state' => ['name' => 'Rahasia Nama', 'email' => 'rahasia@contoh.test', 'role' => 'student', 'phone' => '0811-rahasia'], 'after_state' => null]);
        Sponsor::factory()->create(['user_id' => $user->id, 'contact_email' => 'rahasia@contoh.test', 'phone' => '0811-rahasia', 'whatsapp' => '021-kantor', 'address' => 'Jl. Kantor']);

        return $user;
    }

    /** Every row of every table as text, so a new table with a copy of the data fails the test too. */
    private function assertNoPersonalDataLeft(): void
    {
        // The alumni list is the admin's data: an address on it stays until the admin removes it.
        foreach (array_diff(Schema::getTableListing(schemaQualified: false), ['access_rule_emails']) as $table) {
            $this->assertStringNotContainsStringIgnoringCase('rahasia', (string) json_encode(DB::table($table)->get()), "Personal data left in {$table}.");
        }
    }

    public function test_deleting_an_account_erases_personal_data_and_frees_the_email(): void
    {
        $user = $this->userWithPersonalData();
        $package = PaymentPackage::factory()->create();
        DB::table('payment_transactions')->insert(['user_id' => $user->id, 'payment_package_id' => $package->id, 'external_reference' => 'TRX-1',
            'amount' => 800000, 'status' => 'settlement', 'created_at' => now(), 'updated_at' => now()]);
        Certificate::create(['user_id' => $user->id, 'title' => 'Kelulusan', 'certificate_number' => 'VBAT-2026-CERT1', 'type' => 'course_completion',
            'issued_at' => now(), 'is_public' => true, 'status' => 'valid', 'identity_snapshot' => ['name' => 'Nama Sertifikat', 'course_title' => 'Kelas Lama']]);
        Membership::create(['user_id' => $user->id, 'membership_number' => 'KTA-1', 'status' => 'active', 'purchase_type' => 'Android', 'issued_at' => now()]);

        Sanctum::actingAs($user);
        $this->deleteJson('/api/v1/auth/account', ['current_password' => 'MySecret123'])->assertOk();

        $this->assertNoPersonalDataLeft();
        $gone = User::onlyTrashed()->findOrFail($user->id);
        $this->assertSame(['Akun Terhapus', "deleted-{$user->id}@invalid"], [$gone->name, $gone->email]);
        foreach (['phone', 'whatsapp', 'address', 'district', 'village', 'birth_date', 'gender', 'instagram', 'facebook', 'tiktok', 'youtube',
            'avatar_url', 'notification_preferences', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'] as $field) {
            $this->assertNull($gone->{$field}, $field);
        }
        $this->assertFalse(Hash::check('MySecret123', $gone->password));
        $this->assertDatabaseHas('payment_transactions', ['external_reference' => 'TRX-1', 'user_id' => $user->id, 'status' => 'settlement']);
        $this->assertSame(['rahasia@contoh.test', 'lain@contoh.test'], DB::table('access_rule_emails')->orderBy('id')->pluck('email')->all());
        $this->assertDatabaseHas('sponsors', ['user_id' => $user->id, 'whatsapp' => '021-kantor', 'address' => 'Jl. Kantor']);
        $this->assertSame(['role' => 'student'], AdminAuditLog::where('action', 'user.updated')->sole()->before_state);

        $this->app['auth']->forgetGuards();
        $this->get('/verify/VBAT-2026-CERT1')->assertOk()->assertSee('Nama Sertifikat');
        $this->getJson('/api/v1/membership/verify/KTA-1')->assertOk()->assertJsonPath('data.user_name', '');
        $this->postJson('/api/v1/auth/register', ['name' => 'Baru', 'email' => 'Rahasia@contoh.test',
            'password' => 'MySecret123', 'password_confirmation' => 'MySecret123'])->assertCreated();
    }

    public function test_deleting_an_account_from_the_web_settings_erases_the_same_data(): void
    {
        $user = $this->userWithPersonalData();

        Livewire::actingAs($user)->test('pages::settings.delete-user-modal')->set('password', 'MySecret123')->call('deleteUser')
            ->assertHasNoErrors()->assertRedirect('/');

        $this->assertNoPersonalDataLeft();
        $this->assertDatabaseHas('admin_audit_logs', ['action' => 'account.self_deleted', 'target_id' => $user->id]);
    }

    /** What the API did until 22 December 2026: a log with the address, a date, and nothing erased. */
    private function deleteTheOldWay(User $user): void
    {
        AdminAuditLog::create(['action' => 'account.self_deleted', 'actor_type' => User::class, 'actor_id' => $user->id, 'target_type' => User::class,
            'target_id' => $user->id, 'before_state' => ['email' => $user->email, 'role' => $user->role], 'after_state' => ['deleted' => true]]);
        $user->forceFill(['anonymized_at' => now()])->save();
        $user->delete();
    }

    public function test_the_cleanup_erases_only_accounts_that_their_owner_deleted(): void
    {
        Storage::fake('public')->put('avatars/rahasia.jpg', 'x');
        $own = $this->userWithPersonalData();
        $this->deleteTheOldWay($own);
        $byAdmin = User::factory()->create(['name' => 'Dihapus Admin', 'phone' => '0899']);
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin']));
        $this->deleteJson("/api/v1/admin/users/{$byAdmin->id}")->assertOk();
        $unknown = User::factory()->create(['name' => 'Tanpa Catatan']);
        $unknown->delete(); // the old web settings page
        $active = User::factory()->create();
        $rows = fn (array $ids) => json_encode([DB::table('users')->whereIn('id', $ids)->orderBy('id')->get(), DB::table('admin_audit_logs')->whereIn('target_id', $ids)->get()]);
        $all = fn () => $rows(User::withTrashed()->pluck('id')->all());
        $others = [$byAdmin->id, $unknown->id, $active->id];
        [$before, $othersBefore] = [$all(), $rows($others)];

        $this->artisan('accounts:erase-self-deleted')->expectsOutput('Dry run; would erase: 1')->expectsOutput('Deleted by an admin, left alone: 1')
            ->expectsOutput('Deleted without a record of who did it, left alone: 1')
            ->expectsTable(['User ID', 'Role', 'Deleted at'], [[$unknown->id, $unknown->role, $unknown->deleted_at]])->assertSuccessful();
        $this->assertSame($before, $all());
        $this->assertDatabaseHas('alumni_shops', ['user_id' => $own->id]);
        Storage::disk('public')->assertExists('avatars/rahasia.jpg');

        $this->artisan('accounts:erase-self-deleted', ['--force' => true])->expectsOutput('Erased: 1')->assertSuccessful();
        $this->assertNoPersonalDataLeft();
        Storage::disk('public')->assertMissing('avatars/rahasia.jpg');
        $gone = User::onlyTrashed()->findOrFail($own->id);
        $this->assertSame(['Akun Terhapus', "deleted-{$own->id}@invalid", null], [$gone->name, $gone->email, $gone->phone]);
        $this->assertSame($othersBefore, $rows($others));

        $after = $all();
        $this->travel(1)->hours();
        $this->artisan('accounts:erase-self-deleted', ['--force' => true])->expectsOutput('Erased: 0')->assertSuccessful();
        $this->assertSame($after, $all());
    }

    public function test_the_cleanup_follows_the_last_deletion_of_an_account(): void
    {
        $user = User::factory()->create(['name' => 'Kembali']);
        $this->deleteTheOldWay($user);
        $user->restore();
        Sanctum::actingAs(User::factory()->create(['role' => 'super_admin']));
        $this->deleteJson("/api/v1/admin/users/{$user->id}")->assertOk();

        $this->artisan('accounts:erase-self-deleted', ['--force' => true])->expectsOutput('Erased: 0')->assertSuccessful();
        $this->assertSame('Kembali', User::onlyTrashed()->findOrFail($user->id)->name);
    }

    public function test_the_last_super_admin_cannot_delete_the_account_from_the_app_or_the_web(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'name' => 'Admin Utama']);

        Livewire::actingAs($admin)->test('pages::settings.delete-user-modal')->set('password', 'password')->call('deleteUser')
            ->assertHasErrors('password');
        Sanctum::actingAs($admin);
        $this->deleteJson('/api/v1/auth/account', ['current_password' => 'password'])
            ->assertUnprocessable()->assertJsonPath('error.code', 'LAST_SUPER_ADMIN');

        $this->assertSame('Admin Utama', User::findOrFail($admin->id)->name);
    }

    public function test_search_returns_published_courses_with_their_real_type(): void
    {
        $iphone = Course::factory()->iphone()->create(['title' => 'Servis Layar']);
        Course::factory()->create(['title' => 'Servis Draf', 'status' => 'draft']);
        Course::factory()->create(['title' => 'Servis Arsip', 'archived_at' => now()]);

        $this->getJson('/api/v1/search?q=Servis')->assertOk()->assertJsonCount(1, 'data.courses')
            ->assertJsonPath('data.courses.0.id', $iphone->id)->assertJsonPath('data.courses.0.course_type', 'iphone');
    }

    public function test_download_manifest_needs_access(): void
    {
        $course = Course::factory()->create();
        Sanctum::actingAs($user = User::factory()->create());
        $url = "/api/v1/entitlements/courses/{$course->id}/manifest";

        $this->getJson($url)->assertForbidden()->assertJsonPath('success', false)->assertJsonPath('message', 'Anda belum memiliki akses ke kelas ini.');

        Entitlement::create(['user_id' => $user->id, 'package_type' => 'android', 'status' => 'active', 'starts_at' => now()->subDay()]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.course.id', $course->id);
    }

    public function test_download_manifest_never_returns_exception_text(): void
    {
        $course = Course::factory()->create();
        Sanctum::actingAs(User::factory()->create());
        $this->partialMock(EntitlementService::class)->shouldReceive('getDownloadManifest')
            ->andThrow(new \RuntimeException('SQLSTATE[23000] secret_column'));
        $response = $this->getJson("/api/v1/entitlements/courses/{$course->id}/manifest")->assertStatus(500)->assertJsonPath('success', false);
        $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
        $this->assertStringNotContainsString('secret_column', $response->getContent());
    }

    public function test_feed_products_carry_the_discount_percentage(): void
    {
        $sponsor = Sponsor::factory()->create(['is_active' => true]);
        $cut = SponsorProduct::factory()->create(['sponsor_id' => $sponsor->id, 'is_active' => true, 'price' => 200000, 'discount_price' => 170000]);
        $full = SponsorProduct::factory()->create(['sponsor_id' => $sponsor->id, 'is_active' => true, 'price' => 200000, 'discount_price' => null]);

        foreach (['home', 'shop'] as $feed) {
            $items = collect($this->getJson("/api/v1/feed/{$feed}")->assertOk()->json('data'))->keyBy('id');
            $this->assertSame(15, $items[$cut->id]['discount_percentage']);
            $this->assertSame(0, $items[$full->id]['discount_percentage']);
        }
    }

    public function test_public_api_hides_the_account_and_private_contacts_of_a_sponsor(): void
    {
        $owner = User::factory()->create(['role' => 'sponsor']);
        $sponsor = Sponsor::factory()->create(['name' => 'Sponsor Uji', 'user_id' => $owner->id, 'contact_email' => 'rahasia@contoh.test', 'phone' => '0811-rahasia', 'whatsapp' => '0812-umum', 'is_active' => true]);
        $product = SponsorProduct::factory()->create(['sponsor_id' => $sponsor->id, 'is_active' => true]);

        foreach (['sponsors', "sponsors/{$sponsor->id}", "sponsors/{$sponsor->id}/storefront", 'sponsors/partners', 'products', "products/{$product->id}", 'shop/products', 'feed/shop', 'feed/home'] as $path) {
            $body = $this->getJson("/api/v1/{$path}")->assertOk()->assertSee($sponsor->name)->getContent();
            foreach (['"user_id"', '"contact_email"', '"phone"', 'rahasia@contoh.test', '0811-rahasia'] as $private) {
                $this->assertStringNotContainsString($private, $body, "{$path} exposes {$private}");
            }
        }
        $this->getJson('/api/v1/sponsors')->assertJsonPath('data.0.whatsapp', '0812-umum');

        Sanctum::actingAs($owner);
        $this->putJson("/api/v1/sponsors/{$sponsor->id}", ['phone' => '0811-baru'])->assertOk()
            ->assertJsonPath('data.phone', '0811-baru')->assertJsonPath('data.contact_email', 'rahasia@contoh.test')->assertJsonMissingPath('data.user_id');
    }
}
