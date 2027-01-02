# Strategi Tes VBAT-WEBSITE

Tujuan: setiap perubahan diuji tanpa perlu membangun aplikasi HP. Tes otomatis memeriksa server (web admin dan API untuk aplikasi Flutter) pada setiap push. Manusia menjalankan UAT dan cek asap di staging dengan daftar kasus tertulis.

Dokumen di folder ini:

| Berkas | Isi |
|---|---|
| `README.md` | Strategi, cara menjalankan, peta regresi (dokumen ini) |
| [uat-web.md](uat-web.md) | Kasus UAT web admin per peran (`UAT-WEB-xx`) dan alur sistem lintas aplikasi (`UAT-SYS-xx`) |
| [black-box.md](black-box.md) | 367 kasus black box dengan teknik (kelas ekuivalen, batas nilai, tabel keputusan, transisi status, tebak kesalahan) dan hasil terakhirnya; dijalankan dengan `tests/blackbox/run.ps1` |
| [white-box.md](white-box.md) | Coverage, jalur dasar fungsi penting, dan tes yang menutupnya (`tests/Feature/WhiteBox`); coverage diukur di CI dengan **Run workflow** |
| [smoke-staging.md](smoke-staging.md) | Cek asap sesudah deploy (`SMK-xx`), dijalankan dengan `scripts/smoke-staging.sh` |
| [daftar-uji.md](daftar-uji.md) | Daftar semua fitur HP (`H01`-`H47`) dan web (`W01`-`W28`) dengan langkah, hasil, status, dan temuan uji tangan |
| [panduan-uji-manual.md](panduan-uji-manual.md) | Urutan uji tangan per peran, dengan [data-isian.md](data-isian.md) (teks siap tempel) dan [kit/](kit/README.md) (berkas unggahan) |
| `VBAT-MOBILE/docs/testing/uat-mobile.md` | Kasus layar HP (`UAT-MOB-xx`), di repo mobile |

## 1. Tingkat tes

| Tingkat | Apa yang diuji | Alat | Siapa / kapan |
|---|---|---|---|
| Unit | Logika kecil tanpa HTTP (mis. `CurrentSponsor`) | PHPUnit, `tests/Unit` | Otomatis, setiap push |
| Fitur / API | Perilaku lewat HTTP, Livewire, perintah artisan, dan layanan: status kode, isi JSON, isi database, antrean. Midtrans, Google, dan FCM dipalsukan (`Http::fake`) | PHPUnit, `tests/Feature` (API di `tests/Feature/Api`) | Otomatis, setiap push |
| Regresi | **Seluruh** suite, ditambah Pint dan PHPStan | GitHub Actions `.github/workflows/tests.yml` (`composer ci:check`) | Otomatis pada push ke **semua branch** dan pada pull request. Merah = jangan merge/deploy |
| MySQL | Semua migrasi maju, mundur, lalu maju lagi di database kosong, dan tes pembayaran, akses, serta pendaftaran (termasuk penguncian baris) | Job `mysql` di `.github/workflows/tests.yml`, MySQL 8.0 | Otomatis, setiap push. Hanya di CI, tidak pernah ke MySQL lokal atau server |
| Cek asap staging | Server hidup, rute penting 200, tanpa bocoran galat | `scripts/smoke-staging.sh <url>` | Manusia/pipeline, setiap kali selesai deploy staging atau produksi |
| UAT | Alur nyata dengan akun uji, Midtrans sandbox, email nyata, HP nyata | [uat-web.md](uat-web.md), `uat-mobile.md` | Manusia, sebelum rilis (T45) dan setelah perubahan besar pada pembayaran/akses |

Aturan:

- Bug yang ditemukan di UAT atau produksi diperbaiki dengan **tes gagal lebih dulu**, lalu perbaikan, dalam commit sendiri. Tes itu masuk peta regresi di bawah.
- Tes tidak pernah dihapus atau dilemahkan agar CI hijau.
- Rute tulis baru wajib didaftarkan di `tests/Feature/Api/ApiWriteRouteAuthorizationAuditTest.php`; tes itu gagal bila ada rute tulis tanpa alasan otorisasi.
- Tes memakai SQLite di memori (`phpunit.xml`), tidak pernah database MySQL lokal atau server. Job CI `mysql` memakai variabel `DB_*` untuk menjalankan sebagian tes di MySQL sekali pakai; tes yang hanya berarti di MySQL dilewati di SQLite.

## 2. Menjalankan secara lokal

```bash
composer install
cp .env.example .env && php artisan key:generate   # sekali, bila belum ada .env

# Semua pemeriksaan seperti CI (Pint, PHPStan, semua tes)
composer ci:check

# Satu berkas atau satu tes
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/PaymentGrantsTest.php
php -d memory_limit=768M vendor/bin/phpunit --filter test_amount_mismatch_grants_nothing

# Suite penuh di mesin dengan RAM kecil: dua bagian, berurutan (jangan paralel)
php -d memory_limit=768M vendor/bin/phpunit tests/Feature/Api
php -d memory_limit=768M vendor/bin/phpunit --exclude-filter 'Tests\\Feature\\Api\\'

# Gaya kode dan analisis statis
vendor/bin/pint --test
vendor/bin/phpstan analyse --memory-limit=1G      # jangan membuat ulang phpstan-baseline.neon

# Tes menulis ulang docs/lms/screenshots/: kembalikan sebelum commit
git restore -- docs/lms/screenshots
```

Larangan saat menjalankan tes: jangan `php artisan migrate` atau `db:seed` ke database lokal/server untuk keperluan tes, dan jangan `db:seed` tanpa `--class`.

Jumlah tes per 2 Januari 2027: **1.312** (1.310 lulus, 2 dilewati: satu butuh symlink dan jalan di Linux, satu butuh MySQL dan jalan di job `mysql`), coverage 92,4% baris. Pada 24 Desember 2026: 1.041.

## 3. Peta regresi

Setiap alur kritis, tes otomatis yang menjaganya, dan kasus UAT untuk manusia. Path tes relatif terhadap `tests/Feature/`. Kolom "Jalur gagal" menyebut kegagalan penting yang sudah diuji, bukan hanya jalur bahagia.

