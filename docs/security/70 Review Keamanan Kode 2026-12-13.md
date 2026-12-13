---
judul: Review keamanan dan logika kode terbaru VBAT Ponsel
tanggal: 2026-12-13
jenis: review kode (hanya baca, tanpa uji ke server)
tags: [audit, keamanan, review-kode]
---

# Review keamanan kode terbaru VBAT Ponsel (13 Des 2026)

## Kode yang direview

| Repo | Commit | Catatan |
|---|---|---|
| `dapskuycode/MOCKUP-VBAT` (aplikasi Flutter VBAT Ponsel) | `main` **8a78678** (13 Des 2026) | Ini kode aplikasi yang paling baru. Berisi perbaikan BUG-002, BUG-003, BUG-015. |
| `mohamadsolkhannawawi/vbat-ponsel` | `main` 1e773d9 (**24 Jun 2026**) | Salinan lama, hanya 63 file Dart, tanpa `flutter_secure_storage`, pemutar YouTube, dsb. **Bukan** kode terbaru. Jangan dipakai untuk build. |
| `dapskuycode/WEB_MONITORING_VBAT` (backend + web admin) | `main` **71cae6d** (13 Des 2026) | Berisi perbaikan BUG-001 s/d BUG-037 (penomoran developer di commit). |

Metode: membaca kode dan riwayat commit. Tidak ada request ke staging atau server lain. Tes otomatis **tidak** dijalankan di sini (Flutter SDK tidak tersedia, dan `composer.lock` butuh PHP lebih baru dari 8.3).

> Penomoran: developer sudah memakai BUG-015 s/d BUG-037 di pesan commit. Temuan baru di laporan ini mulai dari **BUG-038** supaya tidak bentrok.

## Ringkasan eksekutif

**Belum aman untuk rilis, tetapi jauh lebih baik dari hasil UAT 9 Des.** Semua celah kritis backend dari UAT (BUG-001, 006, 007, 008) sudah ditambal di kode `main`, dan logika sisi aplikasi (token, akses kelas, kuis, video) sekarang ditentukan server, bukan oleh aplikasi. Yang masih menahan rilis:

1. **Aplikasi masih bicara ke server lewat HTTP biasa (tanpa enkripsi) ke alamat IP.** Password login, token sesi, email, dan ID video kelas berbayar bisa disadap siapa pun di Wi-Fi yang sama. Ini temuan paling penting ([[BUG-038 Aplikasi memakai HTTP tanpa enkripsi ke server|BUG-038]]).
2. **Perbaikan baru ada di kode, belum terbukti di staging dan HP.** Staging per UAT masih menjalankan `main` lama. Perlu deploy, jalankan perintah pembersihan file `.html` (BUG-008), matikan `APP_DEBUG`, pulihkan data user ID 9 (BUG-006), lalu uji ulang di POCO X6 Pro untuk BUG-002.
3. **Tautan dari sponsor dan notifikasi dibuka tanpa batasan skema**, dan portal sponsor web menerima link marketplace dari domain mana pun. Sponsor (pihak luar) bisa mengarahkan pengguna ke situs atau aplikasi yang tidak disetujui ([[BUG-040 Tautan sponsor dan notifikasi dibuka tanpa allowlist|BUG-040]]).

Hal yang sudah baik: token disimpan di `flutter_secure_storage` dan sisa token lama di SharedPreferences dihapus; logout mencabut token di server; akses kelas berbayar diverifikasi ulang ke `/entitlements/access` dengan TTL maksimal 5 menit; jawaban kuis tidak pernah dikirim ke aplikasi (aplikasi menolak respons yang memuat `correct_answer`); URL video ditandatangani dan dicek origin-nya; mode offline hanya PDF berlisensi dengan cek SHA-256; FLAG_SECURE aktif di video dan e-book berbayar; aplikasi tidak punya deep link eksternal yang bisa dipicu dari luar; tidak ada log token atau password.

## Tabel temuan (baru)

