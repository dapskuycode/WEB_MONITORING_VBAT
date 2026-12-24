# Rencana Perbaikan & Skema Uji BUG-001 s.d. BUG-019

> **Untuk agen eksekutor:** SUB-SKILL WAJIB: pakai superpowers:subagent-driven-development (disarankan) atau superpowers:executing-plans, task demi task. Langkah memakai checkbox (`- [ ]`). Eksekusi direncanakan dengan model Opus, effort high.

**Tujuan:** Menutup 19 bug di folder `Bugs/` dengan perbaikan akar masalah, masing-masing dibuktikan oleh tes otomatis yang gagal sebelum perbaikan dan lulus sesudahnya, ditambah verifikasi manual/staging untuk hal yang tidak bisa diotomasi.

**Arsitektur:** Otorisasi dipusatkan (Policy Laravel + resolver sponsor tunggal), validasi dipusatkan per domain (aturan media kampanye, aturan akun sponsor, harga), dan aturan bisnis yang berulang diekstrak ke service (completion materi, harga event). Mobile: pool pemutar video global dan halaman materi teks/tautan. Staging diperbaiki lewat hotfix `main` + checklist ops yang butuh persetujuan manusia.

**Tech stack:** Laravel 13, Livewire 4 (Volt single-file `⚡*.blade.php`), Sanctum 4, Fortify, PHPUnit 12 (SQLite in-memory); Flutter (video_player 2.11, visibility_detector 0.4, url_launcher 6.3, go_router).

**Spec:** `Bugs/BUG-001 … BUG-019 *.md` (folder ini). Eksekutor wajib membaca dokumen bug yang dirujuk tiap task.

**Repo & branch:**
- Web: `D:\Projects\VBAT-PONSEL\VBAT-WEBSITE`, buat branch `fix/uat-bugs-2026-12` dari `progress-lms` (HEAD `1e36152`).
- Mobile: `D:\Projects\VBAT-PONSEL\VBAT-MOBILE`, buat branch `fix/uat-bugs-2026-12` dari `progress-lms` (HEAD `a1aeaf8`).
- Hotfix staging (BUG-006): branch `hotfix/bug-006-membership-activate` dari `main` (web).
- Commit UAT `3c0be12` (web) dan `c672f06` (mobile) yang disebut di dokumen bug **tidak ada** di repo lokal. Karena itu setiap task dimulai dengan tes merah di HEAD lokal: tes merah = bug masih ada di kode ini.

---

## Baseline (diukur 13 Des 2026, sebelum perbaikan)

| Suite | Hasil | Catatan |
|---|---|---|
| Web `php artisan test --compact` | 375 tes: 372 lulus, 2 gagal, 1 error | Gagal: `RbacMatrixTest::test_public_route_accessible_to_student` (302, = BUG-005, diperbaiki di Task 10). `GapClosingFeatureTest::sponsors_index_includes_badge_metadata` (URL logo `/storage/...` tanpa `http`; bergantung `APP_URL` di `.env` lokal, di luar cakupan, jangan ubah asersinya). Error: `LmsAccessMediaTest::…symlinks` (`symlink(): Permission denied`, izin Windows, di luar cakupan). |
| Mobile `flutter test` | 98 lulus | — |

**Gate akhir:** web = baseline minus kegagalan BUG-005 plus semua tes baru lulus (sisa 1 gagal APP_URL + 1 error symlink boleh tetap, tidak boleh bertambah). Mobile = semua lulus.

## Global Constraints

- Admin = `role === 'super_admin'` (`User::isSuperAdmin()`). Tidak ada role owner terpisah.
- Pesan untuk pengguna dalam Bahasa Indonesia. Teks yang dipatok spec dipakai verbatim:
  - BUG-004: `Kuis dengan soal studi kasus harus memakai penilaian manual/campuran.`
  - BUG-005: `Akun siswa dipakai di aplikasi VBAT Ponsel`
  - BUG-010: `Email sudah digunakan.`
- Password akun sponsor: `Password::defaults()` (production: min 12 + kompleks; lainnya: min 8). Sama dengan `PasswordValidationRules` Fortify.
- Media kampanye yang diterima: gambar `jpeg, png, webp`; video `mp4, webm`. SVG dan HTML selalu ditolak. Batas ukuran yang ada dipertahankan (media 20 MB, thumbnail 5 MB).
- Harga: `discount_price < price` (ketat). `daily_limit >= 0` (0 = tanpa batas, sesuai `PlacementSelectionService::checkDailyLimit`). `weight` integer `1..100`.
- Endpoint yang dulu mengambil identitas dari `user_id`/`email` payload: identitas **selalu** dari token; field itu diabaikan (bukan ditolak) supaya aplikasi versi lama yang masih mengirimnya tidak rusak.
- Jangan menyentuh staging, database staging, atau menjalankan seeder/command pembersih di data nyata tanpa persetujuan eksplisit pengguna (Task 19).
- Jangan menambah dependency produksi. Dev dependency hanya `video_player_platform_interface` (sudah transitif) untuk fake platform di tes mobile.
- Setiap commit berupa satu kalimat bahasa Inggris `type(scope): message`, tanpa badan dan tanpa trailer co-author.

## Review Focus

1. **Super admin membuka portal sponsor** setelah fallback "Quantum"/`Sponsor::first()` dihapus: halaman harus tetap 200 dan meminta memilih sponsor, bukan error atau diam-diam memakai sponsor lain → tes di Task 4.
2. **Data lama yang melanggar aturan baru** (diskon ≥ harga, limit/bobot negatif, file `.html`/`.svg` sudah terunggah, akun admin/owner yang sudah tergabung): perbaikan validasi tidak membersihkan data ini → command laporan di Task 5 dan query laporan di Task 8, Task 14 mencatat dampak seeder ke staging.
3. **Aplikasi versi lama** masih mengirim `user_id`/`email` ke wishlist: harus tetap berfungsi untuk user pemilik token dan tidak pernah bertindak atas user lain → tes `token_user_wins_over_payload_identity` di Task 2.
4. **Isi materi teks/tautan diubah admin setelah siswa menyelesaikannya**: status selesai lama tidak boleh dipakai untuk konten baru (konsisten dengan PDF) → tes `content_change_requires_completion_again` di Task 12.
5. **Kartu video dilepas dari tree saat masih aktif** (pindah halaman, slider rebuild): controller harus dilepas dari pool, tidak bocor → tes `disposing_active_preview_releases_pool_slot` di Task 16.

---

## Matriks Skema Uji (ringkasan bukti per bug)

Setiap bug dianggap **fixed** hanya bila semua tes otomatisnya lulus dan langkah manualnya (bila ada) dicentang di Task 20. Status di dokumen bug diubah ke `fixed` oleh eksekutor; `verified` hanya diberikan QA setelah uji ulang di staging.