| Alur | Tes otomatis | Jalur gagal yang diuji | UAT |
|---|---|---|---|
| Daftar, masuk, keluar (API dan web) | `Api/AuthApiTest`, `Auth/RegistrationTest`, `Auth/AuthenticationTest`, `Auth/TwoFactorChallengeTest`, `Api/MembershipVerifyPrivacyTest` | Sandi salah, email terpakai, sandi pendek/tidak cocok, `role` di body diabaikan (selalu siswa), token dicabut saat keluar, batas percobaan | UAT-WEB-01..05, 35, UAT-MOB-02, 03, 07 |
| Lupa sandi (kode 6 digit API, tautan web) dan verifikasi email | `Api/PasswordResetCodeTest`, `Phase2SecurityAndIntegrationTest`, `Auth/PasswordResetTest`, `Auth/EmailVerificationTest` | Kode sekali pakai, kedaluwarsa 15 menit, hangus setelah 5 salah, email tak dikenal mendapat jawaban sama, semua token dicabut | UAT-WEB-06, UAT-SYS-21, UAT-MOB-05 |
| Masuk dengan Google | `Api/GoogleLoginTest`, `Api/AppConfigTest` | Token bukan untuk aplikasi ini atau kedaluwarsa, Google tak terjangkau = 503, akun belum terverifikasi tidak diambil alih, akun staf ditolak, akun terhapus tidak hidup lagi | UAT-SYS-20, UAT-MOB-04 |
| Checkout Midtrans (VA, QRIS) | `PaymentFlowSecurityTest`, `PaidAccessReviewTest` (i2, m4), `PaymentSyncTest`, `PaymentGrantsTest` | Harga dari server, paket nonaktif ditolak, paket permanen yang sudah dimiliki ditolak, order terbuka dikembalikan (bukan order kedua), dua permintaan serentak = satu order, Midtrans mati = 503, batas 10/menit, pembayaran dimatikan | UAT-SYS-01, 02, 07, 22, UAT-MOB-17..24 |
| Webhook dan tanda tangan | `Api/MidtransWebhookSignatureTest`, `PaidAccessReviewTest` (i1), `PaymentGrantsTest` | Tanda tangan salah/kosong/kunci tidak diset, order tak dikenal = 404, jumlah salah = 422, `status_code` bukan 200, signature tidak pernah disimpan | UAT-SYS-06 |
| Pelunasan dan hak: kelas, premium, KTA | `PaymentGrantsTest`, `Api/MidtransWebhookSignatureTest`, `PaidAccessReviewTest`, `NotificationEventsTest` | Kedaluwarsa/batal/ditolak tidak memberi apa pun, notifikasi ulang tidak menggandakan, capture ditantang, refund mencabut akses tetapi KTA tetap, refund parsial, chargeback, pembayaran ganda = satu KTA, ketentuan dibekukan saat beli, akun terhapus | UAT-SYS-01..04, 07, 08 |
| Sinkron status (`payments:sync-pending`) dan backfill | `PaymentSyncTest`, `PaidAccessReviewTest` (m6, m7, m13), `PaymentGrantsTest`, `Admin/TransactionManagerTest` | Gagal sinkron tidak menutup transaksi, order tanpa metode kedaluwarsa setelah 25 jam, proses mati tidak mengunci lebih dari 10 menit, backfill uji kering dan melewati refund | UAT-SYS-05, 09, UAT-WEB-14, 15 |
| Akses gratis alumni (AccessRule) dan batas 1 Jan 2027 23.59.59 WIB | `ClassSalesTest`, `PaidAccessReviewTest` (b1, i3, i4), `SecondReviewTest`, `NotificationEventsTest` | Email alumni belum terverifikasi tidak mendapat apa pun, ganti email menghapus verifikasi, aturan nonaktif tidak berlaku, batas tepat pada detik 23.59.59 WIB dengan aturan bawaan seeder | UAT-WEB-12, 13, UAT-SYS-10, 11 |
| Perpanjangan Rp100.000/tahun | `ClassSalesTest`, `PaidAccessReviewTest` (i3, m3, m5) | Pengguna promo, pembeli permanen, dan yang sudah refund tidak boleh membeli; sisa masa gratis tidak terpotong; perpanjangan kedua dihitung dari akhir yang pertama | UAT-SYS-12, UAT-MOB-25 |
| Hardware Solution (kelas 100% + premium) | `PaymentGrantsTest`, `ClassSalesTest`, `PaidAccessReviewTest` (m2), `Api/LmsAccessMediaTest`, `Api/LmsAdvancedGradingTest` | Kelas belum selesai, premium berakhir walau kelas 100%, beli Android tidak membuka iPhone | UAT-SYS-13, UAT-MOB-34..36 |
| Akses berakhir | `ClassSalesTest`, `NotificationEventsTest`, `PaidAccessReviewTest` (m5, m12) | Materi terkunci tepat setelah akhir, notifikasi masa akses, tawaran perpanjangan | UAT-SYS-14, UAT-MOB-26 |
| Belajar (materi, video, kuis, tugas) | `Api/StudentCourseTest`, `Api/StudentQuizTest`, `Api/LmsMaterialCompletionTest`, `Api/PlaybackTest`, `Api/LearningMaterialApiTest`, `Api/LmsAuthoringTest`, `Api/LmsAdvancedGradingTest`, `Api/LmsBoundaryTest` | Tanpa akses = 403, tidak bisa melompati materi, tautan video berbayar tidak bocor | UAT-WEB-08, 09, UAT-MOB-28..31 |
| Sertifikat, KTA, verifikasi publik | `Api/LmsAdvancedGradingTest`, `Api/PrivacyBoundaryTest`, `Admin/MembershipCertificatePagesTest`, `PaymentFlowSecurityTest`, `Api/MembershipVerifyPrivacyTest`, `Api/MembershipActivationTest` | Sertifikat privat tidak ditemukan, dicabut tampil "dicabut", nama KTA disamarkan, batas 30/menit, aktivasi KTA dari body ditolak | UAT-WEB-16..18, UAT-SYS-15, UAT-MOB-32, 33, 37 |
| RBAC per peran | `RbacMatrixTest`, `SidebarRoleSeparationTest`, `Api/AuthApiTest`, `Api/AdminApiTest`, `Api/ApiWriteRouteAuthorizationAuditTest`, `Api/SponsorAuthorizationTest`, `SponsorAnalyticsRestrictionTest`, `Sponsor/SponsorPortalWithoutProfileTest` | Siswa dan sponsor ditolak dari admin, instruktur hanya halaman LMS, peran tidak bisa dipalsukan lewat sesi/body, IDOR antar pengguna dan antar sponsor | UAT-WEB-01..05, 30 |
| Halaman admin (CRUD) | `SidebarRoleSeparationTest` (semua halaman terbuka), `Admin/*Test`, `ClassSalesTest`, `ClassManagerPageTest`, `EventPublishAndMultiEventTest`, `Api/AdminConfigCrudTest`, `Api/AppConfigTest`, `AdminHierarchyAndGenderSanitationTest` | Validasi form, alasan wajib, paket bertransaksi tidak bisa dihapus, log audit tanpa rahasia | UAT-WEB-07..11, 16..26, 34 |
| Notifikasi dan broadcast | `BroadcastTest`, `NotificationEventsTest`, `Api/NotificationApiTest`, `Api/LmsPushDeliveryTest`, `LmsOpsStatusTest`, `Api/LmsBatch11Test` | Audiens tepat, terjadwal tidak terkirim lebih awal atau dua kali, pesan sponsor menunggu admin, preferensi promo, kotak masuk pengguna lain | UAT-WEB-20, 31, UAT-SYS-16, UAT-MOB-40, 41 |
| Gamifikasi (streak, badge) | `GamificationTriggerTest`, `NotificationEventsTest` | Tidak ditulis ganda, pengingat streak sesuai preferensi | UAT-SYS-17, UAT-MOB-38 |
| Hapus akun | `Api/PrivacyBoundaryTest`, `Api/GoogleLoginTest`, `Settings/ProfileUpdateTest`, `PaymentGrantsTest`, `PaidAccessReviewTest` | Data pribadi terhapus dari aplikasi dan web, transaksi tetap, super admin terakhir tidak bisa dihapus, akun Google butuh konfirmasi baru, `accounts:erase-self-deleted` hanya menghapus data akun yang dihapus pemiliknya (uji kering bawaan, aman diulang, akun yang dihapus admin tidak disentuh) | UAT-WEB-19, 32, UAT-SYS-18, UAT-MOB-11 |
| Batas perangkat offline | `Api/LmsBatch11Test` (t11_01..03), `Api/PrivacyBoundaryTest` | Lebih dari 2 perangkat ditolak, perangkat dicabut, lisensi kedaluwarsa, urutan sinkron | UAT-SYS-19, UAT-MOB-42..46 |
| Placement, sponsor, mitra | `Api/PlacementApiTest`, `Api/RouteShadowingTest`, `Api/SponsorApiTest`, `Api/SponsorProductApiTest`, `SponsorDashboardTest`, `SponsorAdvancedFeaturesTest`, `SponsorTierMatrixTest`, `SponsorQuotaManagementTest`, `CampaignModerationFlowTest`, `Sponsor/*Test`, `Console/PurgeUnsafeCampaignMediaTest` | Sponsor nonaktif/terhapus tidak tayang, batas harian, kuota produk, tautan marketplace palsu, media berbahaya, rute `/sponsors/partners` tidak tertimpa | UAT-WEB-26..29, 34, UAT-SYS-23 |
| Konfigurasi aplikasi dan versi minimum | `Api/AppConfigTest`, `PaidAccessReviewTest` (m4, m14) | Nilai kosong/tidak valid kembali ke bawaan, nomor VIP hanya untuk pemilik akses | UAT-WEB-21, UAT-SYS-22, UAT-MOB-09, 23 |
| Kesehatan, bocoran galat, tautan aplikasi | `Api/HealthEndpointTest`, `Api/HealthEndpointLeakTest`, `Api/ErrorResponseLeakTest`, `AppLinksTest` | `/up` 200, 503 saat database mati tanpa teks pengecualian, sidik jari rusak tidak diterbitkan | SMK-01..08, UAT-SYS-24 |

