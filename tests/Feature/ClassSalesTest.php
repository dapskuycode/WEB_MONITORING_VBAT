<?php

namespace Tests\Feature;

use App\Livewire\ClassDetail;
use App\Livewire\SalesManager;
use App\Models\AccessRule;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Entitlement;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\PaymentPackage;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\AccessRuleService;
use App\Services\EntitlementService;
use App\Services\LmsHardwareGate;
use App\Services\MembershipService;
use Carbon\Carbon;
use Database\Seeders\AccessRuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class ClassSalesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-19 10:00:00');
        $this->admin = User::factory()->create(['role' => 'super_admin']);
    }

    private function student(array $attributes = []): User
    {
        return User::factory()->create(['role' => 'student', ...$attributes]);
    }

    private function package(array $attributes = []): PaymentPackage
    {
        return PaymentPackage::create([
            'code' => 'android', 'name' => 'MasterClass Android', 'price' => 800000, 'type' => 'one_time',
            'entitlements' => ['course_type' => ['android']], 'is_active' => true, 'sort_order' => 1,
            ...$attributes,
        ]);
    }

    private function rule(array $attributes = []): AccessRule
    {
        return AccessRule::create([
            'name' => 'Aturan', 'audience' => 'all', 'benefit' => 'free', 'period_mode' => 'fixed',
            'starts_at' => '2026-12-01 00:00:00', 'ends_at' => '2027-01-01 23:59:59', 'is_active' => true,
            'activated_at' => '2026-12-01 00:00:00', 'offer_renewal' => true,
            ...$attributes,
        ]);
    }

    private function access(User $user, string $type = 'android'): array
    {
        return app(EntitlementService::class)->accessForType($user, $type);
    }

    public function test_kelas_dari_aturan_muncul_di_daftar_kelas_siswa(): void
    {
        $course = Course::factory()->create();
        $user = $this->student();
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/lms/courses')->assertOk()->assertJsonCount(0, 'data');

        $this->rule(['course_types' => ['android']]);

        $this->getJson('/api/v1/lms/courses')->assertOk()->assertJsonPath('data.0.id', $course->id);
    }

    public function test_durasi_tidak_berjalan_sebelum_tanggal_mulai(): void
    {
        $this->rule(['period_mode' => 'duration', 'duration_days' => 30, 'starts_at' => '2027-02-01 00:00:00', 'ends_at' => null]);

        $this->assertFalse($this->access($this->student())['has_access']);
    }

    public function test_admin_membuat_dan_mengubah_paket(): void
    {
        Livewire::actingAs($this->admin)->test(SalesManager::class)
            ->call('newPackage')
            ->set('name', 'iPhone Pro')->set('price', '2000000')->set('originalPrice', '2500000')
            ->set('courseTypes', ['iphone'])
            ->call('savePackage')->assertHasNoErrors();

        $package = PaymentPackage::where('code', 'iphone-pro')->firstOrFail();
        $this->assertSame(['iphone'], $package->courseTypes());

        Livewire::actingAs($this->admin)->test(SalesManager::class)
            ->call('editPackage', $package->id)
            ->set('price', '1800000')->set('accessMode', 'days')->set('accessDays', '365')
            ->call('savePackage')->assertHasNoErrors();

        $this->getJson('/api/v1/payment/packages')->assertOk()
            ->assertJsonPath('data.0.price', '1800000.00')
            ->assertJsonPath('data.0.original_price', '2500000.00')
            ->assertJsonPath('data.0.access_days', 365)
            ->assertJsonPath('data.0.course_types', ['iphone']);
    }

    public function test_harga_coret_harus_lebih_tinggi_dan_kelas_wajib_dipilih(): void
    {
        Livewire::actingAs($this->admin)->test(SalesManager::class)
            ->call('newPackage')
            ->set('name', 'Salah')->set('price', '2000')->set('originalPrice', '1000')
            ->call('savePackage')->assertHasErrors(['originalPrice', 'courseTypes']);
    }

    public function test_paket_bertransaksi_tidak_bisa_dihapus(): void
    {
        $package = $this->package();
        PaymentTransaction::create(['user_id' => $this->student()->id, 'payment_package_id' => $package->id, 'external_reference' => 'X-1', 'amount' => 800000, 'status' => 'pending']);

        Livewire::actingAs($this->admin)->test(SalesManager::class)->call('deletePackage', $package->id);

        $this->assertModelExists($package);
    }

    public function test_aturan_tanggal_tetap_memberi_akses_lalu_menawarkan_perpanjangan(): void
    {
        $user = $this->student();
        $this->assertFalse($this->access($user)['has_access']);
        $this->rule(['course_types' => ['android']]);

        $this->assertTrue($this->access($user)['has_access']);
        $this->assertSame('access_rule', $this->access($user)['reason']);
        $this->assertFalse($this->access($user, 'iphone')['has_access']);

        $this->travelTo('2027-01-02 00:00:01');
        $after = $this->access($user);
        $this->assertFalse($after['has_access']);
        $this->assertSame('expired', $after['state']);
        $this->assertTrue($after['offer_renewal']);
    }

    public function test_aturan_nonaktif_tidak_berlaku(): void
    {
        $this->rule(['is_active' => false]);

        $this->assertFalse($this->access($this->student())['has_access']);
    }

    public function test_durasi_sejak_daftar_hanya_untuk_pengguna_baru(): void
    {
        $old = $this->student(['created_at' => '2026-10-01 00:00:00']);
        $new = $this->student(['created_at' => '2026-12-10 00:00:00']);
        $this->rule(['audience' => 'new_users', 'period_mode' => 'duration', 'duration_days' => 30, 'ends_at' => null]);

        $this->assertFalse($this->access($old)['has_access']);
        $this->assertStringStartsWith('2027-01-09', $this->access($new)['expires_at']);
        $this->travelTo('2027-01-10 00:00:00');
        $this->assertFalse($this->access($new)['has_access']);
    }

    public function test_durasi_sejak_aktif_dihitung_dari_aktivasi(): void
    {
        $user = $this->student(['created_at' => '2025-01-01 00:00:00']);
        $this->rule(['period_mode' => 'duration', 'duration_days' => 30, 'duration_from' => 'activation', 'starts_at' => null, 'ends_at' => null]);

        $this->assertStringStartsWith('2026-12-31', $this->access($user)['expires_at']);
    }

    public function test_beberapa_aturan_memakai_akses_paling_lama_dan_harga_paling_murah(): void
    {
        $user = $this->student();
        $this->rule(['ends_at' => '2026-12-25 23:59:59']);
        $this->rule(['ends_at' => '2027-02-01 23:59:59']);
        $this->assertStringStartsWith('2027-02-01', $this->access($user)['expires_at']);

        $package = $this->package();
        $this->rule(['benefit' => 'percent', 'benefit_value' => 10]);
        $this->rule(['benefit' => 'amount', 'benefit_value' => 150000]);
        $this->assertSame(650000, app(AccessRuleService::class)->bestPrice($user, $package)['price']);
    }

    public function test_diskon_harus_mencakup_seluruh_isi_paket(): void
    {
        $package = $this->package(['code' => 'bundling', 'entitlements' => ['course_type' => ['android', 'iphone']]]);
        $this->rule(['benefit' => 'percent', 'benefit_value' => 50, 'course_types' => ['android']]);

        $this->assertSame(800000, app(AccessRuleService::class)->bestPrice($this->student(), $package)['price']);
    }

    public function test_akses_beli_permanen_tidak_dipotong_aturan(): void
    {
        $user = $this->student();
        app(EntitlementService::class)->grantCourseAccess($user, 'android', null, 'purchase');
        $this->rule(['ends_at' => '2026-12-20 23:59:59']);

        $this->assertNull($this->access($user)['expires_at']);
    }

    public function test_impor_email_alumni_dengan_pratinjau(): void
    {
        $alumni = $this->student(['email' => 'alumni@example.com']);
        $other = $this->student();
        $rule = $this->rule(['name' => 'Alumni Free Premium', 'audience' => 'emails']);

        Livewire::actingAs($this->admin)->test(SalesManager::class)
            ->call('manageEmails', $rule->id)
            ->set('emailText', "ALUMNI@example.com, belum@example.com\nbukan@salah")
            ->call('previewEmails')
            ->assertSet('emailPreview.matched', ['alumni@example.com'])
            ->assertSet('emailPreview.unmatched', ['belum@example.com'])
            ->call('applyEmails');

        $this->assertSame(2, $rule->emails()->count());
        $this->assertTrue($this->access($alumni)['has_access']);
        $this->assertTrue($this->access($alumni, 'iphone')['has_access']);
        $this->assertFalse($this->access($other)['has_access']);
    }

    public function test_transaksi_memakai_harga_diskon_dan_ketentuan_saat_dibeli(): void
    {
        config(['services.midtrans.server_key' => 'test-key']);
        Http::fake(['*' => Http::response(['token' => 't', 'redirect_url' => 'https://example.test'], 201)]);
        $user = $this->student();
        $package = $this->package(['access_days' => 30, 'type' => 'subscription']);
        $this->rule(['benefit' => 'percent', 'benefit_value' => 25]);

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/payment/transactions', ['package_id' => $package->id])
            ->assertCreated()->assertJsonPath('data.amount', 600000);

        $transaction = PaymentTransaction::firstOrFail();
        $package->update(['price' => 999000, 'access_days' => 1]);
        $this->assertSame('600000.00', $transaction->fresh()->amount);
        $this->assertSame(30, $transaction->package_snapshot['access_days']);
    }

    public function test_paket_perpanjangan_hanya_untuk_yang_pernah_punya_akses(): void
    {
        $package = $this->package(['metadata' => ['renewal_only' => true]]);

        $this->actingAs($this->student(), 'sanctum')->postJson('/api/v1/payment/transactions', ['package_id' => $package->id])
            ->assertStatus(422)->assertJsonPath('error.code', 'RENEWAL_NOT_ELIGIBLE');
    }

    private function renewalPackage(): PaymentPackage
    {
        return $this->package([
            'code' => 'perpanjangan-tahunan', 'name' => 'Perpanjangan Tahunan', 'price' => 100000, 'type' => 'subscription', 'access_days' => 365,
            'entitlements' => ['course_type' => ['android', 'iphone', 'premium']], 'metadata' => ['renewal_only' => true],
        ]);
    }

    private function alumni(): User
    {
        $user = $this->student(['email' => 'alumni@example.com']);
        $this->rule(['name' => 'Alumni Free Premium', 'audience' => 'emails'])->emails()->create(['email' => $user->email, 'created_at' => now()]);

        return $user;
    }

    /** Buat transaksi lewat API lalu kirim webhook lunas yang bertanda tangan sah. */
    private function buy(User $user, PaymentPackage $package): PaymentTransaction
    {
        config(['services.midtrans.server_key' => 'test-key']);
        Http::fake(['*' => Http::response(['token' => 't', 'redirect_url' => 'https://example.test'], 201)]);
        $id = $this->actingAs($user, 'sanctum')->postJson('/api/v1/payment/transactions', ['package_id' => $package->id])->assertCreated()->json('data.transaction_id');
        $transaction = PaymentTransaction::findOrFail($id);
        $this->postJson('/api/v1/webhooks/midtrans', [
            'order_id' => $transaction->external_reference, 'status_code' => '200', 'gross_amount' => $transaction->amount, 'transaction_status' => 'settlement',
            'signature_key' => hash('sha512', $transaction->external_reference.'200'.$transaction->amount.'test-key'),
        ])->assertOk();

        return $transaction->fresh();
    }

    /** @return list<string> */
    private function visiblePackages(): array
    {
        return $this->getJson('/api/v1/payment/packages')->assertOk()->json('data.*.code');
    }

    public function test_pengguna_promo_gratis_tidak_bisa_membeli_perpanjangan(): void
    {
        $package = $this->renewalPackage();
        $this->package();
        $this->rule(['offer_renewal' => false]);
        $user = $this->student();
        $this->assertTrue($this->access($user)['has_access']);

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/payment/transactions', ['package_id' => $package->id])
            ->assertStatus(422)->assertJsonPath('error.code', 'RENEWAL_NOT_ELIGIBLE');
        $this->assertSame(['android'], $this->visiblePackages());
        $this->assertDatabaseCount('payment_transactions', 0);
    }

    public function test_kelas_promo_gratis_tetap_tampil_di_daftar_kelas(): void
    {
        $course = Course::factory()->create();
        $this->rule(['offer_renewal' => false]);

        $this->actingAs($this->student(), 'sanctum')->getJson('/api/v1/lms/courses')->assertOk()->assertJsonPath('data.0.id', $course->id);
    }

    public function test_paket_perpanjangan_hanya_tampil_untuk_yang_berhak(): void
    {
        $this->renewalPackage();
        $this->package();
        $alumni = $this->alumni();
        $this->assertSame(['android'], $this->visiblePackages());

        $this->travelTo('2027-01-02 00:00:00');
        $this->actingAs($alumni, 'sanctum');
        $access = $this->access($alumni);
        $this->assertSame(['expired', true], [$access['state'], $access['offer_renewal']]);
        $this->assertEqualsCanonicalizing(['android', 'perpanjangan-tahunan'], $this->visiblePackages());
    }

    /** Tampil di daftar dan bisa dibeli, atau tersembunyi dan ditolak. */
    private function assertRenewal(bool $eligible, User $user, PaymentPackage $package): void
    {
        config(['services.midtrans.server_key' => 'test-key']);
        Http::fake(['*' => Http::response(['token' => 't', 'redirect_url' => 'https://example.test'], 201)]);
        $this->actingAs($user, 'sanctum');
        $this->assertSame($eligible, in_array($package->code, $this->visiblePackages(), true));
        $response = $this->postJson('/api/v1/payment/transactions', ['package_id' => $package->id]);
        $eligible ? $response->assertCreated() : $response->assertStatus(422)->assertJsonPath('error.code', 'RENEWAL_NOT_ELIGIBLE');
    }

    /** @param list<string> $types */
    private function owner(array $types, ?string $ends, string $status = 'active'): User
    {
        $user = $this->student();
        foreach ($types as $type) {
            $user->entitlements()->create(['package_type' => $type, 'status' => $status, 'starts_at' => '2026-01-01 00:00:00', 'expires_at' => $ends, 'source' => 'purchase']);
        }

        return $user;
    }

    public function test_pembeli_permanen_tidak_bisa_membeli_perpanjangan(): void
    {
        $package = $this->renewalPackage();

        $this->assertRenewal(false, $this->owner(['android', 'premium'], null), $package);
        $this->assertRenewal(false, $this->owner(['bundling'], null), $package);
    }

    public function test_pemilik_android_berjangka_tidak_bisa_membeli_perpanjangan_semua_kelas(): void
    {
        $this->assertRenewal(false, $this->owner(['android', 'premium'], '2027-06-01 23:59:59'), $this->renewalPackage());
    }

    public function test_pembeli_yang_sudah_refund_tidak_bisa_membeli_perpanjangan(): void
    {
        $this->assertRenewal(false, $this->owner(['android', 'iphone', 'premium'], '2027-06-01 23:59:59', 'revoked'), $this->renewalPackage());
    }

    public function test_alumni_bisa_membeli_perpanjangan_saat_dan_setelah_masa_gratis(): void
    {
        $alumni = $this->alumni();
        $package = $this->renewalPackage();
        $this->assertRenewal(true, $alumni, $package);
        $this->travelTo('2027-01-02 00:00:00');
        $this->assertRenewal(true, $alumni, $package);
    }

    public function test_perpanjangan_lama_yang_habis_atau_masih_aktif_bisa_diperpanjang_lagi_tanpa_aturan(): void
    {
        $package = $this->renewalPackage();
        $this->assertRenewal(true, $this->owner(['android', 'iphone', 'premium'], '2026-12-01 23:59:59'), $package);
        $this->assertRenewal(true, $this->owner(['android', 'iphone', 'premium'], '2027-06-01 23:59:59'), $package);
        $this->assertRenewal(true, $this->owner(['bundling'], '2026-12-01 23:59:59'), $package);
    }

    public function test_pemilik_android_berjangka_bisa_membeli_perpanjangan_khusus_android(): void
    {
        $package = $this->renewalPackage();
        $package->update(['entitlements' => ['course_type' => ['android', 'premium']]]);
        $this->assertRenewal(true, $this->owner(['android'], '2027-06-01 23:59:59'), $package);

        $package->update(['entitlements' => ['course_type' => ['premium']]]);
        $this->assertRenewal(false, $this->owner(['premium'], '2027-06-01 23:59:59'), $package);
    }

    public function test_perpanjangan_saat_masa_gratis_aktif_tidak_menghapus_sisa_hari(): void
    {
        $alumni = $this->alumni();
        $this->travelTo('2026-12-20 09:00:00');
        $this->buy($alumni, $this->renewalPackage());

        $ends = $alumni->entitlements()->get()->mapWithKeys(fn ($e) => [$e->package_type => $e->expires_at->format('Y-m-d H:i:s')])->all();
        $this->assertEquals(['android' => '2028-01-01 23:59:59', 'iphone' => '2028-01-01 23:59:59', 'premium' => '2028-01-01 23:59:59'], $ends);
    }

    public function test_perpanjangan_kedua_dihitung_dari_akhir_perpanjangan_pertama(): void
    {
        $alumni = $this->alumni();
        $package = $this->renewalPackage();
        $this->buy($alumni, $package);
        $this->travelTo('2027-06-01 09:00:00');
        $this->buy($alumni, $package);

        $this->assertStringStartsWith('2028-12-31T23:59:59', $this->access($alumni, 'iphone')['expires_at']);
        $this->assertSame(1, $alumni->membership()->count());
    }

    /** Kelas 100% selesai: gratis sekarang, terkunci 2 Januari 2027, bayar Rp100.000, terbuka 365 hari, KTA tetap berlaku. */
    public function test_perjalanan_alumni_dari_gratis_sampai_perpanjangan_habis(): void
    {
        $course = Course::factory()->create();
        $lesson = Lesson::factory()->create(['course_id' => $course->id, 'status' => 'published', 'sort_order' => 1]);
        $material = LearningMaterial::factory()->create([
            'lesson_id' => $lesson->id, 'status' => 'published', 'sort_order' => 1, 'material_type' => 'text_content',
            'content_text' => 'Materi', 'is_required' => true, 'quiz_required' => false,
        ]);
        $alumni = $this->alumni();
        $package = $this->renewalPackage();
        MembershipService::createFromPurchase($alumni, ['purchase_type' => 'manual_alumni']);
        $card = $alumni->membership()->sole()->membership_number;
        $assertState = function (bool $open) use ($alumni, $course, $card) {
            $this->assertSame([$open, $open], [$this->access($alumni)['has_access'], $this->access($alumni, 'iphone')['has_access']]);
            $this->assertSame($open, app(LmsHardwareGate::class)->forBase($alumni, $course)['has_access']);
            $this->assertSame($open, $this->actingAs($alumni, 'sanctum')->getJson('/api/v1/app-config')->json('data.vip_whatsapp') !== null);
            $this->assertTrue($alumni->membership()->sole()->isActive());
            $this->get("/membership/verify/{$card}")->assertOk()->assertSee('Seumur Hidup');
        };

        $url = "/api/v1/lms/materials/{$material->id}";
        $hash = $this->actingAs($alumni, 'sanctum')->getJson("{$url}/content")->assertOk()->json('data.source_hash');
        foreach (['reached_end', 'confirm'] as $step) {
            $this->postJson("{$url}/complete", ['step' => $step, 'source_hash' => $hash])->assertOk();
        }
        $assertState(true);

        $this->travelTo('2027-01-02 08:00:00');
        $assertState(false);
        $this->assertTrue($this->access($alumni)['offer_renewal']);
        $this->getJson("{$url}/content")->assertForbidden();

        $this->assertSame('100000.00', $this->buy($alumni, $package)->amount);
        $assertState(true);
        $this->getJson("{$url}/content")->assertOk();

        $this->travelTo('2028-01-02 07:59:59');
        $assertState(true);

        $this->travelTo('2028-01-02 08:00:00');
        $assertState(false);
        $this->assertContains('perpanjangan-tahunan', $this->visiblePackages());
    }

    public function test_seeder_hanya_menawarkan_perpanjangan_untuk_alumni(): void
    {
        $this->seed(AccessRuleSeeder::class);

        $this->assertSame(['Alumni Free Premium'], AccessRule::where('offer_renewal', true)->pluck('name')->all());
    }

    /** Batas K1: ends_at aturan alumni bawaan (1 Januari 2027 23.59.59 WIB) adalah detik akses berakhir, sama seperti expires_at entitlement. */
    public function test_aturan_alumni_bawaan_berakhir_pada_1_januari_2027_pukul_23_59_59_wib(): void
    {
        $this->seed(AccessRuleSeeder::class);
        $rule = AccessRule::where('name', 'Alumni Free Premium')->sole();
        $this->assertFalse($rule->is_active);
        $rule->update(['is_active' => true, 'activated_at' => now()]);
        $alumni = $this->student(['email' => 'alumni@example.com']);
        $rule->emails()->create(['email' => $alumni->email, 'created_at' => now()]);
        $stranger = $this->student();

        $this->travelTo(Carbon::parse('2027-01-01 23:59:58', 'Asia/Jakarta'));
        $this->assertSame([true, true], [$this->access($alumni)['has_access'], $this->access($alumni, 'iphone')['has_access']]);
        $this->assertFalse($this->access($stranger)['has_access']);

        $this->travelTo(Carbon::parse('2027-01-01 23:59:59', 'Asia/Jakarta'));
        $after = $this->access($alumni);
        $this->assertFalse($after['has_access']);
        $this->assertSame('expired', $after['state']);
        $this->assertTrue($after['offer_renewal']);
    }

    public function test_admin_memberi_memperpanjang_dan_mencabut_akses_dengan_catatan_audit(): void
    {
        $course = Course::factory()->create();
        $user = $this->student();
        $page = Livewire::actingAs($this->admin)->test(ClassDetail::class, ['courseId' => $course->id])
            ->set('tab', 'participants')
            ->set('grantEmail', $user->email)->set('grantUntil', '2027-01-31')->set('grantReason', 'Hadiah lomba')
            ->call('grant')->assertHasNoErrors()->assertSee($user->email);
        $entitlement = Entitlement::firstOrFail();
        $this->assertTrue($this->access($user)['has_access']);

        $page->call('editAccess', $entitlement->id)->set('editUntil', '2027-03-01')->set('editReason', 'Tambah waktu')->call('extend')->assertHasNoErrors();
        $this->assertSame('2027-03-01', $entitlement->fresh()->expires_at->format('Y-m-d'));

        $page->call('editAccess', $entitlement->id)->set('editReason', 'Salah orang')->call('revoke');
        $this->assertFalse($this->access($user)['has_access']);
        $this->assertSame(['entitlement.granted', 'entitlement.extended', 'entitlement.revoked'],
            AuditLog::where('action', 'like', 'entitlement.%')->orderBy('id')->pluck('action')->all());
    }

    public function test_akses_manual_membuka_hardware_solution_dengan_masa_yang_sama(): void
    {
        $user = $this->student();
        $grant = fn (string $type) => Livewire::actingAs($this->admin)->test(ClassDetail::class, ['courseId' => Course::factory()->create(['type' => $type])->id])
            ->set('grantEmail', $user->email)->set('grantUntil', '2027-01-31')->set('grantReason', 'Hadiah lomba')
            ->call('grant')->assertHasNoErrors();

        $grant('android');
        $this->assertSame(
            ['android' => '2027-01-31 23:59:59', 'premium' => '2027-01-31 23:59:59'],
            $user->entitlements()->active()->get()->mapWithKeys(fn ($e) => [$e->package_type => $e->expires_at->format('Y-m-d H:i:s')])->all(),
        );
        $this->assertSame($user->entitlements()->where('package_type', 'premium')->sole()->id, AuditLog::sole()->new_values['premium_entitlement_id'] ?? null);

        $grant('hardware_solution');
        $this->assertSame(2, $user->entitlements()->where('package_type', 'premium')->count());
        $this->assertSame(3, $user->entitlements()->count());
    }

    public function test_memperpanjang_dan_mencabut_akses_manual_mengikutkan_premium_pasangannya_saja(): void
    {
        $user = $this->student();
        $course = Course::factory()->create();
        $page = Livewire::actingAs($this->admin)->test(ClassDetail::class, ['courseId' => $course->id])->set('tab', 'participants');
        $grant = function () use ($page, $user): array {
            $page->set('grantEmail', $user->email)->set('grantUntil', '2027-01-31')->set('grantReason', 'Hadiah lomba')->call('grant')->assertHasNoErrors();

            return Entitlement::latest('id')->take(2)->get()->keyBy('package_type')->all();
        };
        $purchased = [];
        foreach (['android', 'premium'] as $type) {
            $purchased[$type] = $user->entitlements()->create(['package_type' => $type, 'status' => 'active', 'expires_at' => '2027-01-31 23:59:59', 'source' => 'purchase', 'transaction_reference' => 'VBAT-X']);
        }
        $first = $grant();
        $second = $grant();
        $state = fn (Entitlement $e) => [$e->fresh()->status, $e->fresh()->expires_at?->format('Y-m-d H:i:s')];
        $untouched = ['active', '2027-01-31 23:59:59'];

        $page->call('editAccess', $first['android']->id)->set('editUntil', '2027-03-01')->set('editReason', 'Tambah waktu')->call('extend')->assertHasNoErrors();
        $this->assertSame(['active', '2027-03-01 23:59:59'], $state($first['android']));
        $this->assertSame(['active', '2027-03-01 23:59:59'], $state($first['premium']));

        $page->call('editAccess', $first['android']->id)->set('editUntil', '')->set('editReason', 'Selamanya')->call('extend')->assertHasNoErrors();
        $this->assertSame(['active', null], $state($first['premium']));

        $page->call('editAccess', $first['android']->id)->set('editReason', 'Salah orang')->call('revoke')->assertHasNoErrors();
        $this->assertSame('revoked', $first['premium']->fresh()->status);
        $this->assertSame($first['premium']->id, AuditLog::where('action', 'entitlement.revoked')->sole()->new_values['premium_entitlement_id'] ?? null);

        $page->call('editAccess', $purchased['android']->id)->set('editReason', 'Dicabut admin')->call('revoke')->assertHasNoErrors();
        $this->assertSame('revoked', $purchased['android']->fresh()->status);
        foreach ([$purchased['premium'], $second['android'], $second['premium']] as $other) {
            $this->assertSame($untouched, $state($other));
        }
    }

    public function test_alasan_wajib_saat_memberi_akses(): void
    {
        $course = Course::factory()->create();

        Livewire::actingAs($this->admin)->test(ClassDetail::class, ['courseId' => $course->id])
            ->set('grantEmail', $this->student()->email)->call('grant')->assertHasErrors('grantReason');
    }

    public function test_kelas_baru_draft_dan_ganti_judul_tidak_mengubah_slug_kode(): void
    {
        Livewire::actingAs($this->admin)->test(ClassDetail::class)
            ->set('title', 'Judul Awal')->set('type', 'android')->set('description', 'Isi')
            ->call('save')->assertHasNoErrors();
        $course = Course::where('title', 'Judul Awal')->firstOrFail();
        $this->assertSame('draft', $course->status);

        Livewire::actingAs($this->admin)->test(ClassDetail::class, ['courseId' => $course->id])
            ->set('title', 'Judul Baru')->call('save')->assertHasNoErrors();

        $fresh = $course->fresh();
        $this->assertSame('Judul Baru', $fresh->title);
        $this->assertSame([$course->slug, $course->code], [$fresh->slug, $fresh->code]);
    }

    public function test_publikasi_menunggu_checklist_lalu_bisa_ditarik_dan_diarsipkan(): void
    {
        $course = Course::factory()->create(['status' => 'draft', 'published_at' => null, 'description' => 'Deskripsi']);
        $page = fn () => Livewire::actingAs($this->admin)->test(ClassDetail::class, ['courseId' => $course->id])->set('tab', 'publish');

        $page()->call('publish')->assertHasErrors('publish');
        $this->assertSame('draft', $course->fresh()->status);

        $lesson = Lesson::factory()->create(['course_id' => $course->id, 'status' => 'published', 'sort_order' => 0]);
        LearningMaterial::factory()->create([
            'lesson_id' => $lesson->id, 'status' => 'published', 'sort_order' => 0,
            'material_type' => 'text_content', 'content_text' => 'Materi', 'is_required' => true, 'quiz_required' => false,
        ]);
        $this->package();

        $page()->call('publish')->assertHasNoErrors();
        $this->assertSame('published', $course->fresh()->status);
        $page()->call('unpublish')->assertHasNoErrors();
        $this->assertSame('draft', $course->fresh()->status);
        $page()->call('archive')->assertHasNoErrors();
        $this->assertSame('archived', $course->fresh()->status);
    }

    public function test_halaman_baru_hanya_untuk_super_admin(): void
    {
        $course = Course::factory()->create();
        foreach (['/admin/sales', '/admin/classes/create', "/admin/classes/{$course->id}"] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk();
            $this->actingAs($this->student())->get($url)->assertForbidden();
            $this->actingAs(User::factory()->create(['role' => 'instructor']))->get($url)->assertForbidden();
        }
        Livewire::actingAs($this->student())->test(SalesManager::class)->assertForbidden();
        Livewire::actingAs($this->student())->test(ClassDetail::class)->assertForbidden();
    }

    public function test_editor_kurikulum_membuka_kelas_dari_tautan(): void
    {
        $course = Course::factory()->create(['title' => 'Kelas Tautan']);

        $this->actingAs($this->admin)->get('/admin/content?course='.$course->id)
            ->assertOk()->assertSee('Kelas Tautan');
    }
}