| Bug | Sev | Task | Tes otomatis (file::nama) | Uji manual / staging |
|---|---|---|---|---|
| 001 | kritis | 1, 15 | `Api/SponsorAuthorizationTest`: student_cannot_create/update/delete_sponsor, sponsor_can_update_own_profile, sponsor_cannot_update_other_sponsor, sponsor_cannot_change_tier_or_frequency_fields, admin_can_create_update_delete_with_tier; `Api/ApiWriteRouteAuthorizationAuditTest`: every_authenticated_write_route_is_classified | Ulang langkah reproduksi BUG-001 di staging dengan akun siswa → 403 |
| 002 | tinggi | 16 | `video_preview_pool_test.dart`: pool_keeps_at_most_one_active_controller; `video_preview_widget_test.dart`: offscreen_previews_never_create_controller, scrolling_out_of_view_disposes_controller, disposing_active_preview_releases_pool_slot | HP fisik RAM 3–4 GB: diamkan Beranda 5 menit, tidak crash; `adb shell dumpsys meminfo <pkg>` tidak naik terus |
| 003 | tinggi | 12, 17 | `Api/LmsMaterialCompletionTest`: text_material_completes_after_reached_end_and_confirm, confirm_without_reached_end_is_rejected, link_material_completes, locked_material_cannot_be_completed, completion_unlocks_attached_quiz_and_reaches_100_percent, content_change_requires_completion_again, student_without_entitlement_gets_403; mobile `material_text_page_test.dart`: completion_button_disabled_until_scrolled_to_end, link_open_marks_reached_end_then_confirm_completes; `student_courses_test.dart`: text_and_link_materials_are_openable | Siswa uji: kelas berisi materi teks + tautan wajib + kuis → progres 100%, kuis terbuka |
| 004 | sedang | 11 | `Admin/QuizGradingModeValidationTest`: auto_quiz_rejects_case_study_question, cannot_switch_quiz_with_case_study_to_auto, manual_and_hybrid_accept_case_study, api_update_and_add_question_enforce_rule | Ulang Q03 di admin web → pesan validasi |
| 005 | sedang | 10 | `StudentWebLandingTest`: student_login_redirects_to_student_app_page, student_app_page_shows_message_and_logout, student_visiting_root_or_home_lands_on_student_app, admin_sponsor_instructor_redirects_unchanged; `RbacMatrixTest::test_public_route_accessible_to_student` (diperbarui) | Login siswa di web staging |
| 006 | kritis | 3, 19 | `Api/MembershipActivationTest`: guest_gets_401, authenticated_gets_409_and_nothing_changes, payload_user_id_and_email_are_ignored (di `progress-lms` dan di branch hotfix `main`) | `curl` tanpa token ke staging → 401; `APP_DEBUG=false` (404 tanpa stack trace); audit log akses; pemulihan user ID 9 |
| 007 | tinggi | 4 | `Sponsor/CurrentSponsorTest` (unit resolver); `Sponsor/SponsorPortalWithoutProfileTest`: sponsor_without_profile_sees_notice_and_cannot_mutate (per 8 komponen), sponsor_only_touches_own_records, super_admin_must_pick_sponsor, super_admin_with_sponsor_id_manages_that_sponsor; `Api/SponsorProductApiTest::user_without_sponsor_gets_403_on_store` | Akun sponsor tanpa profil di staging |
| 008 | tinggi | 5 | `Sponsor/CampaignMediaUploadTest`: html_media_is_rejected (per 5 komponen kampanye), svg_media_is_rejected, allowed_image_and_video_are_accepted, stored_name_is_random_with_mime_extension; `Console/PurgeUnsafeCampaignMediaTest`: dry_run_lists_without_deleting, delete_removes_file_and_rejects_campaign | Header `/storage` staging: `nosniff`; file `.html` lama dihapus (setelah persetujuan) |
| 009 | sedang | 6 | `Sponsor/CampaignReReviewTest`: editing_link_of_approved_campaign_resets_to_pending, editing_media_or_title_resets_to_pending, editing_only_dates_keeps_approved, pending_campaign_disappears_from_public_banners, resubmission_is_recorded | — |
| 010 | sedang | 7 | `Admin/SponsorAccountValidationTest`: duplicate_email_shows_validation_error_not_500 | — |
| 011 | sedang | 7 | `Admin/SponsorAccountValidationTest`: invalid_email_rejected, short_password_rejected, account_checkbox_requires_email_and_password, user_and_sponsor_created_atomically | — |
| 012 | rendah | 8 | `Sponsor/PriceAndLimitValidationTest`: discount_must_be_below_price (Volt sponsor & admin & API store), negative_daily_limit_rejected, weight_below_1_rejected, zero_daily_limit_allowed | — |
| 013 | rendah | 13 | `Api/ProductEventPriceTest`: product_in_active_event_exposes_event_price_and_period, product_outside_event_has_null_event_fields, expired_event_not_applied; tes lama `CampaignApi`/`EventPublishAndMultiEventTest` tetap lulus | — |
| 014 | rendah | 14 | `Seeders/LegacyDataSeederTest`: creates_separate_admin_and_owner_accounts, both_documented_passwords_work | — |
| 015 | tinggi | 2, 18 | `Api/WishlistTrackerIdentityTest`: guest_cannot_read_or_toggle_wishlist, token_user_wins_over_payload_identity, no_fallback_to_user_1, track_ignores_payload_identity; mobile `analytics_tracker_test.dart`: payload_has_no_user_id_or_email | — |
| 016 | kritis | 1 | `Api/SponsorAuthorizationTest`: student_cannot_upload_logo_or_cobranding, sponsor_can_upload_own_logo, sponsor_cannot_upload_other_logo | — |
| 017 | rendah | 9 | `Api/ErrorResponseLeakTest`: sponsor_and_product_500_do_not_expose_exception_text | — |
| 018 | sedang | 5 | `Api/PublicMediaSvgTest`: svg_from_public_disk_returns_404, svg_from_public_assets_still_served, response_has_sandbox_csp | — |
| 019 | rendah | 8 | `Api/SponsorProductApiTest`: update_discount_only_compares_with_stored_price, update_discount_not_below_stored_price_rejected | — |

Perintah per file: `php artisan test --compact --filter=<NamaKelas>` (web), `flutter test test/<file>.dart` (mobile).

---

## Peta File

**Web — baru**
- `app/Policies/SponsorPolicy.php` — otorisasi tulis sponsor (BUG-001/016).
- `app/Support/CurrentSponsor.php` — satu-satunya cara portal sponsor menentukan sponsor aktif (BUG-007).
- `app/Support/CampaignMediaRules.php` — aturan validasi media/thumbnail kampanye (BUG-008).
- `app/Console/Commands/PurgeUnsafeCampaignMedia.php` — laporan/pembersihan file unggahan berbahaya (BUG-008).
- `app/Services/LmsMaterialCompletionService.php`, `app/Http/Controllers/Api/LmsMaterialCompletionController.php` (BUG-003).
- `app/Services/ProductPricingService.php` (BUG-013).
- `resources/views/pages/student-app.blade.php` (BUG-005).
- Tes sesuai Matriks.

**Web — ubah**
- `routes/api.php`, `routes/web.php`, `app/Http/Controllers/Api/{SponsorApiController,SponsorProductApiController,TrackerApiController,PublicMediaController,QuizApiController,CampaignApiController,EventApiController}.php`, `app/Http/Responses/LoginResponse.php`, `app/Services/{LmsProgressService,QuizDefinitionService}.php`, `app/Livewire/QuizManager.php`, `app/Models/Campaign.php`, 8 komponen `resources/views/components/sponsor/⚡*.blade.php`, `resources/views/components/admin/⚡{sponsor-manager,product-manager,campaign-moderation}.blade.php`, `database/seeders/LegacyDataSeeder.php`, `config/services.php`, `tests/Feature/RbacMatrixTest.php`, `STAGING_TEST_ACCOUNTS.md`, `deployment-runbook.md`, `API_CONTRACT.md`.

**Mobile — baru/ubah**
- Baru: `lib/core/widgets/video_preview_pool.dart`, `lib/features/belajar/data/repositories/material_completion_repository.dart`, `lib/features/belajar/presentation/pages/material_text_page.dart`, `lib/features/belajar/presentation/widgets/material_completion_bar.dart`, `test/support/fake_video_player_platform.dart`.
- Ubah: `lib/core/widgets/video_preview_widget.dart`, `lib/features/belajar/data/repositories/course_repository_impl.dart`, `lib/features/belajar/presentation/pages/course_syllabus_page.dart`, `lib/core/routes/app_router.dart` (bila perlu rute baru), `lib/core/utils/analytics_tracker.dart`, `pubspec.yaml` (dev_dependency).

---

## Fase A — Web (VBAT-WEBSITE), urut prioritas severity

### Task 0: Persiapan

- [ ] **Step 1:** `git -C VBAT-WEBSITE switch -c fix/uat-bugs-2026-12 progress-lms` dan sama untuk VBAT-MOBILE. Jangan ikut-commit file untracked yang sudah ada (`.codex/`, `.github/agents/`, dll.) maupun perubahan `skills-lock.json` / file generated plugin mobile.
- [ ] **Step 2:** Jalankan baseline: `php artisan test --compact` dan `flutter test`. Expected: sama dengan tabel Baseline. Bila berbeda, catat dan laporkan sebelum lanjut.

### Task 1: SponsorPolicy — BUG-001 + BUG-016 (kritis)

**Files:** Create `app/Policies/SponsorPolicy.php`; Modify `app/Http/Controllers/Api/SponsorApiController.php` (`store`, `update`, `destroy`, `uploadLogo`, `uploadCoBranding`); Test `tests/Feature/Api/SponsorAuthorizationTest.php`.

**Interfaces — Produces:**
- `SponsorPolicy::create(User $user): bool` — admin saja.
- `SponsorPolicy::update(User $user, Sponsor $sponsor): bool` — admin, atau `$user->isSponsor() && $sponsor->user_id === $user->id`.
- `SponsorPolicy::delete(User $user, Sponsor $sponsor): bool` — admin saja.
- `SponsorPolicy::uploadMedia(User $user, Sponsor $sponsor): bool` — sama dengan `update`.
- Konstanta `SponsorPolicy::ADMIN_ONLY_FIELDS = ['user_id','slug','tier_slug','weight','is_active','start_date','end_date']`.

- [ ] **Step 1: Tulis tes gagal.** Setup: `SponsorTierSeeder`, user `student`, user `sponsor` pemilik sponsor A, sponsor B milik user lain (tier diamond), user `super_admin`; pakai `Sanctum::actingAs`.

