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