### Celah yang ditutup pada 24 Desember 2026

| Celah | Tes baru |
|---|---|
| `POST /api/v1/auth/register` tanpa tes khusus (role dari body, email terpakai, sandi lemah) | `Api/AuthApiTest::test_register_*` |
| Notifikasi expire/cancel/deny tidak diperiksa bahwa tidak memberi hak | `PaymentGrantsTest::test_expired_cancelled_or_denied_payment_grants_nothing` |
| Notifikasi untuk order tak dikenal | `PaymentGrantsTest::test_notification_for_an_unknown_order_grants_nothing` |
| Pembayaran ganda paket yang sama, lalu refund salah satunya | `PaymentGrantsTest::test_double_payment_keeps_one_card_and_refunding_either_order_keeps_access` |
| Paket nonaktif tetap bisa dibeli (jalur gagal tidak diuji) | `PaymentGrantsTest::test_an_inactive_package_cannot_be_bought` |
| Hardware Solution saat kelas 100% tetapi premium berakhir (`premium_required`) | `PaymentGrantsTest::test_hardware_solution_stays_closed_when_premium_has_ended_even_after_completion` |
| Batas detik aturan alumni bawaan seeder dalam WIB | `ClassSalesTest::test_aturan_alumni_bawaan_berakhir_pada_1_januari_2027_pukul_23_59_59_wib` |
| Email unik tanpa beda huruf besar/kecil saat daftar (hanya di MySQL, job CI `mysql`) | `Api/AuthApiTest::test_register_rejects_a_taken_email_in_another_letter_case` |
| `/up` (dipakai cek asap dan pemantau) | `Api/HealthEndpointTest::test_up_route_answers_200_without_login` |