```php
public function test_student_cannot_create_update_delete_sponsor(): void {
    Sanctum::actingAs($this->student);
    $this->postJson('/api/v1/sponsors', ['name'=>'X','slug'=>'x','tier_slug'=>'diamond'])->assertForbidden();
    $this->putJson("/api/v1/sponsors/{$this->b->id}", ['name'=>'Hacked'])->assertForbidden();
    $this->deleteJson("/api/v1/sponsors/{$this->b->id}")->assertForbidden();
    $this->assertDatabaseMissing('sponsors', ['slug'=>'x']);
    $this->assertSame($this->b->name, $this->b->fresh()->name);
    $this->assertNull($this->b->fresh()->deleted_at);
}
public function test_sponsor_can_update_own_profile(): void   // PUT A {description:'baru'} → 200, tersimpan
public function test_sponsor_cannot_update_other_sponsor(): void // PUT B → 403, tidak berubah
public function test_sponsor_cannot_change_tier_or_frequency_fields(): void {
    Sanctum::actingAs($this->sponsorUser);
    foreach (['tier_slug'=>'diamond','weight'=>99,'is_active'=>false,'user_id'=>$this->student->id] as $f=>$v) {
        $this->putJson("/api/v1/sponsors/{$this->a->id}", [$f=>$v])->assertUnprocessable()->assertJsonValidationErrors($f);
    }
    $this->assertSame('gold', $this->a->fresh()->tier);
}
public function test_admin_can_create_update_delete_with_tier(): void // 201 / 200 / 200, tier_slug diamond tersimpan
public function test_student_cannot_upload_logo_or_cobranding(): void {
    Storage::fake('public'); Sanctum::actingAs($this->student);
    $this->postJson("/api/v1/sponsors/{$this->b->id}/logo", ['logo'=>UploadedFile::fake()->image('l.png')])->assertForbidden();
    $this->postJson("/api/v1/sponsors/{$this->b->id}/co-branding", ['header_banner'=>UploadedFile::fake()->image('h.png')])->assertForbidden();
    $this->assertSame($this->b->logo_path, $this->b->fresh()->logo_path);
}
public function test_sponsor_can_upload_own_logo(): void      // 200, file ada di disk
public function test_sponsor_cannot_upload_other_logo(): void // 403
```

- [ ] **Step 2:** `php artisan test --compact --filter=SponsorAuthorizationTest` → FAIL (student mendapat 201/200).
- [ ] **Step 3: Implementasi.** Policy auto-discovered (`App\Policies\SponsorPolicy` ↔ `App\Models\Sponsor`). Di controller panggil `Gate::authorize(...)` di awal tiap method tulis (sebelum validasi); `AuthorizationException` otomatis jadi JSON 403. Untuk non-admin, tambahkan `'prohibited'` ke setiap field di `ADMIN_ONLY_FIELDS` pada aturan `update`. Hapus cek manual lama di `uploadLogo`. Simpan file dengan `->store('<dir>', 'public')` (nama acak, ekstensi dari MIME) menggantikan `storeAs(... getClientOriginalExtension())` di `uploadLogo` dan `uploadCoBranding`; tambah `'mimetypes:image/jpeg,image/png,image/webp'` di samping `mimes` yang ada.
- [ ] **Step 4:** Tes filter di atas → PASS; lalu `--filter=SponsorApiTest` dan `--filter=GapClosingFeatureTest` → tidak ada regresi baru (lihat Baseline).
- [ ] **Step 5:** Commit `fix(sponsor): enforce SponsorPolicy on sponsor write and media routes (BUG-001, BUG-016)`.

### Task 2: Identitas wishlist & tracker dari token — BUG-015 (backend)

**Files:** Modify `routes/api.php:62-64`, `app/Http/Controllers/Api/TrackerApiController.php`; Test `tests/Feature/Api/WishlistTrackerIdentityTest.php`.

- [ ] **Step 1: Tes gagal.**

```php
public function test_guest_cannot_read_or_toggle_wishlist(): void {
    $this->getJson('/api/v1/wishlist/user?user_id='.$this->victim->id)->assertUnauthorized();
    $this->postJson('/api/v1/wishlist/toggle', ['product_id'=>$this->product->id,'email'=>$this->victim->email])->assertUnauthorized();
    $this->assertDatabaseCount('user_wishlists', 0);
}
public function test_token_user_wins_over_payload_identity(): void {
    Sanctum::actingAs($this->attacker);
    $this->postJson('/api/v1/wishlist/toggle', ['product_id'=>$this->product->id,'user_id'=>$this->victim->id,'email'=>$this->victim->email])->assertOk();
    $this->assertDatabaseHas('user_wishlists', ['user_id'=>$this->attacker->id]);
    $this->assertDatabaseMissing('user_wishlists', ['user_id'=>$this->victim->id]);
    $this->getJson('/api/v1/wishlist/user?user_id='.$this->victim->id)->assertOk()->assertJsonCount(1, 'data'); // milik attacker sendiri
}
public function test_no_fallback_to_user_1(): void       // tidak ada baris wishlist user_id=1 setelah request apa pun
public function test_track_ignores_payload_identity(): void {
    $this->postJson('/api/v1/track', ['event_type'=>'click','product_id'=>$this->product->id,'user_id'=>$this->victim->id])->assertOk();
    $this->assertDatabaseHas('campaign_logs', ['user_id'=>null,'event_type'=>'click']);
}
```

- [ ] **Step 2:** Jalankan → FAIL.
- [ ] **Step 3:** Pindahkan `wishlist/toggle` dan `wishlist/user` ke dalam group `auth:sanctum`. `/track` tetap publik. Di ketiga method, `$userId = $request->user('sanctum')?->id;` — hapus seluruh resolusi dari `user_id`/`email` dan fallback `?? 1`. Hapus `user_id`/`email` dari aturan validasi (field ekstra diabaikan, sesuai Global Constraints).
- [ ] **Step 4:** PASS + `--filter=AnalyticsApiTest` tidak regresi.
- [ ] **Step 5:** Commit `fix(api): derive wishlist/tracker identity from token only (BUG-015)`.

### Task 3: Regresi membership activate + hotfix `main` — BUG-006 (kode)

**Files:** Test `tests/Feature/Api/MembershipActivationTest.php` (di `fix/uat-bugs-2026-12`, lalu disalin ke hotfix); Modify di branch hotfix: `routes/api.php` (route activate), `app/Http/Controllers/Api/MembershipController.php::activate`.

- [ ] **Step 1: Tes (di progress-lms sudah harus lulus; ini penjaga regresi).**

```php
public function test_guest_gets_401(): void {
    $this->postJson('/api/v1/membership/activate', ['package'=>'android'])->assertUnauthorized();
    $this->assertDatabaseCount('memberships', 0);
}
public function test_authenticated_gets_409_and_nothing_changes(): void {
    Sanctum::actingAs($this->student);
    $this->postJson('/api/v1/membership/activate', ['package'=>'android'])
        ->assertStatus(409)->assertJsonPath('error.code', 'PURCHASE_VERIFICATION_REQUIRED');
    $this->assertDatabaseCount('memberships', 0);
    $this->assertDatabaseCount('entitlements', 0);
}
public function test_payload_user_id_and_email_are_ignored(): void // user lain di payload → 409, membership user lain tidak tersentuh
```

- [ ] **Step 2:** `--filter=MembershipActivationTest` di branch fix → PASS (sudah ditutup di progress-lms). Commit `test(membership): guard activate endpoint against regression (BUG-006)`.
- [ ] **Step 3: Hotfix main.** `git switch -c hotfix/bug-006-membership-activate main`. Salin tes; jalankan → FAIL (main mengembalikan 2xx dan menimpa user student pertama). Terapkan perubahan minimal: route `->middleware('auth:sanctum')` dan isi `activate()` menjadi respons 409 `PURCHASE_VERIFICATION_REQUIRED` persis seperti `progress-lms`. Jalankan → PASS, lalu suite penuh di main tanpa regresi baru. Commit `fix(membership): close unauthenticated activate endpoint (BUG-006)`. **Jangan push/deploy** — itu Task 19.
- [ ] **Step 4:** Kembali ke `fix/uat-bugs-2026-12`.

### Task 4: Resolver sponsor tunggal di portal — BUG-007

**Files:** Create `app/Support/CurrentSponsor.php`; Modify 8 komponen `resources/views/components/sponsor/⚡sponsor-{dashboard,products,campaigns,hero-slider,horizontal-slider,card-slider,popup-ad,notifications}.blade.php`; Tests `tests/Unit/CurrentSponsorTest.php`, `tests/Feature/Sponsor/SponsorPortalWithoutProfileTest.php`, tambah satu tes di `tests/Feature/Api/SponsorProductApiTest.php`.