| ID | Severity | Area | Lokasi | Temuan | Rekomendasi singkat |
|---|---|---|---|---|---|
| BUG-038 | **Tinggi** | mobile | `lib/core/config/app_config.dart:12`, `android/app/src/main/AndroidManifest.xml:8`, `ios/Runner/Info.plist:71` | URL API default `http://157.173.97.6:8088/api/v1`, cleartext diizinkan di Android, `NSAllowsArbitraryLoads` di iOS. Login, Bearer token, `video_id` YouTube kelas berbayar, dan email (query `/wishlist/user`, `wishlist_helper.dart:66`) lewat tanpa enkripsi. | Domain + HTTPS (Let's Encrypt cukup), build produksi dengan `--dart-define=API_BASE_URL=https://...`, hapus `usesCleartextTraffic` (izinkan cleartext hanya di `network_security_config` debug), hapus `NSAllowsArbitraryLoads`. |
| BUG-039 | Sedang (penghambat rilis) | mobile | `android/app/build.gradle.kts:37` | Build release ditandatangani debug key, tanpa minify/obfuscate. Tidak bisa diunggah ke Play Store; pembaruan APK sideload akan bentrok kunci bila build dari laptop lain. | Buat upload keystore, simpan di luar repo, `signingConfigs.release`, aktifkan `isMinifyEnabled` + `--obfuscate --split-debug-info`. |
| BUG-040 | Sedang | mobile + backend | `lib/core/utils/ad_link_handler.dart:117,181`; juga `product_detail_page.dart:290`, `sponsor_detail_page.dart:93`, `notification_page.dart:372`, `push_notification_service.dart:536`, `home_page.dart:1750`, `wishlist_helper.dart:474`; backend `⚡sponsor-products.blade.php:153-154`, `SponsorProductApiController.php:461` | Aplikasi membuka URL apa pun dari server dengan `launchUrl` (termasuk `http://`, `market://`, `intent:` dll., dan target tak dikenal di AdLinkHandler jatuh ke "buka sebagai link luar"). Di portal sponsor web, `shopee_url`/`tokopedia_url` hanya divalidasi `url` (domain bebas), berbeda dengan API yang membatasi domain Shopee/Tokopedia. `image_url` produk bebas string. | Satu helper `SafeLink.open()` di aplikasi: hanya `https` (+ `vbat://` internal), tolak lainnya. Backend: aturan `url:https` + allowlist domain yang sama di Livewire dan API; cek skema juga, bukan hanya host. |
| BUG-041 | Sedang | mobile | `forgot_password_page.dart:107`, `otp_verification_page.dart:115`, `reset_password_page.dart:158` | Alur lupa password hanya tampilan: tombol Verifikasi OTP langsung ke reset, tombol simpan password langsung ke login, tanpa API. Pengguna mengira password sudah diganti. Backend juga belum punya endpoint reset. | Sembunyikan menu sampai backend siap, atau arahkan ke WhatsApp admin. Saat dibuat: OTP sekali pakai, kedaluwarsa, throttle per email/IP. |
| BUG-042 | Sedang (perlu uji HP) | mobile | `lib/core/widgets/video_preview_pool.dart:38`, `video_preview_widget.dart:117`, `home_page.dart:2729` | Perbaikan BUG-002 sudah benar arah (pool 1 controller, dispose saat keluar layar). Sisa risiko: kartu video di daftar horizontal beranda bisa terlihat ≥60% bersamaan; tiap callback visibilitas merebut pool dan mengusir yang lain, jadi saat scroll controller dibuat-dibuang berulang. `dispose()` tidak ditunggu sebelum controller baru dibuat. 24 `Image.network` tanpa `cacheWidth`. | Pilih satu kandidat paling terlihat secara terpusat (atau debounce), jangan rebut ulang setelah diusir sampai visibilitas turun dulu, tunggu dispose, tambahkan `cacheWidth` pada gambar kartu. Uji ulang di POCO X6 Pro + HP RAM 3 GB. |
| BUG-043 | Rendah | backend | `app/Livewire/SponsorManager.php:126,233` | Komponen Livewire lama menyimpan logo dan foto produk tanpa validasi tipe file, URL tanpa validasi, diskon tanpa `lt:price`. Saat ini tidak dipasang di halaman mana pun (admin memakai `⚡sponsor-manager`), tetapi kalau dipasang lagi BUG-008 dan BUG-012 kembali. | Hapus file ini. |
| BUG-044 | Rendah | backend | `routes/api.php:144`, `MembershipController.php:55`; `routes/api.php:50` | `GET /membership/verify/{nomor}` publik tanpa throttle dan mengembalikan nama lengkap. Nomor format lama berurutan (contoh `VBAT-2026-0009`) mudah ditebak. `/auth/register` juga tanpa throttle. | Throttle (mis. 30/menit/IP), samarkan nama (`Andi T.`), ganti nomor lama ke format acak. Throttle register. |

Catatan kecil (tidak dibuat tiket): pesan `'Terjadi kesalahan: $e'` di `session_manager.dart:331,419` menampilkan teks exception ke pengguna; `debugPrint` tetap tercetak di logcat build release (hanya URL dan pesan error, bukan token); paket `youtube_explode_dart` terpasang tetapi tidak dipakai; video kelas berbayar tetap berupa ID YouTube yang sampai ke HP, jadi siapa pun yang menangkapnya bisa menonton di luar aplikasi (risiko bawaan desain; BUG-038 membuatnya jauh lebih mudah).

## Status BUG lama (BUG-001 s/d 014)

"Diperbaiki (kode)" berarti perbaikannya ada di `main` dan saya cek di kode. Belum ada yang diverifikasi di staging atau HP.

| BUG | Status | Bukti di kode terbaru |
|---|---|---|
| BUG-001 siswa ubah sponsor | **Diperbaiki (kode)** | `SponsorPolicy` (create/delete hanya super admin, update hanya pemilik), `Gate::authorize` di store/update/destroy/logo/co-branding; sponsor dilarang mengubah `tier_slug`, `weight`, `is_active`, dll. Commit be8fc60, f92298f, ditambah tes audit route tulis (af901a4). |
| BUG-002 crash OOM video | **Diperbaiki sebagian (kode), perlu uji HP** | `VideoPreviewPool` maksimal 1 controller, aktif hanya bila terlihat ≥60%, dispose saat keluar layar (7f440fc). Sisa risiko di BUG-042. |
| BUG-003 materi wajib teks/link | **Diperbaiki (kode)** | Endpoint `GET /lms/materials/{id}/content` dan `POST .../complete` dengan `source_hash` (f029232), halaman `material_text_page.dart` dengan scroll sampai akhir dan buka link (6831738). Aplikasi hanya membuka link `http/https`. |
| BUG-004 kuis studi kasus auto | **Diperbaiki (kode)** | `QuizDefinitionService.php:80` menolak mode `auto` bila ada `case_study`; penilaian studi kasus dipaksa manual. |
| BUG-005 siswa 403 di web | **Diperbaiki (kode)** | Siswa diarahkan ke halaman app landing (915e9dd, 548ee30). Tidak saya uji di browser. |
| BUG-006 membership tanpa login | **Diperbaiki (kode), staging belum** | Route butuh `auth:sanctum` dan controller selalu 409 (277a5c6). Staging perlu deploy, `APP_DEBUG=false`, dan pemulihan data user ID 9. |
| BUG-007 sponsor tanpa data sponsor | **Diperbaiki (kode)** | `App\Support\CurrentSponsor` hanya memakai `$user->sponsor`; semua komponen portal sponsor `abort(403)` bila kosong dan memfilter `where('sponsor_id', ...)`. Tidak ada lagi `Sponsor::first()` (18c6539). API produk juga 403 bila user tak punya sponsor. |
| BUG-008 .html sebagai media hero | **Diperbaiki (kode), file lama perlu dihapus** | `CampaignMediaRules` (mimes + mimetypes jpeg/png/webp/mp4/webm) di semua slider sponsor dan FeedManager; perintah `PurgeUnsafeCampaignMedia` untuk file lama (8e29fd2). Proxy media publik diberi `nosniff` + CSP sandbox. **Jalankan perintah purge di staging.** Lihat juga BUG-043. |
| BUG-009 link banner approved | **Diperbaiki (kode)** | Perubahan konten mengembalikan status ke `pending` (3334c8b, 9be763b untuk kampanye paused). |
| BUG-010 email sponsor duplikat 500 | **Diperbaiki (kode)** | `unique:users,email` dan pembuatan akun atomik (f750807). |
| BUG-011 email invalid, password 1 karakter | **Diperbaiki (kode)** | `email` + `Password::defaults()` (min 8 di non-produksi, 12 + campuran di produksi). |
| BUG-012 diskon > harga, angka negatif | **Diperbaiki (kode)** | `lt:price`, `gt:0`, daily limit ≥ 0, weight 1–100 di API, Livewire, dan moderasi (3072a32, 2f83370, 4893ef4). Kecuali komponen lama di BUG-043. |
| BUG-013 harga event di API | **Diperbaiki (kode)** | Harga event aktif dikirim di endpoint produk dan feed (08210e9, 5411542). |
| BUG-014 seeder email sama | **Diperbaiki (kode)** | `LegacyDataSeeder.php:27` admin@, `:40` owner@ (6dba8d9). |

## Langkah berikutnya yang disarankan

1. Pasang domain + HTTPS untuk staging, build APK uji dengan URL HTTPS (BUG-038).
2. Deploy `main` ke staging, jalankan `PurgeUnsafeCampaignMedia`, matikan `APP_DEBUG`, cek data user ID 9.
3. Uji ulang di HP fisik: beranda diam 5 menit + scroll cepat (BUG-002/042), materi teks/link (BUG-003), kuis.
4. Rapikan tautan (BUG-040) dan sembunyikan lupa password (BUG-041) sebelum UAT berikutnya.
5. Siapkan keystore rilis (BUG-039) sebelum unggah Play Store.