### Belum diotomatiskan (dan alasannya)

| Hal | Alasan | Pengganti |
|---|---|---|
| Midtrans sandbox, FCM, Google, server email yang nyata | Layanan luar; tes memalsukannya | UAT-SYS-01..05, 16, 20, 21 |
| Jatah broadcast bulanan sponsor per tier | Tidak ditemukan penegakan di kode maupun tes | UAT-WEB-31 langkah 2 mencatat perilakunya |
| Dua proses yang benar-benar serentak pada satu pesanan | Job `mysql` menjalankan `lockForUpdate` di MySQL, tetapi dari satu koneksi | UAT-SYS-07 |
| Tampilan HP, layar aman, offline sungguhan | Butuh perangkat | `uat-mobile.md` |
| `APP_DEBUG`, versi kode, dan cron di server | Konfigurasi server | `smoke-staging.md`, `deployment-runbook.md` A5/B8, UAT-SYS-16 |

## 4. Pemeriksaan sebelum rilis (dari checklist lama yang masih berlaku)

- Tidak ada `127.0.0.1`/`localhost`, token contoh, atau ID pengguna tetap di konfigurasi aplikasi HP; URL API menunjuk ke domain HTTPS yang berlaku.
- `APP_KEY`, server key Midtrans, dan sandi database hanya ada di `.env` server; tidak pernah di-commit, dicetak, atau ditulis di dokumen.
- Migrasi diuji lebih dulu di salinan database (`deployment-runbook.md` bagian 6), cadangan dan uji pulih (`scripts/backup.sh`, `scripts/restore-check.sh`, runbook B7), `storage:link` membuat gambar terbuka 200.
- HTTPS dan perpanjangan sertifikat TLS diperiksa (runbook B8), lalu `scripts/smoke-staging.sh https://<domain>` lulus.