**Interfaces — Produces:**
- `CurrentSponsor::resolve(?User $user, int|string|null $requestedSponsorId = null): ?Sponsor` — sponsor role → `$user->sponsor` (boleh null); super_admin → `Sponsor::find($requestedSponsorId)` atau null; role lain → null. **Tidak pernah** `Sponsor::first()` atau pencarian nama.

- [ ] **Step 1: Tes unit resolver** (4 kasus di atas, termasuk super_admin tanpa id → null, sponsor tanpa profil → null walau sponsor lain ada).
- [ ] **Step 2: Tes fitur** dengan `Livewire::actingAs(...)->test('sponsor.sponsor-products')` dst.:
  - `test_sponsor_without_profile_sees_notice_and_cannot_mutate` — data provider 8 komponen; render menampilkan teks `Profil sponsor Anda belum lengkap. Hubungi admin VBAT.`; memanggil aksi tulis tiap komponen (`save`/`submit`/`deleteProduct`/`deleteCampaign`/dll.) → `assertForbidden()`; jumlah baris `sponsor_products`/`campaigns`/`push_notifications` milik sponsor pertama tidak berubah.
  - `test_sponsor_only_touches_own_records` — `deleteProduct($idMilikSponsorLain)` → 404 (pola `where('sponsor_id', …)->findOrFail` dipertahankan).
  - `test_super_admin_must_pick_sponsor` — tanpa `sponsor_id`: render 200, teks `Pilih sponsor untuk dikelola`, aksi tulis 403.
  - `test_super_admin_with_sponsor_id_manages_that_sponsor` — `->withQueryParams(['sponsor_id'=>$b->id])` → produk tersimpan dengan `sponsor_id = $b->id`.
  - Di `SponsorProductApiTest`: `test_user_without_sponsor_gets_403_on_store` (API sudah benar; penjaga regresi).
- [ ] **Step 3:** Jalankan → FAIL.
- [ ] **Step 4: Implementasi.** Tiap komponen: tambah `#[Url(as: 'sponsor_id')] public $sponsorId = null;`, ganti blok penentuan sponsor di `loadData()`/`mount()` dengan `CurrentSponsor::resolve(Auth::user(), $this->sponsorId)`. Tambah helper privat `ownedSponsor(): Sponsor` yang me-resolve ulang dari server (bukan dari properti publik) dan `abort(403)` bila null; panggil di awal setiap aksi tulis menggantikan `if (!$this->sponsor) return;`. Tampilkan notice di template bila sponsor null (teks persis di Step 2; untuk super_admin tampilkan dropdown sponsor yang mengubah `sponsorId`).
- [ ] **Step 5:** PASS; lalu `--filter="RbacMatrixTest|SponsorDashboardTest|VbatFeaturesTest|SidebarRoleSeparationTest|SponsorQuotaManagementTest|CampaignModerationFlowTest"` tanpa regresi baru. Tes lama yang mengandalkan default "Quantum" untuk super admin: perbarui agar memakai `sponsor_id` — catat di pesan commit.
- [ ] **Step 6:** Commit `fix(sponsor-portal): resolve sponsor from owner only, drop Sponsor::first fallback (BUG-007)`.

### Task 5: Validasi media kampanye, proxy SVG, pembersihan — BUG-008 + BUG-018

**Files:** Create `app/Support/CampaignMediaRules.php`, `app/Console/Commands/PurgeUnsafeCampaignMedia.php`; Modify komponen sponsor `⚡sponsor-{campaigns,hero-slider,horizontal-slider,card-slider,popup-ad}.blade.php`, `⚡sponsor-dashboard.blade.php` (header/logo), `app/Http/Controllers/Api/PublicMediaController.php`, `deployment-runbook.md`; Tests `tests/Feature/Sponsor/CampaignMediaUploadTest.php`, `tests/Feature/Console/PurgeUnsafeCampaignMediaTest.php`, `tests/Feature/Api/PublicMediaSvgTest.php`.

**Interfaces — Produces:**
- `CampaignMediaRules::media(bool $required): array` → `[$required?'required':'nullable','file','max:20480','mimes:jpg,jpeg,png,webp,mp4,webm','mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/webm']`
- `CampaignMediaRules::thumbnail(): array` → `['nullable','image','max:5120','mimes:jpg,jpeg,png,webp','mimetypes:image/jpeg,image/png,image/webp']`
- `CampaignMediaRules::isVideo(UploadedFile $f): bool` — dari MIME server (`getMimeType()`), bukan ekstensi klien.
- Artisan `campaigns:purge-unsafe-media {--delete}`.

- [ ] **Step 1: Tes gagal.**
  - `test_html_media_is_rejected` (data provider 5 komponen): `UploadedFile::fake()->createWithContent('x.html', '<script>alert(1)</script>')` → `assertHasErrors('mediaFile')`, `Storage::disk('public')->allFiles()` kosong, tidak ada baris `campaigns` baru.
  - `test_svg_media_is_rejected`: `createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')` → error.
  - `test_allowed_image_and_video_are_accepted`: `image('b.png')` → `media_type='image'`; `create('v.mp4', 100, 'video/mp4')` → `media_type='video'`.
  - `test_stored_name_is_random_with_mime_extension`: path tersimpan tidak mengandung nama asli, berakhiran `.png`.
  - `PurgeUnsafeCampaignMediaTest`: taruh `campaigns/hero/evil.html` di disk fake + campaign merujuknya. `test_dry_run_lists_without_deleting` → output memuat path, file masih ada. `test_delete_removes_file_and_rejects_campaign` → `--delete`: file hilang, campaign `status='rejected'`, `rejection_reason` terisi.
  - `PublicMediaSvgTest`: `test_svg_from_public_disk_returns_404` (`GET /api/v1/storage/campaigns/x.svg` → 404); `test_svg_from_public_assets_still_served` (svg di `public_path()` milik repo, mis. tulis file sementara di `public/` dalam tes lalu hapus → 200); `test_response_has_sandbox_csp` (gambar PNG → header `Content-Security-Policy` memuat `sandbox`).
- [ ] **Step 2:** Jalankan → FAIL.
- [ ] **Step 3: Implementasi.** Ganti aturan `mediaFile`/`thumbnailFile` di 5 komponen dengan `CampaignMediaRules`; ganti deteksi video berbasis ekstensi dengan `isVideo()`; tetap `->store(...)` (sudah nama acak). Di `PublicMediaController::serve`: hitung allowlist MIME tanpa `image/svg+xml` untuk file dari disk `public`; izinkan SVG hanya untuk cabang `public_path()`; tambah header `Content-Security-Policy: default-src 'none'; img-src 'self' data:; style-src 'unsafe-inline'; sandbox`. Command: iterasi `Storage::disk('public')->allFiles('campaigns')`, MIME via `mime_content_type`, file di luar allowlist dilaporkan (tabel path + campaign id); dengan `--delete` hapus file dan set campaign terkait `rejected` + `rejection_reason = 'Media dihapus: tipe berkas tidak diizinkan.'`.
- [ ] **Step 4:** Tambah di `deployment-runbook.md` bagian "Header /storage" untuk nginx: `location /storage/ { add_header X-Content-Type-Options nosniff; add_header Content-Security-Policy "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; sandbox"; location ~* \.(html?|svg|xml|js)$ { return 404; } }` dan perintah dry-run command.
- [ ] **Step 5:** PASS + `--filter="SponsorAdvancedFeaturesTest|CampaignModerationFlowTest|LmsAccessMediaTest"` tanpa regresi baru.
- [ ] **Step 6:** Commit `fix(upload): restrict campaign media types, block user SVG in proxy, add purge command (BUG-008, BUG-018)`.

### Task 6: Review ulang saat konten kampanye berubah — BUG-009

**Files:** Modify `app/Models/Campaign.php`, 4 komponen sponsor slider/popup (`submit()` cabang edit); Test `tests/Feature/Sponsor/CampaignReReviewTest.php`.

**Interfaces — Produces:**
- `Campaign::CONTENT_FIELDS = ['title','media_path','media_type','thumbnail_path','target_url','description']`
- `Campaign::markForReReviewIfContentChanged(): bool` — dipanggil setelah `fill()` dan sebelum `save()`; bila status `approved`/`active` dan ada field konten yang `isDirty`, set `status='pending'`, `rejection_reason=null`, kembalikan true.

- [ ] **Step 1: Tes gagal** (Livewire `sponsor.sponsor-hero-slider`, campaign approved milik sponsor):
  - `test_editing_link_of_approved_campaign_resets_to_pending` — `editCampaign($id)`, `set('target_url','https://lain.example')`, `call('submit')` → `status === 'pending'`.
  - `test_editing_media_or_title_resets_to_pending`.
  - `test_editing_only_dates_keeps_approved` — ubah `end_date` saja → tetap `approved`.
  - `test_pending_campaign_disappears_from_public_banners` — setelah edit link, `GET /api/v1/banners/hero` tidak memuat id campaign.
  - `test_resubmission_is_recorded` — ada baris `admin_notifications` bertipe `campaign.resubmitted` untuk campaign itu.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Di 4 komponen, ganti `$camp->update($data)` dengan `$camp->fill($data); $reset = $camp->markForReReviewIfContentChanged(); $camp->save();`; bila `$reset`, panggil `AdminNotificationService::notify(type: 'campaign.resubmitted', …)` dan tampilkan pesan `Perubahan dikirim ulang dan menunggu persetujuan admin.`. Edit dari admin (`campaign-moderation`) tidak memakai method ini.
- [ ] **Step 4:** PASS + `--filter=CampaignModerationFlowTest`.
- [ ] **Step 5:** Commit `fix(campaign): send approved campaigns back to review when content changes (BUG-009)`.

### Task 7: Validasi akun sponsor di admin — BUG-010 + BUG-011

**Files:** Modify `resources/views/components/admin/⚡sponsor-manager.blade.php::save()`; Test `tests/Feature/Admin/SponsorAccountValidationTest.php` (`Livewire::actingAs($admin)->test('admin.sponsor-manager')`).

- [ ] **Step 1: Tes gagal.**
  - `test_duplicate_email_shows_validation_error_not_500` — email user yang sudah ada → `assertHasErrors(['userEmail'=>'unique'])`, pesan `Email sudah digunakan.`, jumlah `users` dan `sponsors` tidak berubah.
  - `test_invalid_email_rejected` — `abc` → error `userEmail`.
  - `test_short_password_rejected` — `1` → error `userPassword`.
  - `test_account_checkbox_requires_email_and_password` — `createUserAccount=true`, email kosong → error (sebelumnya diam-diam tanpa akun).
  - `test_user_and_sponsor_created_atomically` — data valid → 1 user role sponsor + 1 sponsor dengan `user_id` = user itu.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Saat membuat baru dan `createUserAccount` true, tambah aturan `'userEmail' => ['required','email','max:255','unique:users,email']`, `'userPassword' => ['required', Password::defaults()]`; `'contact_email' => ['nullable','email']`. Pesan kustom `userEmail.unique` = `Email sudah digunakan.`. Bungkus pembuatan user + sponsor dalam `DB::transaction`.
- [ ] **Step 4:** PASS + `--filter="SponsorTierMatrixTest|AdminHierarchyAndGenderSanitationTest"`.
- [ ] **Step 5:** Commit `fix(admin-sponsor): validate sponsor account email/password and create atomically (BUG-010, BUG-011)`.

> Catatan untuk PO (tidak dikerjakan): registrasi siswa API (`AuthApiController::register`) masih `min:6`, beda dengan aturan akun lain. Putuskan apakah diselaraskan.

### Task 8: Validasi harga, limit, bobot — BUG-012 + BUG-019

**Files:** Modify `⚡sponsor-products.blade.php`, `⚡product-manager.blade.php` (admin), `⚡campaign-moderation.blade.php::saveLimits`, `app/Http/Controllers/Api/SponsorProductApiController.php::update`; Tests `tests/Feature/Sponsor/PriceAndLimitValidationTest.php`, tambah ke `tests/Feature/Api/SponsorProductApiTest.php`.

- [ ] **Step 1: Tes gagal.**
  - `test_discount_must_be_below_price` — data provider: Volt sponsor-products, Volt admin product-manager, API `POST /api/v1/products`; `price=100000, discount_price=150000` → error `discount_price`; juga `discount_price=100000` (sama) → error.
  - `test_negative_daily_limit_rejected` — `campaign-moderation`: `editLimits($id)`, `newLimit=-5` → error `newLimit`, nilai DB tidak berubah.
  - `test_weight_below_1_rejected` — `newWeight=-1` dan `0` → error `newWeight`.
  - `test_zero_daily_limit_allowed` — `newLimit=0` → tersimpan.
  - `test_update_discount_only_compares_with_stored_price` (BUG-019) — produk `price=100000`, `PUT {discount_price:50000}` sebagai pemilik → 200.
  - `test_update_discount_not_below_stored_price_rejected` — `PUT {discount_price:120000}` → 422.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Volt: `'discount_price' => 'nullable|numeric|min:0|lt:price'`. `saveLimits`: `validate(['newLimit'=>'required|integer|min:0','newWeight'=>'required|integer|min:1|max:100'])`. API update: ganti `lt:price` dengan closure yang membandingkan ke `$request->input('price', $product->price)`.
- [ ] **Step 4:** Tambah di deskripsi PR query laporan data lama (dijalankan manual dengan persetujuan): `select id from sponsor_products where discount_price is not null and discount_price >= price;` dan `select id from campaigns where daily_limit < 0 or weight < 1;`.
- [ ] **Step 5:** PASS + `--filter="SponsorProductApiTest|SponsorDashboardTest|CampaignModerationFlowTest"`.
- [ ] **Step 6:** Commit `fix(validation): discount below price, non-negative limits, weight >= 1 (BUG-012, BUG-019)`.

### Task 9: Jangan bocorkan pesan exception — BUG-017

**Files:** Modify `SponsorApiController.php`, `SponsorProductApiController.php` (semua `catch`); Test `tests/Feature/Api/ErrorResponseLeakTest.php`.

- [ ] **Step 1: Tes gagal.**

```php
public function test_sponsor_and_product_500_do_not_expose_exception_text(): void {
    Sponsor::creating(fn () => throw new \RuntimeException('SQLSTATE[23000] secret_column'));
    Sanctum::actingAs($this->admin);
    $r = $this->postJson('/api/v1/sponsors', $this->validSponsorPayload())->assertStatus(500);
    $this->assertStringNotContainsString('SQLSTATE', $r->getContent());
    $this->assertStringNotContainsString('secret_column', $r->getContent());
    // ulangi untuk POST /api/v1/products sebagai sponsor pemilik dengan SponsorProduct::creating
}
```

- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Di setiap `catch`: `report($e);` dan `'errors' => ['general' => ['Terjadi kesalahan di server. Silakan coba lagi.']]`. `HealthController` tidak diubah di task ini; cek apakah endpoint health menampilkan pesan exception ke publik dan laporkan di ringkasan task.
- [ ] **Step 4:** PASS.
- [ ] **Step 5:** Commit `fix(api): stop returning raw exception messages (BUG-017)`.

### Task 10: Halaman siswa di web — BUG-005

**Files:** Create `resources/views/pages/student-app.blade.php`; Modify `routes/web.php`, `app/Http/Responses/LoginResponse.php`, `config/services.php`, `.env.example`, `tests/Feature/RbacMatrixTest.php`; Test `tests/Feature/StudentWebLandingTest.php`.

**Interfaces — Produces:** route `GET /student-app` nama `student.app`, middleware `auth`. Config `services.vbat_app.play_store_url` (env `VBAT_PLAY_STORE_URL`), `services.vbat_app.app_store_url` (env `VBAT_APP_STORE_URL`). "Pengguna aplikasi" = bukan super_admin, bukan sponsor, bukan instructor.

- [ ] **Step 1: Tes gagal.**
  - `test_student_login_redirects_to_student_app_page` — `post('/login', creds siswa)` → `assertRedirect(route('student.app'))` (tetap begitu walau ada `url.intended` = `/dashboard`).
  - `test_student_app_page_shows_message_and_logout` — 200, `assertSee('Akun siswa dipakai di aplikasi VBAT Ponsel')`, ada form `POST` ke `route('logout')`; dengan config URL Play Store terisi → link tampil; kosong → link tidak dirender.
  - `test_student_visiting_root_or_home_lands_on_student_app` — `/` dan `/home` → redirect berakhir di `student.app`.
  - `test_admin_sponsor_instructor_redirects_unchanged` — `dashboard`, `sponsor.dashboard`, `admin.content`.
  - Ubah `RbacMatrixTest::test_public_route_accessible_to_student` menjadi `->get('/')->assertRedirect(route('home.redirect'))` lalu ikuti hingga `student.app` 200; perbarui komentar matriks (Student | Public → redirect ke halaman aplikasi).
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** `LoginResponse` dan closure `/home`: pengguna aplikasi → `session()->forget('url.intended'); redirect()->route('student.app')`. View memakai layout auth yang ada, judul teks verbatim di atas, link store dari config, tombol `Keluar`.
- [ ] **Step 4:** PASS + `--filter="RbacMatrixTest|DashboardTest|AuthenticationTest"`.
- [ ] **Step 5:** Commit `fix(web): send student logins to app landing page instead of 403 (BUG-005)`.

### Task 11: Kuis studi kasus tidak boleh mode otomatis — BUG-004

**Files:** Modify `app/Services/QuizDefinitionService.php`, `app/Livewire/QuizManager.php` (`saveQuiz`, `saveQuestion`), `app/Http/Controllers/Api/QuizApiController.php` (update, addQuestion, updateQuestion); Test `tests/Feature/Admin/QuizGradingModeValidationTest.php`.

**Interfaces — Produces:** `QuizDefinitionService::assertGradingModeAllows(string $gradingMode, iterable $questionTypes): void` — lempar `ValidationException` key `grading_mode` dengan pesan `Kuis dengan soal studi kasus harus memakai penilaian manual/campuran.` bila `$gradingMode === 'auto'` dan ada `case_study`. Pakai juga di `snapshot()` menggantikan pengecekan lama (pesan diseragamkan).

- [ ] **Step 1: Tes gagal** (admin; kuis terikat materi kursus yang bisa dikelola):
  - `test_auto_quiz_rejects_case_study_question` — kuis `grading_mode=auto`, `manageQuestions`, `questionType='case_study'` + rubrik valid, `saveQuestion` → `assertHasErrors('grading_mode')`, tidak ada `quiz_questions` baru.
  - `test_cannot_switch_quiz_with_case_study_to_auto` — kuis hybrid berisi case_study, `editQuiz`, set `quizGradingMode='auto'`, `saveQuiz` → error, DB tetap hybrid.
  - `test_manual_and_hybrid_accept_case_study`.
  - `test_api_update_and_add_question_enforce_rule` — `PUT /api/v1/quizzes/{id} {grading_mode:auto}` dan `POST /api/v1/quizzes/{id}/questions {question_type:case_study,…}` → 422.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Panggil `assertGradingModeAllows` di keempat titik dengan gabungan tipe soal yang ada + tipe soal baru. Komponen Livewire menampilkan error `grading_mode` di form (pastikan ada `@error('grading_mode')` di view kuis/soal).
- [ ] **Step 4:** Verifikasi saja (tidak ada perubahan kode): UI siswa sudah menampilkan "Menunggu penilaian" untuk `pending_review` (`VBAT-MOBILE/lib/features/belajar/presentation/pages/quiz_page.dart:245-256`). Catat di ringkasan.
- [ ] **Step 5:** PASS + `--filter="LmsAdvancedGradingTest|LmsAuthoringTest|QuizApiTest"`.
- [ ] **Step 6:** Commit `fix(quiz): reject auto grading for quizzes with case study questions (BUG-004)`.

### Task 12: Completion materi teks & tautan (backend) — BUG-003

**Files:** Create `app/Services/LmsMaterialCompletionService.php`, `app/Http/Controllers/Api/LmsMaterialCompletionController.php`; Modify `routes/api.php` (group `auth:sanctum` LMS), `app/Services/LmsProgressService.php:49-84`, `API_CONTRACT.md`; Test `tests/Feature/Api/LmsMaterialCompletionTest.php`.

**Keputusan desain:** progres disimpan di tabel yang sudah ada `lms_reading_progress` (unik `user_id, material_id, source_hash`), tanpa migrasi. `reached_end_at` = siswa sudah menggulir sampai akhir (teks) atau sudah membuka tautan (link). `completed_at` = konfirmasi selesai. Admin tidak perlu dibatasi lagi karena kedua tipe kini punya kriteria selesai.

**Interfaces — Produces:**
- `LmsMaterialCompletionService::sourceHash(LearningMaterial $m): string` = `hash('sha256', $m->material_type.'|'.($m->material_type === 'text_content' ? $m->content_text : $m->external_url))`
- `LmsMaterialCompletionService::content(User $user, int $materialId): array` → `['id','material_type','title','content_text'|null,'external_url'|null,'source_hash','progress'=>['reached_end'=>bool,'completed'=>bool]]`
- `LmsMaterialCompletionService::mark(User $user, int $materialId, string $step, string $sourceHash): array` (bentuk sama dengan `content` tanpa isi materi) — `step ∈ {reached_end, confirm}`; idempoten.
- Route: `GET /api/v1/lms/materials/{id}/content` dan `POST /api/v1/lms/materials/{id}/complete` (`whereNumber('id')`, `throttle:lms-reading`).
- Kode error: tipe bukan teks/link → 422; tanpa akses kelas → 403; unit belum terbuka (`curriculum()['units'][$id]['unlocked']` false) → 403 `Selesaikan aktivitas wajib sebelumnya terlebih dahulu.`; `source_hash` beda dengan konten saat ini → 409 `Materi sudah diperbarui, muat ulang.`; `confirm` sebelum `reached_end` → 422 `Baca sampai akhir atau buka tautan sebelum menandai selesai.`

- [ ] **Step 1: Tes gagal** (kursus terbit, modul berisi: materi teks wajib → materi tautan wajib → kuis `after_material` wajib terikat materi tautan; siswa ber-entitlement):
  - `test_text_material_completes_after_reached_end_and_confirm` — `GET content` memuat `content_text`; `POST complete {step:reached_end}` lalu `{step:confirm}` → `progress.completed === true`; `GET /api/v1/lms/courses/{id}` → activity materi teks `progress.completed` true.
  - `test_confirm_without_reached_end_is_rejected` → 422.
  - `test_link_material_completes` — sama untuk tipe link (setelah teks selesai).
  - `test_locked_material_cannot_be_completed` — materi tautan sebelum teks selesai → 403.
  - `test_completion_unlocks_attached_quiz_and_reaches_100_percent` — setelah keduanya selesai, activity kuis `can_open` true; setelah kuis lulus, `course.progress` 100.
  - `test_content_change_requires_completion_again` — admin ubah `content_text` (lewat `LmsAuthoringService`/factory update) → activity kembali `completed` false; `POST complete` dengan hash lama → 409.
  - `test_student_without_entitlement_gets_403`.
- [ ] **Step 2:** FAIL (route tidak ada; progres macet).
- [ ] **Step 3: Implementasi service & controller.** Otorisasi: `EntitlementService::canAccessMaterial` + cek `unlocked` dari `LmsProgressService::curriculum` (pola `QuizAttemptService::authorize`). Tulis dalam `DB::transaction` dengan `lockForUpdate` seperti `LmsReadingService`.
- [ ] **Step 4: LmsProgressService.** Untuk `text_content`/`external_link`: `source_hash = sourceHash($material)`, ambil baris dari `$reading` dengan kunci `material_id:source_hash`, `done = completed_at !== null`, `available = true`, `percent = done ? 100 : 0`, `source_available = true`. Dengan ini `StudentCourseController` otomatis memberi `can_open`/`accessible` dan konteks hash kuis terisi.
- [ ] **Step 5:** PASS + `--filter="LmsBoundaryTest|LmsBatch10Test|LmsBatch11Test|LmsDocumentsImportTest|PlaybackTest|LmsAuthoringTest"` tanpa regresi.
- [ ] **Step 6:** Dokumentasikan dua endpoint di `API_CONTRACT.md` (request, respons, kode error di atas). Commit `feat(lms): completion endpoints for text and external-link materials (BUG-003)`.

### Task 13: Harga event di API produk — BUG-013

**Files:** Create `app/Services/ProductPricingService.php`; Modify `SponsorProductApiController.php` (`index`, `show`), `CampaignApiController.php` (`getAllProducts`, `getBestDeals`), `EventApiController.php` (`getActiveEvent`, `show`), `API_CONTRACT.md`; Test `tests/Feature/Api/ProductEventPriceTest.php`.

**Interfaces — Produces:**
- `ProductPricingService::eventPrice(float $basePrice, DiscountEvent $event): array{discount_price: float, discount_percentage: int}` — rumus yang sekarang diduplikasi (percentage: `round(base*(1-v/100))`; nominal: `max(0, base-v)`).
- `ProductPricingService::activeEventFor(SponsorProduct $p, Collection $activeEvents): ?DiscountEvent` — event aktif terbaru yang memuat produk.
- Field baru di setiap item `/api/v1/products` dan `/api/v1/products/{id}`: `event_id`, `event_price`, `event_starts_at`, `event_ends_at` (ISO 8601; semua `null` bila tidak ada event aktif).

- [ ] **Step 1: Tes gagal.**
  - `test_product_in_active_event_exposes_event_price_and_period` — event aktif 20% (`start_at` kemarin, `end_at` besok) berisi produk `price=100000` → `data.event_price == 80000`, `event_ends_at` sama dengan event.
  - `test_product_outside_event_has_null_event_fields`.
  - `test_expired_event_not_applied`.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3: Pertanyaan terbuka yang harus dicek dulu:** `grep -rn custom_discount VBAT-WEBSITE/app VBAT-WEBSITE/resources`. Bila admin UI menulis `custom_discount_type/value` di pivot, `eventPrice` memakai nilai pivot bila tidak null (tambah tes `test_pivot_custom_discount_overrides_event`). Bila tidak pernah ditulis, abaikan pivot dan catat di ringkasan.
- [ ] **Step 4:** Implementasi service; endpoint produk memuat event aktif sekali per request (`DiscountEvent::active()->with('products:id')->latest()->get()`), bukan per produk. Refaktor tiga endpoint lama agar memakai `eventPrice()` (hapus duplikasi rumus) tanpa mengubah bentuk respons mereka.
- [ ] **Step 5:** PASS + `--filter="EventPublishAndMultiEventTest|FeedApiTest|PlacementApiTest|GapClosingFeatureTest|SponsorProductApiTest"` tanpa regresi baru.
- [ ] **Step 6:** Dokumentasikan field di `API_CONTRACT.md`. Commit `feat(api): expose active event price on product endpoints (BUG-013)`. Tampilan harga event di aplikasi mobile = tiket backlog terpisah (tidak dikerjakan).

### Task 14: Seeder admin & owner terpisah — BUG-014

**Files:** Modify `database/seeders/LegacyDataSeeder.php:38-49`, `STAGING_TEST_ACCOUNTS.md`; Test `tests/Feature/Seeders/LegacyDataSeederTest.php`.

- [ ] **Step 1: Tes gagal.**

```php
public function test_creates_separate_admin_and_owner_accounts(): void {
    $this->seed(\Database\Seeders\LegacyDataSeeder::class);
    $admin = User::where('email','admin@vbatponsel.com')->firstOrFail();
    $owner = User::where('email','owner@vbatponsel.com')->firstOrFail();
    $this->assertNotSame($admin->id, $owner->id);
    $this->assertSame('super_admin', $admin->role);
    $this->assertSame('Super Admin VBAT', $admin->name);
}
public function test_both_documented_passwords_work(): void {
    $this->seed(\Database\Seeders\LegacyDataSeeder::class);
    $this->assertTrue(Hash::check('admin123', User::where('email','admin@vbatponsel.com')->value('password')));
    $this->assertTrue(Hash::check('owner123', User::where('email','owner@vbatponsel.com')->value('password')));
}
```

- [ ] **Step 2:** FAIL.
- [ ] **Step 3:** Owner memakai `['email' => 'owner@vbatponsel.com']` (role tetap `super_admin`, sesuai `VBAT_MASTER_TESTING_CHECKLIST.md`). Perbarui tabel akun di `STAGING_TEST_ACCOUNTS.md`.
- [ ] **Step 4:** PASS. **Peringatan untuk Task 19:** menjalankan seeder ini di DB yang sudah ter-seed akan mengembalikan password `admin@vbatponsel.com` ke `admin123` dan membuat akun owner baru. Jangan jalankan di staging tanpa persetujuan.
- [ ] **Step 5:** Commit `fix(seeder): separate super admin and owner accounts (BUG-014)`.

### Task 15: Audit statis route tulis API — penutup BUG-001

**Files:** Test `tests/Feature/Api/ApiWriteRouteAuthorizationAuditTest.php`.

Tujuan: mencegah route tulis baru lahir tanpa otorisasi (usulan BUG-001 "audit route tulis lain").

- [ ] **Step 1:** Tulis tes `test_every_authenticated_write_route_is_classified`: kumpulkan route `api/v1/*` dengan method `POST|PUT|PATCH|DELETE` yang middleware-nya memuat `auth:sanctum`. Setiap route harus memenuhi salah satu: (a) punya middleware `role:*`, atau (b) URI-nya ada di konstanta `GUARDED_IN_CODE` (array `uri => 'alasan + nama tes yang membuktikan'`, mis. `'api/v1/sponsors/{sponsor}' => 'SponsorPolicy — SponsorAuthorizationTest'`), atau (c) ada di `SELF_SCOPED` (aksi atas data milik user sendiri, mis. `auth/logout`, `wishlist/toggle`, `lms/assignments/{id}/submit`). Route yang tidak terklasifikasi → gagal dengan daftar URI.
- [ ] **Step 2:** Jalankan; isi klasifikasi dengan membaca tiap controller. Route yang ternyata tidak terlindungi sama sekali → **jangan** dimasukkan ke daftar; catat sebagai bug baru di folder `Bugs/` (format `_Template Temuan.md`, nomor lanjutan BUG-020…) dan laporkan ke pengguna.
- [ ] **Step 3:** PASS. Commit `test(api): audit authorization classification of authenticated write routes`.

---

## Fase B — Mobile (VBAT-MOBILE)

### Task 16: Pool pemutar video — BUG-002

**Files:** Create `lib/core/widgets/video_preview_pool.dart`, `test/support/fake_video_player_platform.dart`, `test/video_preview_pool_test.dart`, `test/video_preview_widget_test.dart`; Modify `lib/core/widgets/video_preview_widget.dart`, `pubspec.yaml` (dev_dependencies: `video_player_platform_interface` dengan versi yang sama dengan `pubspec.lock`).

**Interfaces — Produces:**
- `class VideoPreviewPool<T>` dengan konstruktor `VideoPreviewPool({required int maxActive, required Future<void> Function(T) disposer})`; method `T acquire(Object owner, T Function() create, {required VoidCallback onEvicted})`, `Future<void> release(Object owner)`, getter `int get activeCount`. Saat penuh, owner tertua di-evict: `disposer` dipanggil lalu `onEvicted`.
- Instans produksi top-level: `final videoPreviewPool = VideoPreviewPool<VideoPlayerController>(maxActive: 1, disposer: (c) => c.dispose());`
- `VideoPreviewWidget` mendapat parameter opsional `@visibleForTesting VideoPreviewPool<VideoPlayerController>? pool` dan konstanta `static const double activationFraction = 0.6;`.

- [ ] **Step 1: Tes pool (unit, T = fake class dengan counter dispose).**
  - `pool_keeps_at_most_one_active_controller` — acquire 12 owner berurutan → `activeCount == 1`, 11 fake ter-dispose, 11 `onEvicted` terpanggil.
  - `release_disposes_and_frees_slot`.
- [ ] **Step 2: Tes widget** (fake platform; `VisibilityDetectorController.instance.updateInterval = Duration.zero`):
  - `offscreen_previews_never_create_controller` — `ListView` 12 `VideoPreviewWidget` setinggi layar → setelah `pumpAndSettle`, jumlah `create` di fake platform ≤ 1.
  - `scrolling_out_of_view_disposes_controller` — scroll sampai item pertama tak terlihat → fake platform mencatat dispose untuk id itu; `activeCount` ≤ 1.
  - `disposing_active_preview_releases_pool_slot` (Review Focus 5) — ganti tree (`pumpWidget(SizedBox())`) → `activeCount == 0`.
  - Sebelum aktif, widget menampilkan `fallbackImage` + ikon play (`find.byIcon(Icons.play_circle_filled_rounded)`), bukan `CircularProgressIndicator`.
- [ ] **Step 3:** `flutter test test/video_preview_pool_test.dart test/video_preview_widget_test.dart` → FAIL.
- [ ] **Step 4: Implementasi.** Hapus `_initVideo()` dari `initState`. Di `onVisibilityChanged`: `visibleFraction >= activationFraction` → `acquire` (buat controller, `initialize`, mute, loop, play); `< activationFraction` → `release` (dispose, bukan pause). `dispose()` → `release`. `didUpdateWidget` dengan URL berbeda → `release` lalu biarkan visibilitas berikutnya yang mengaktifkan. `onEvicted` → `setState` kembali ke thumbnail. Tidak ada perubahan di pemanggil (`home_page.dart` x4, `horizontal_sponsor_slider.dart`).
- [ ] **Step 5:** PASS + `flutter test` penuh.
- [ ] **Step 6:** Commit `fix(home): limit video previews to one active pooled controller (BUG-002)`.
- [ ] **Step 7 (manual, dicentang di Task 20):** build debug di HP fisik RAM 3–4 GB dan emulator MEmu Android 9, backend dengan ≥ 12 kartu/sponsor video. Diamkan Beranda 5 menit lalu scroll naik-turun 2 menit: tidak crash, `adb shell dumpsys meminfo com.<package>` (Total PSS) stabil, logcat tanpa `OutOfMemoryError`. Data Saver (P1 di dokumen bug) **tidak** dikerjakan.

### Task 17: Halaman materi teks & tautan — BUG-003 (mobile)

**Files:** Create `lib/features/belajar/data/repositories/material_completion_repository.dart`, `lib/features/belajar/presentation/pages/material_text_page.dart`, `lib/features/belajar/presentation/widgets/material_completion_bar.dart`, `test/material_text_page_test.dart`; Modify `lib/features/belajar/data/repositories/course_repository_impl.dart:129-135`, `lib/features/belajar/presentation/pages/course_syllabus_page.dart` (cabang buka materi + `_activityMessage`), `test/student_courses_test.dart`.

**Interfaces:**
- Consumes: endpoint Task 12 (`GET /lms/materials/{id}/content`, `POST /lms/materials/{id}/complete` body `{step, source_hash}`).
- Produces: `MaterialCompletionRepository` dengan `Future<MaterialContent> fetch(int materialId)` dan `Future<MaterialProgress> mark(int materialId, String step, String sourceHash)`; model `MaterialContent {id, materialType, title, contentText?, externalUrl?, sourceHash, reachedEnd, completed}`. `MaterialTextPage({required int courseId, required int materialId, MaterialCompletionRepository? repository, Future<bool> Function(Uri)? launcher})`. Ikuti pola HTTP/session yang dipakai `reading_controller.dart` dan repository belajar lain.

- [ ] **Step 1: Tes gagal.**
  - `student_courses_test.dart`: `text_and_link_materials_are_openable` — fixture syllabus dengan `text_content`/`external_link` `can_open: true` → `CourseActivity.canOpen` true dan tile bisa diketuk.
  - `material_text_page_test.dart`: `completion_button_disabled_until_scrolled_to_end` — teks panjang; tombol `Tandai selesai` disabled; setelah scroll ke `maxScrollExtent`, repo menerima `mark(id,'reached_end',hash)` sekali dan tombol aktif; ketuk → `mark(id,'confirm',hash)`, tampil `Materi selesai`. Teks pendek yang muat satu layar → `reached_end` dikirim saat tampil.
  - `link_open_marks_reached_end_then_confirm_completes` — ketuk `Buka tautan` → launcher dipanggil dengan URI `external_url` (mode aplikasi eksternal) dan `reached_end` dikirim; tombol `Saya sudah selesai membaca` aktif → `confirm`.
  - Error 409 → tampil `Materi sudah diperbarui, muat ulang.` dan tombol muat ulang.
- [ ] **Step 2:** FAIL.
- [ ] **Step 3: Implementasi.** `canOpen` di repository memasukkan `text_content` dan `external_link`. Syllabus: aktivitas tipe itu membuka `MaterialTextPage` (lihat bagaimana cabang `pdf_document` membuka reader di `course_syllabus_page.dart:140-150`, ikuti pola yang sama); pesan tile: `Bacaan teks · wajib/opsional`, `Tautan eksternal · wajib/opsional`, selesai → `Materi selesai · buka kembali`. Setelah kembali dari halaman, syllabus memuat ulang agar progres & kuis terbuka terlihat.
- [ ] **Step 4:** PASS + `flutter test` penuh.
- [ ] **Step 5:** Commit `feat(lms): text and external-link material pages with completion (BUG-003)`.

### Task 18: Tracker mobile tanpa identitas di payload — BUG-015 (mobile)

**Files:** Modify `lib/core/utils/analytics_tracker.dart:48-56, 110-116`; Test `test/analytics_tracker_test.dart`.

- [ ] **Step 1:** Periksa apakah `_dio` di `AnalyticsTracker` memasang header `Authorization: Bearer` dari sesi (cari interceptor). Bila tidak, gunakan klien Dio ber-auth yang dipakai repository lain.
- [ ] **Step 2: Tes gagal** `payload_has_no_user_id_or_email` — dengan adapter Dio palsu, `trackProductClick` dan `trackWishlist` mengirim body tanpa key `user_id`/`email`, dan `trackWishlist` membawa header `Authorization` saat sesi login.
- [ ] **Step 3:** Hapus kedua field dari payload; pastikan token terkirim. Saat tidak login, `trackWishlist` tidak memanggil API (wishlist butuh login).
- [ ] **Step 4:** PASS + `flutter test` penuh.
- [ ] **Step 5:** Commit `fix(analytics): stop sending user identity in tracker payloads (BUG-015)`.

---

## Fase C — Staging & Penutupan

### Task 19: Staging (BUTUH PERSETUJUAN PENGGUNA DI SETIAP LANGKAH)

Langkah ini mengubah server bersama dan data pengguna nyata. Eksekutor **harus berhenti dan meminta konfirmasi** sebelum tiap langkah, menunjukkan perintah persisnya.

- [ ] **Step 1 (keputusan pengguna):** pilih (a) deploy branch hotfix `hotfix/bug-006-membership-activate` ke staging dulu (cepat, risiko kecil), atau (b) deploy seluruh `progress-lms` + `fix/uat-bugs-2026-12`. Default rekomendasi: (a) segera, (b) setelah Fase A–B lulus review.
- [ ] **Step 2:** Di `.env` staging set `APP_DEBUG=false`, lalu `php artisan config:cache`. Verifikasi: `curl -s http://157.173.97.6:8088/api/v1/tidak-ada` → 404 tanpa stack trace dan tanpa path `/www/wwwroot/...`.
- [ ] **Step 3:** Verifikasi BUG-006: `curl -s -o /dev/null -w "%{http_code}" -X POST http://157.173.97.6:8088/api/v1/membership/activate -d package=android` → `401`.
- [ ] **Step 4:** Audit log akses web server untuk `POST /api/v1/membership/activate` sejak endpoint ada; daftar IP, waktu, status. Laporkan ke pengguna; bila ada pemanggilan selain UAT 9 Des, daftar user terdampak (memberships `issued_at` cocok) untuk ditinjau.
- [ ] **Step 5:** Pemulihan user ID 9 (`VBAT-2026-0009`): cari nilai lama dari backup DB / binlog sebelum `2026-12-09 09:26 WIB`. Bila ditemukan, kembalikan `status`, `purchase_type`, `issued_at`, `expires_at` dan hapus entitlement Android yang dibuat saat itu (bila sebelumnya tidak ada). Bila tidak ditemukan, keputusan ada di PO; catat di riwayat BUG-006.
- [ ] **Step 6:** Pasang header nginx `/storage` (Task 5 Step 4), reload nginx, verifikasi `curl -I .../storage/<file>.png` memuat `X-Content-Type-Options: nosniff`.
- [ ] **Step 7:** Setelah deploy Fase A: `php artisan campaigns:purge-unsafe-media` (dry-run), tunjukkan hasil ke pengguna, baru `--delete` bila disetujui. Jalankan query laporan Task 8 dan serahkan hasil ke admin untuk dikoreksi manual. Jangan jalankan `LegacyDataSeeder` di staging; buat akun owner secara manual bila diminta.

### Task 20: Verifikasi akhir & pembaruan dokumen bug

- [ ] **Step 1:** `php artisan test --compact` → sesuai Gate akhir di bagian Baseline. `flutter test` → semua lulus. `vendor/bin/pint --test` pada file yang diubah, `flutter analyze` tanpa error baru.
- [ ] **Step 2:** Jalankan ulang langkah reproduksi asli setiap dokumen bug di lokal (web `php artisan serve`, mobile emulator) dan centang kolom "Uji manual" di Matriks.
- [ ] **Step 3:** Review seluruh branch oleh reviewer independen (superpowers:requesting-code-review), fokus: Task 1, 2, 4, 5 (keamanan) dan Review Focus di atas.
- [ ] **Step 4:** Untuk setiap bug yang lulus: ubah front-matter `status: fixed`, isi `pemilik`, dan tambah baris riwayat `- 2026-12-xx · fixed · <commit hash> · tes: <nama kelas tes>`. `verified` diisi QA setelah uji ulang di staging.
- [ ] **Step 5:** Bug baru yang ditemukan selama eksekusi dicatat sebagai file terpisah di `Bugs/` dengan `_Template Temuan.md` (nomor lanjutan), lalu dilaporkan ke pengguna; jangan diperbaiki diam-diam di luar rencana tanpa persetujuan.

---

## Urutan & Ketergantungan

- Task 1 → 15 (audit merujuk policy). Task 12 → 17. Task 2 → 18. Task 3 → 19. Task 5 → 19 Step 6–7.
- Task lain di Fase A saling independen; urutan di atas mengikuti severity (kritis → tinggi → sedang → rendah).
- Task 4, 5, 6, 8 sama-sama mengedit komponen `resources/views/components/sponsor/⚡*.blade.php`: kerjakan berurutan (jangan paralel) untuk menghindari konflik.
