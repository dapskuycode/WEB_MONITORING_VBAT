# Runbook Deploy VBAT-WEBSITE

Satu-satunya panduan deploy. Menggantikan `deployment-runbook.md` lama dan `DEPLOYMENT_GUIDE.md` (dihapus: isinya bertentangan dan menyuruh `db:seed --force`).

Dua bagian:

- **Bagian A:** memperbarui server staging yang sudah berjalan (`/www/wwwroot/vbat-staging`). Urutan lengkapnya ada di **A0**.
- **Bagian B:** instalasi pertama di produksi.

Tanda **[BELUM DIVERIFIKASI]** berarti perintah atau nilai itu tidak bisa diperiksa dari kode di repositori (isi server, aaPanel, nginx, Midtrans, Google, FCM). Daftar lengkapnya ada di bagian 9. Semua perintah `php artisan` dan rute lain sudah dicocokkan dengan `php artisan list`, `php artisan route:list`, `routes/console.php`, dan seeder di repositori ini.

Jangan menjalankan ini tanpa izin pemilik: deploy, perubahan DNS, dan pengajuan toko hanya setelah izin eksplisit.

## 0. Kebiasaan dan larangan

Semua perintah dijalankan di server sebagai root atau user dengan `sudo`. Artisan selalu dijalankan sebagai user web (`www`), karena berkas cache yang dibuat root tidak bisa ditulis worker.

```bash
# Staging. Untuk produksi ganti APP (lihat bagian B).
export APP=/www/wwwroot/vbat-staging
export BACKUP_DIR=/www/backup/vbat-staging
cd "$APP"
art() { sudo -u www /www/server/php/83/bin/php artisan "$@"; }   # PHP aaPanel 8.3 (sama dengan php-fpm web, punya curl). Jangan /usr/bin/php: PHP CLI Ubuntu tanpa curl, panggilan ke Google timeout.
```

Larangan:

- **Jangan** `php artisan migrate:rollback`, `migrate:fresh`, `migrate:refresh`, `migrate:reset`, atau `db:wipe`. Di `APP_ENV=production` semuanya ditolak (`DB::prohibitDestructiveCommands` di `AppServiceProvider`), dan rollback dapat menghidupkan kembali akun yang sudah dihapus. Jalan mundur = kode lama + pulihkan backup (bagian rollback).
- **Jangan** `php artisan db:seed` tanpa `--class`. Sejak commit `fix(seeder): refuse the demo seeders in production`, `DatabaseSeeder`, `LegacyDataSeeder`, `SponsorTierAccountsSeeder`, dan `BestDealAndCampaignSeeder` menolak jalan bila `APP_ENV=production`, juga lewat `--class`. **Pengaman itu hanya berlaku untuk `APP_ENV=production`**: di staging (`APP_ENV` lain) seeder demo itu masih bisa jalan dan membuat akun `admin@vbatponsel.com` dengan kata sandi yang diketahui umum. Jangan dijalankan di server yang berisi data nyata.
- **Jangan** menaruh kata sandi di argumen perintah, di chat, atau di git. Berkas `.env` tidak pernah dicetak (`cat .env`); periksa nilai tertentu dengan `art config:show <kunci>` untuk kunci yang tidak rahasia.
- Setelah `.env` berubah: `art config:cache`. Tidak ada pemanggilan `env()` di luar `config/` (diperiksa), jadi cache konfigurasi aman.

## 1. Rilis bersama: versi server dan aplikasi yang harus keluar bersamaan

Server yang lebih baru dan aplikasi lama (atau sebaliknya) akan gagal pada titik berikut. Cek commit aplikasi di `VBAT-MOBILE` sebelum memasang server.

| # | Server | Aplikasi | Bila tidak bersamaan |
|---|---|---|---|
| 1 | Daftar sertifikat memakai tautan `/verify/<uuid>` | `results_repository.dart` `_credential` menerima tautan itu (`0cad1e3`) | Daftar sertifikat gagal dimuat |
| 2 | Notifikasi pembayaran dan masa akses menaut ke `/subscription` (Fase 4) | `AdLinkHandler` mengenal `/subscription` | Mengetuk notifikasi tidak membuka apa pun |
| 3 | `/api/v1/auth/oauth/callback` (Google), `auth_providers` di `/api/v1/app-config`, migrasi `users.password` boleh kosong, `GOOGLE_CLIENT_IDS` terisi | `google_sign_in`, tombol mengikuti `auth_providers` | Tombol Google 503 atau tidak ada. Selama `GOOGLE_CLIENT_IDS` kosong, server menjawab `auth_providers: []` |
| 4 | `POST /payment/transactions`: `replace_pending`, 201 (baru) / 200 (lama), kode `PACKAGE_ALREADY_OWNED` (422), `PAYMENTS_DISABLED` (503), `PAYMENT_GATEWAY_UNAVAILABLE` (503) | Checkout T09/T10 | Aplikasi menampilkan pesan umum; periksa saat UAT |
| 5 | `GET /entitlements/access` memberi `reason: "email_unverified"` | T32 menjelaskan alasan itu | Alumni belum terkonfirmasi melihat "terkunci" tanpa penjelasan |
| 6 | Notifikasi masuk memakai `category`, tipe baru, `data.broadcast_id` | T24/T35 aplikasi (hapus `broadcast:` tamu saat masuk) | Notifikasi ganda |
| 7 | Berkas `/.well-known/assetlinks.json` berisi sidik jari SHA-256 kunci rilis (dan kunci Play App Signing) | Intent filter `autoVerify` untuk `/verify/` dan `/membership/verify/` (T43) | Tautan QR membuka browser, bukan aplikasi |
| 8 | `LMS_FCM_PROJECT_ID` + kredensial akun layanan | Konfigurasi Firebase proyek yang sama (T42) | Push tidak sampai |
| 9 | `VBAT_PUBLIC_URL` / `APP_URL` = domain akhir | Build rilis dengan `https://` yang sama | QR sertifikat dan KTA yang sudah dicetak **tidak bisa diubah**; domain harus final sebelum dicetak |
| 10 | `min_app_version` (di `/admin/rules`, "Versi aplikasi minimum") | Halaman Play Store sudah aktif | **Naikkan hanya setelah** versi pengganti ada di toko; jangan sebelumnya |

## 2. Keputusan pemilik yang menahan

| # | Pertanyaan | Default bila belum dijawab | Tenggat |
|---|---|---|---|
| K1 | Daftar email alumni dan waktu berakhir pasti | Sistem: 1 Jan 2027 23.59 WIB. **Daftar email wajib dari pemilik** | 28 Des |
| K2 | Akun Midtrans (sandbox lalu produksi) | Tanpa kunci: matikan "Pembayaran di aplikasi" di `/admin/rules` | 28 Des |
| K3 | Pembeli kelas: akses selamanya atau ikut Rp100.000/tahun | Selamanya (bisa diubah di `/admin/sales`) | 31 Des |
| K4 | Perpanjangan membuka semua kelas? | Ya untuk alumni | 31 Des |
| K5 | Domain resmi | Belum ada. `vbat.id` belum aktif | Sebelum bagian B |
| K6 | Jual kelas digital via Midtrans di Play Store | Android dulu; bila dilarang, versi toko `payments_enabled=false` | Sebelum rilis toko |

Keputusan lain yang masih terbuka: apakah penghapusan akun oleh admin juga menghapus data pribadi (sekarang hanya menyembunyikan akun), nama direktur LPK Quantum dan gambar tanda tangan di sertifikat (PDF server belum memuatnya), teks persetujuan (`consent`) di `/admin/legal`, dan klaim garansi di FAQ.

## 3. Migrasi `main..HEAD`

`main` berada di `92389c2`. Tujuh migrasi baru; yang lain di selisih itu hanya menata spasi pada empat migrasi lama (`2026_09_24_150004`, `2026_09_24_170000`, `2026_09_25_120306`, `2026_09_25_210000`) dan tidak mengubah apa pun.

| Berkas | Yang diubah | Bisa dibatalkan? |
|---|---|---|
| `2026_12_22_100000_remove_stored_midtrans_signatures` | Menghapus `signature_key` dari JSON `payment_transactions.midtrans_response` dan `webhook_logs.payload` (per 500 baris) | **Tidak.** `down()` kosong; tanda tangan tidak kembali (memang tidak boleh) |
| `2026_12_22_110000_allow_entitlements_to_end_after_2038` | `entitlements.expires_at` dari `TIMESTAMP` menjadi `DATETIME` boleh kosong (batas MySQL tahun 2038) | Secara teknis ya, tetapi `down()` mengembalikan `TIMESTAMP` dan gagal bila ada tanggal setelah 2038. Jangan dipakai |
| `2026_12_23_000000_rename_training_info_category` | `info_contents.category` 'Pelatihan' menjadi 'Upgrade Kelas Offline' | **Tidak** (tanpa `down()`) |
| `2026_12_23_100000_add_delivery_status_to_push_notifications` | `push_notifications`: kolom `kind` (`promo`/`announcement`, bawaan `promo`); `success_count` dan `failure_count` boleh kosong dan **semua dikosongkan** (angka lama hasil `rand()`); `sent_at` baris yang belum `sent` dikosongkan; `lms_notification_dispatches.title` jadi `string(255)` | **Sebagian.** `down()` menghapus `kind`, tetapi angka dan `sent_at` yang dikosongkan tidak kembali, dan panjang judul tetap |
| `2026_12_24_100000_allow_users_without_password` | `users.password` boleh kosong (akun Google) | `down()` mengisi sandi acak untuk akun tanpa sandi (akun Google terkunci) lalu mewajibkan isian. **Jangan dipakai** |
| `2026_12_26_100000_add_admin_confirmation_to_access_rule_emails` | `access_rule_emails`: `confirmed_user_id`, `confirmed_by`, `confirmed_at` (konfirmasi admin untuk satu akun) dan `google_conflict_at` (peringatan login Google) | Ya, `down()` menghapus kolom itu; konfirmasi admin ikut hilang |
| `2026_12_26_110000_add_deactivated_at_to_access_rules` | `access_rules.deactivated_at`; aturan yang pernah aktif lalu mati diisi dari `updated_at` | Ya, `down()` menghapus kolom |

Semua migrasi di atas aman dijalankan ulang setelah gagal di tengah: kolom yang sudah ada dilewati, dan perubahan data hanya mengenai baris yang belum diubah.

Job CI `mysql` menjalankan semua migrasi maju, mundur, lalu maju lagi di MySQL 8.0 yang **kosong**; job itu harus hijau untuk commit rilis. Tiga migrasi memakai `->change()` yang di MySQL menjadi `ALTER TABLE` dan belum diuji pada data nyata; latih dulu pada salinan staging (bagian 6). Dua migrasi lama (`2026_11_10_140000`, `2026_11_11_100000`) hanya berubah di `down()`, supaya bisa mundur di MySQL. `2026_12_20_100000_backfill_default_package_original_prices` sudah ada di `main` dan hanya mengisi `original_price` paket yang masih berharga bawaan.

Daftar yang sebenarnya tertunda di server dilihat dengan `art migrate:status --pending` (server yang tidak di `92389c2` bisa punya lebih banyak).

## 4. Seeder per kelas

Selalu `art db:seed --class=<Nama> --force`, satu per satu. Semua di bawah ini aman diulang kecuali dicatat.

| Kelas | Isi | Staging (data sudah ada) | Produksi baru |
|---|---|---|---|
| `SponsorTierSeeder` | 6 tier, kategori dan nilai benefit, lalu menautkan sponsor ke tier | **Jangan diulang**: `updateOrCreate` menimpa nilai benefit yang diubah admin dan `tier_id` semua sponsor | Ya |
| `FeedConfigSeeder` | Konfigurasi feed `shop` dan `home` (`firstOrCreate`) | Boleh | Ya |
| `GamificationSeeder` | 5 lencana (`updateOrCreate` per kode) | Ya, sebelum `gamification:backfill` | Ya |
| `PaymentPackageSeeder` | 4 paket; yang sudah ada tidak ditimpa. Perpanjangan Tahunan (Rp100.000, 365 hari) **nonaktif** | Ya | Ya |
| `AccessRuleSeeder` | Aturan 'Alumni Free Premium' (nonaktif, berakhir 2027-01-01 23:59:59) dan 'Gratis 1 Bulan Pengguna Baru' (nonaktif). `firstOrCreate`: baris lama tidak diperbaiki | Ya | Ya |
| `RegionSeeder` | 38 provinsi dan 514 kabupaten/kota dari `database/data/wilayah.json`; baris lama dicocokkan lewat nama dan idnya dipertahankan. Peringatan "baris kota lama" berarti ada baris yang harus digabung manual | Ya | Ya |
| `LegalContentSeeder` | Teks awal tentang, syarat, privasi; hanya mengisi yang kosong. Teks `consent` **tidak ada** | Ya | Ya |
| `DeviceBrandSeeder` | 11 merek HP (`firstOrCreate` per slug) | Ya | Ya |
| `DatabaseSeeder`, `LegacyDataSeeder`, `SponsorTierAccountsSeeder`, `BestDealAndCampaignSeeder` | Data uji dan akun demo berkata sandi umum | **Tidak** | **Ditolak oleh kode** |

## 5. Perintah data (dry run dulu)

| Perintah | Fungsi | Hasil yang diharapkan |
|---|---|---|
| `art payments:backfill-grants` | Memberi akses premium dan KTA kepada pembeli sebelum perbaikan settlement. Dry run bawaan | `Dry run; would complete: N`. Setelah pemilik meninjau: `--apply` lalu `Completed: N`. Dry run kedua: `0` |
| `art gamification:backfill` | Memberi lencana yang terbukti dari riwayat belajar; tidak menulis streak. Perlu `GamificationSeeder` dulu (kalau tidak: galat `No badges in the database`) | Baris `kode: jumlah` dan `Dry run; would award: N`; `--apply` lalu `Awarded: N` |
| `art lms:privatize-pdfs` | Memindahkan PDF LMS lama dari penyimpanan publik. Dry run bawaan | `Dry run; would privatize: N; missing/failed: M`. `--apply` hanya bila N > 0 dan M = 0 |
| `art accounts:erase-self-deleted` | Menghapus data pribadi akun yang dihapus **pemiliknya** sebelum `83b881d`, dengan cara yang sama seperti penghapusan akun sekarang. Dry run bawaan. Akun yang dihapus admin tidak disentuh (keputusan pemilik di bagian 2) | `Dry run; would erase: N`, jumlah akun yang dihapus admin, dan tabel akun tanpa catatan penghapus. `--force` lalu `Erased: N`; **tidak bisa dibatalkan**. Dry run kedua: `0` |
| `art campaigns:purge-unsafe-media` | Melaporkan media kampanye bertipe berkas tidak diizinkan | Daftar path, MIME, ID kampanye. `--delete` menghapus permanen: cadangkan `storage/app/public/campaigns` dulu |

Satu langkah data tidak punya perintah: aturan 'Gratis 1 Bulan Pengguna Baru' yang sudah ada di database harus punya "Setelah habis, tawarkan paket perpanjangan" **mati**. Caranya lewat panel admin (A0 langkah 14).

**Akun tanpa catatan penghapus.** Sampai 22 Desember 2026 halaman pengaturan di web menghapus akun tanpa menulis log audit, jadi akun seperti itu tidak bisa dibuktikan dihapus pemiliknya. `accounts:erase-self-deleted` hanya menampilkannya (ID, peran, tanggal hapus) dan tidak pernah menghapus datanya. Serahkan daftarnya ke pemilik; menghapus datanya menunggu keputusan pemilik.

## 6. Latihan migrasi di salinan MySQL (wajib sekali sebelum produksi)

Tujuan: membuktikan migrasi bagian 3 jalan di MySQL, **dari database kosong** dan **dari salinan staging**. Aman bagi data live hanya bila perintah benar-benar menunjuk database latihan. Jangan dilewati langkah penjaga.

```bash
cd "$APP"
# 1. Salinan staging: pulihkan cadangan terbaru ke database baru (skrip menolak nama database live dan database tidak kosong).
#    Di staging user `vbat-staging` hanya boleh membuat database berawalan `test_` (hak bawaan MariaDB), jadi nama latihan memakai awalan itu. Dijalankan 25-12-2026 dengan hasil 7 migrasi DONE (MariaDB 10.11).
sudo -u www env BACKUP_DIR="$BACKUP_DIR" scripts/restore-check.sh test_vbat_rehearsal

# 2. Penjaga: konfigurasi tidak boleh dari cache, dan nama database harus yang latihan
art config:clear
sudo -u www env DB_DATABASE=test_vbat_rehearsal php artisan config:show database.connections.mysql.database
#    HARUS tercetak test_vbat_rehearsal. Bila bukan, BERHENTI.

# 3. Jalankan migrasi pada salinan, lalu pada database kosong
sudo -u www env DB_DATABASE=test_vbat_rehearsal php artisan migrate --force
mysql -u <user_db> -p -e "CREATE DATABASE test_vbat_rehearsal_empty CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
sudo -u www env DB_DATABASE=test_vbat_rehearsal_empty php artisan migrate --force

# 4. Bersihkan, lalu kembalikan cache konfigurasi
mysql -u <user_db> -p -e "DROP DATABASE test_vbat_rehearsal; DROP DATABASE test_vbat_rehearsal_empty"
art config:cache
```

Hasil yang diharapkan: tiap `migrate` selesai tanpa galat. Variabel lingkungan nyata mengalahkan `.env` (Laravel memuat `.env` tanpa menimpa), tetapi itu sebabnya `config:clear` dan penjaga wajib: konfigurasi yang masih ter-cache akan mengabaikan `DB_DATABASE` dan menjalankan migrasi di database live. **[BELUM DIVERIFIKASI di server]**

---

# Bagian A. Memperbarui server staging (`/www/wwwroot/vbat-staging`)

## A0. Daftar periksa deploy, berurutan (mulai dari sini)

Satu daftar untuk semua hal "saat deploy". Kerjakan dari atas ke bawah dan centang satu per satu; bagian lain hanya menjelaskan rinciannya. Berhenti pada langkah pertama yang hasilnya tidak sesuai. `art`, `$APP`, dan `$BACKUP_DIR` dari bagian 0.

**Sebelum menutup aplikasi**

1. **CI hijau** untuk commit rilis, kedua job: `ci` dan `mysql` (migrasi maju, mundur, dan tes pembayaran di MySQL 8.0). Latihan migrasi pada salinan data staging (bagian 6) sudah selesai.
2. **Rilis bersama:** commit aplikasi HP cocok dengan tabel bagian 1.
3. **Cek awal A1**, termasuk catat commit sekarang: `cd "$APP" && git status --short && git rev-parse --short HEAD`.
4. **Konfigurasi:** `art config:show queue.default` harus `database`, `art config:show app.debug` harus `false`. Bila bukan, perbaiki `QUEUE_CONNECTION=database` dan `APP_DEBUG=false` di `.env`, lalu `art config:cache`.
5. **Siaran terjadwal:** buka `/admin/notifications`, tab "Riwayat Terkirim & Terjadwal". Hapus (ikon tempat sampah) setiap siaran "Terjadwal" yang tidak boleh keluar, karena versi ini benar-benar mengirimnya. Lakukan sebelum langkah 6: selama pemeliharaan panel tidak bisa dibuka, dan sesudah langkah 12 siaran yang jatuh tempo langsung terkirim.

**Selama pemeliharaan**

6. **Tutup aplikasi:** `art down --retry=60`
7. **Backup** dan salinan `pra-deploy-*`: jalankan blok A2 nomor 3. Jangan lanjut tanpa baris `OK:`.
8. **Kode:**
   ```bash
   sudo -u www-data git fetch --tags origin
   sudo -u www-data git checkout <TAG_RILIS>
   sudo env COMPOSER_ALLOW_SUPERUSER=1 /www/server/php/83/bin/php "$(command -v composer)" install --no-dev --optimize-autoloader --no-interaction && sudo chown -R www-data:www-data vendor public/flux && sudo chown -R www:www bootstrap/cache
   ```
9. **Migrasi** (termasuk `users.password` boleh kosong untuk masuk dengan Google):
   ```bash
   art migrate:status --pending         # cocokkan dengan bagian 3
   art migrate --force                  # tiap baris DONE
   art migrate:status --pending         # tidak ada baris tertunda
   ```
10. **Seeder**, satu per satu, selalu dengan `--class` (tanpa `--class` akun demo ikut dibuat):
    ```bash
    art db:seed --class=GamificationSeeder --force       # wajib sebelum langkah 16
    art db:seed --class=PaymentPackageSeeder --force
    art db:seed --class=AccessRuleSeeder --force         # tidak memperbaiki aturan yang sudah ada: lihat langkah 14
    art db:seed --class=RegionSeeder --force             # catat peringatan "baris kota lama" bila muncul
    art db:seed --class=LegalContentSeeder --force
    art db:seed --class=DeviceBrandSeeder --force
    art db:seed --class=FeedConfigSeeder --force
    ```
11. **Penyimpanan, izin, cache, worker:** blok A3 nomor 4 dan 5 (`storage:link`, izin, `art optimize:clear`, `art optimize`, `art queue:restart`).

**Buka dan periksa**

12. **Buka:** `art up`
13. **Cek asap dan worker:**
    ```bash
    scripts/smoke-staging.sh http://157.173.97.6:8088; echo "kode keluar $?"    # harus 0
    sudo crontab -u www -l               # ada satu baris schedule:run setiap menit (A3)
    art schedule:list                    # 10 tugas, termasuk queue:work --queue=priority,default,bulk
    art lms:ops-status                   # scheduler_running dan queue_worker_running true
    ```
    Bila cek asap gagal: perbaiki sekarang atau rollback (A6), sebelum mengubah data di langkah berikut.
14. **Matikan tawaran perpanjangan pada aturan lama 'Gratis 1 Bulan Pengguna Baru'** lewat panel: `/admin/sales`, tab "Aturan Akses & Promo", tekan "Ubah" pada aturan itu, hilangkan centang "Setelah habis, tawarkan paket perpanjangan", tekan "Simpan aturan". Perubahan tercatat di log audit. Periksa (hanya membaca):
    ```bash
    art tinker --execute='echo App\Models\AccessRule::where("offer_renewal", true)->pluck("name");'    # hanya aturan alumni
    ```

**Data lama: uji kering, tinjau dengan pemilik, baru terapkan**

15. **Premium dan KTA pembeli lama:**
    ```bash
    art payments:backfill-grants             # Dry run; would complete: N
    art payments:backfill-grants --apply     # Completed: N
    art payments:backfill-grants             # Dry run; would complete: 0
    ```
16. **Lencana dari riwayat belajar:**
    ```bash
    art gamification:backfill                # Dry run; would award: N
    art gamification:backfill --apply        # Awarded: N
    ```
17. **Data pribadi akun yang dihapus pemiliknya sebelum perbaikan privasi.** `--force` **tidak bisa dibatalkan**; tinjau angka uji kering lebih dulu.
    ```bash
    art accounts:erase-self-deleted          # Dry run; would erase: N, ditambah dua kelompok yang tidak disentuh
    art accounts:erase-self-deleted --force  # Erased: N
    art accounts:erase-self-deleted          # Dry run; would erase: 0
    ```
    Simpan tabel "Deleted without a record of who did it" untuk pemilik (bagian 5).

**Penutup**

18. **Langkah admin A4** (2FA, alumni, pengaturan aplikasi, konten). `min_app_version` jangan dinaikkan sebelum versi baru ada di Play Store. Tombol Google muncul hanya setelah `GOOGLE_CLIENT_IDS` diisi dan `art config:cache`.
19. **Cek sesudah A5**, lalu buka lagi `/admin/notifications` dan pastikan tidak ada siaran yang tidak diinginkan.
20. **UAT:** `docs/testing/uat-web.md` dan `uat-mobile.md`.
21. **Seminggu kemudian** hapus berkas `pra-deploy-*`: berkas itu masih memuat data pribadi yang dihapus di langkah 17. `backup.sh` menghapus cadangan hariannya sendiri setelah 14 hari.

## A1. Cek sebelum mulai

| Cek | Perintah | Harus |
|---|---|---|
| Server bersih | `cd "$APP" && git status --short` | Kosong |
| Catat commit sekarang (untuk rollback) | `git rev-parse --short HEAD` | Simpan nilainya |
| PHP | `php -v` | 8.3 atau lebih baru |
| Ekstensi PHP | `php -m` | `pdo_mysql`, `mbstring`, `openssl`, `curl`, `gd`, `zip`, `dom`, `xml`, `xmlreader`, `xmlwriter`, `simplexml`, `fileinfo`, `iconv`, `tokenizer`, `ctype` (dari `composer check-platform-reqs`) |
| Alat PDF/antivirus | `command -v pdfinfo clamscan` | Keduanya ada (`LMS_PDFINFO_BINARY`, `LMS_CLAMSCAN_BINARY`) |
| Debug mati | `art config:show app.debug` | `false`. Bila `true`, staging menampilkan stack trace ke publik |
| `APP_URL` memuat port | `art config:show app.url` | `http://157.173.97.6:8088` (tanpa port, URL gambar kehilangan `:8088`) |
| Antrean | `art config:show queue.default` | `database` |
| Ruang disk | `df -h /www` | Lega untuk cadangan |
| **Siaran terjadwal** | Buka `/admin/notifications` | Periksa tiap siaran berstatus terjadwal: sekarang **benar-benar terkirim**. Yang dijadwalkan untuk masa depan atau sampai 1 hari lalu akan terkirim; yang lebih lama tampil "Terlewat" dan tidak dikirim. Hapus atau jadwalkan ulang yang tidak boleh keluar |
| Kondisi sebelum deploy | `art lms:ops-status` | Simpan keluarannya sebagai pembanding |
| Aplikasi mobile | Bagian 1 | Commit aplikasi sesuai tabel |

## A2. Pelihara, lalu backup

Urutan wajib: `down`, backup, kode, migrasi, seeder, `up`. Backup diambil **setelah** `down`, supaya tidak ada pesanan yang dibuat di antara backup dan rilis: bila rollback memulihkan backup, pesanan itu hilang, sementara VA-nya tetap bisa dibayar (uang masuk, akses tidak terbuka). Selama `down`, API dan webhook menjawab 503 (Midtrans mencoba lagi; `payments:sync-pending` menyusul), dan penjadwal tidak menjalankan perintah apa pun, jadi kode baru tidak berjalan di atas skema lama.

```bash
cd "$APP"
# 1. Folder cadangan, milik www (sekali; backup.sh berjalan sebagai www dan berhenti bila tidak bisa menulis di sini)
sudo mkdir -p "$BACKUP_DIR" && sudo chown www:www "$BACKUP_DIR" && sudo chmod 700 "$BACKUP_DIR"

# 2. Pelihara
art down --retry=60

# 3. Backup
sudo -u www env BACKUP_DIR="$BACKUP_DIR" scripts/backup.sh
ls -lh "$BACKUP_DIR"            # harus ada vbat-db-<hari ini>.sql.gz dan vbat-storage-<hari ini>.tar.gz
# Nama berkas per hari: menjalankan backup.sh lagi hari ini MENIMPA berkas ini. Simpan salinan pra-deploy:
D=$(date +%F)
sudo -u www cp -p "$BACKUP_DIR/vbat-db-$D.sql.gz" "$BACKUP_DIR/pra-deploy-db-$D.sql.gz"
sudo -u www cp -p "$BACKUP_DIR/vbat-storage-$D.tar.gz" "$BACKUP_DIR/pra-deploy-storage-$D.tar.gz"
sudo -u www cp -p .env "$BACKUP_DIR/pra-deploy-env-$D.bak" && sudo chmod 600 "$BACKUP_DIR/pra-deploy-env-$D.bak"
```

Hasil: skrip mencetak `OK: ... .sql.gz (...), ... .tar.gz (...)` dan kode keluar 0. Skrip memakai `mysqldump --single-transaction`, kata sandi dari `.env` lewat berkas sementara berizin 600, dan hanya menghapus cadangan lebih dari 14 hari setelah cadangan hari ini lengkap. Berkas `pra-deploy-*` tidak dihapus otomatis: hapus manual seminggu setelah deploy berhasil.

Uji pulih sekali (bagian 6, langkah 1) sebelum mempercayai cadangan ini.

## A3. Perintah, berurutan

Ini rincian A0 langkah 8 sampai 12, bukan putaran kedua.

```bash
cd "$APP"
# Aplikasi sudah dalam pemeliharaan sejak A2. Bila A2 gagal, jalankan `art up` dan berhenti.

# 1. Kode
# Staging: kode milik www-data (php-fpm berjalan sebagai www dan hanya menulis storage dan bootstrap/cache, milik www).
sudo -u www-data git fetch --tags origin
sudo -u www-data git checkout <TAG_RILIS>                    # tag dari main yang disetujui pemilik
sudo env COMPOSER_ALLOW_SUPERUSER=1 /www/server/php/83/bin/php "$(command -v composer)" install --no-dev --optimize-autoloader --no-interaction && sudo chown -R www-data:www-data vendor public/flux && sudo chown -R www:www bootstrap/cache    # sebagai root: bootstrap/cache milik www, vendor milik www-data. Juga menyalin public/flux/*.js

# 2. Database
art migrate:status --pending         # harus persis migrasi di bagian 3 (atau lebih bila server tertinggal)
art migrate --force                  # tujuh migrasi bagian 3, tiap baris "DONE"

# 3. Seeder (kolom Staging di bagian 4)
for s in GamificationSeeder PaymentPackageSeeder AccessRuleSeeder RegionSeeder LegalContentSeeder DeviceBrandSeeder FeedConfigSeeder; do
  art db:seed --class="$s" --force
done

# 4. Penyimpanan publik dan izin
art storage:link                     # hanya bila public/storage belum ada
sudo chown -R www:www storage bootstrap/cache && sudo chmod -R ug+rwX storage bootstrap/cache

# 5. Cache dan worker
art optimize:clear
art optimize                         # menyimpan cache konfigurasi, rute, tampilan, event
art queue:restart

# 6. Buka
art up                               # "Application is now live."
```

Setelah `art up`: lanjutkan di A0 langkah 13. Aset (`public/build`) sudah ada di git; server **tidak** perlu Node atau `npm run build`.

Cron staging (sekali; periksa dengan `sudo crontab -u www -l`):

```cron
* * * * * cd /www/wwwroot/vbat-staging && /www/server/php/83/bin/php artisan schedule:run >> /dev/null 2>&1
30 2 * * * cd /www/wwwroot/vbat-staging && BACKUP_DIR=/www/backup/vbat-staging scripts/backup.sh >> /www/backup/vbat-staging/backup.log 2>&1
```

Satu entri `schedule:run` menjalankan semuanya: `queue:work --queue=priority,default,bulk` (keluar setelah 55 detik, dijalankan lagi tiap menit, sekaligus memuat kode baru; antrean `priority` berisi pesan pembayaran dan selalu diambil lebih dulu; pemberitahuan masa akses ada di `default` karena dikirim serentak ke ribuan alumni pada hari aturan berakhir, `bulk` berisi siaran dan pengumuman info sehingga siaran ke ribuan orang tidak menahan pesan pembayaran), `payments:sync-pending` (5 menit), `notifications:send-scheduled` (menit), `notifications:access-expiry` (jam 09.00-23.00 WIB), `notifications:streak-reminder` (jam 19.00-23.00 WIB), `lms:expire-quiz-attempts`, `lms:scan-uploads` (menit), `lms:send-assignment-reminders` (jam), `lms:cleanup-offline-licenses` (15 menit), dan detak `lms:scheduler-heartbeat`. Periksa dengan `art schedule:list` (10 baris). Gunakan path PHP penuh di cron bila `php` tidak ada di PATH cron. (terverifikasi 25-12-2026: 10 tugas, scheduler dan worker hidup)

## A4. Langkah admin (setelah deploy)

Masuk di `/login` sebagai super admin.

1. **2FA:** `/settings/security` aktifkan autentikasi dua langkah dan simpan kode pemulihan di luar server.
2. **Alumni** (`/admin/sales`, tab "Aturan Akses & Promo"):
   1. **Sebelum impor, pasang email (SMTP) di staging** (variabel `MAIL_*` seperti bagian B2), lalu coba "Lupa sandi" dengan email nyata. Ini jalan yang disarankan: alumni membuktikan alamatnya sendiri dengan kode "Lupa sandi" di aplikasi, dan akses terbuka tanpa keputusan admin.
   2. Pada aturan alumni, tekan "Tandai alumni", tempel daftar email atau unggah CSV/TXT (daftar dari pemilik, K1), tekan "Pratinjau", lalu "Terapkan ke aturan ini".
   3. Konfirmasi admin hanya cadangan bila email belum bisa dikirim. Baris "Alamat belum terbukti" menampilkan nama, nomor HP, dan tanggal daftar. **Nama saja bukan bukti**: siapa pun dapat mendaftar dengan nama dan email orang lain. Cocokkan nomor HP atau data lain dengan data alumni, lalu tekan "Konfirmasi" di baris itu. Konfirmasi berlaku untuk akun itu saja, bukan bukti kepemilikan email, dan gugur bila alamat akun diganti. "Konfirmasi semua" meminta Anda mengetik jumlah akun yang sudah diperiksa. Alamat yang bukan alumni: "Keluarkan".
   4. Baris dengan peringatan **"mencoba masuk dengan Google"**: pemilik alamat masuk dengan Google dan ditolak, karena alamatnya dipakai akun yang belum terbukti. Akun tidak pernah digabung. Hubungi pemilik alamat; bila akun yang ada bukan miliknya, jangan konfirmasi akun itu, minta pemilik memakai "Lupa sandi" (mengambil alih akun dan mengeluarkan pemakai lama dari semua perangkat: token aplikasi, sesi web, token push, passkey, dan 2FA ikut dicabut; siswa dan teknisi memakai aplikasi dan tidak dapat memasang passkey atau 2FA di web), atau ganti alamat akun lama lewat `/admin/users`.
   5. Alumni "Belum punya akun": minta mendaftar dengan email itu di aplikasi, lalu memakai "Lupa sandi" untuk membuktikan alamat. **Cek daftar ini berkala**.
   6. "Setelah habis, tawarkan paket perpanjangan": **nyala** untuk aturan alumni, **mati** untuk aturan lain, termasuk 'Gratis 1 Bulan Pengguna Baru' yang sudah ada di database.
   7. Aktifkan aturan alumni ("Aktifkan"), lalu di tab "Paket & Harga" aktifkan "Perpanjangan Tahunan". Setelah 1 Januari aturan boleh dimatikan, tetapi **jangan dihapus**: menghapusnya menghilangkan tawaran perpanjangan.
   8. Menghapus akun **tidak** mengeluarkan alamatnya dari daftar alumni: daftar itu milik admin, dan yang menghapus akun belum tentu pemilik alamat. Bila pemilik alamat meminta alamatnya dihapus, admin menekan "Keluarkan" pada alamat itu.
   9. Akun staf (super admin, instruktur, sponsor) tetap memegang passkey dan 2FA setelah reset kata sandi: akun itu dikelola admin, dan 2FA melindungi panel. Reset tetap mencabut token, sesi, dan token push. Bila akun staf diduga dipakai orang lain, admin mencabut passkey dan 2FA-nya dengan tangan.
3. **Pengaturan aplikasi** (`/admin/rules`): "WhatsApp VIP (hanya pemilik akses kelas)" **berbeda** dari nomor bantuan (nilai bawaan `62811268717` sama untuk ketiganya bila `.env` kosong); "Pembayaran di aplikasi" mati bila belum ada kunci Midtrans (K2); "Masuk dengan Google" nyala hanya bila `GOOGLE_CLIENT_IDS` terisi; "Versi aplikasi minimum" jangan dinaikkan (bagian 1, #10).
4. **Konten** (T22: bersihkan data uji, isi konten): `/admin/info`, `/admin/legal` (tulis teks `consent`), `/admin/faqs` (teks awal sudah memakai syarat tonton 95%; klaim garansi menunggu persetujuan pemilik), `/admin/devices`, `/admin/feed`, `/admin/events`, `/admin/official-store`, `/admin/alumni-shops`. Hapus akun dan produk uji.
5. **Siaran:** buka lagi `/admin/notifications` dan pastikan tidak ada siaran terjadwal yang tidak diinginkan.
6. **Sertifikat:** nama direktur dan gambar tanda tangan belum ada di PDF server; keputusan pemilik.

## A5. Cek sesudah, dengan hasil yang diharapkan

Ganti `$URL` dengan `http://157.173.97.6:8088` (staging). Bagian B memakai `https://<domain>`.

| Cek | Perintah | Hasil |
|---|---|---|
| Hidup | `curl -s -o /dev/null -w '%{http_code}\n' "$URL/up"` | `200` |
| Kesehatan | `curl -s "$URL/api/v1/health"` | JSON `"success":true`, `"status":"ok"`; `checks.database`, `storage`, `cache` semuanya `"status":"ok"` |
| Konfigurasi aplikasi | `curl -s "$URL/api/v1/app-config"` | `data.auth_providers` = `[]` atau `["google"]`; `data.features` ada; `data.public_web_url` = URL publik |
| Rute partner | `curl -s -o /dev/null -w '%{http_code}\n' "$URL/api/v1/sponsors/partners"` | `200` (bukan 500) |
| Tanpa stack trace | `curl -s "$URL/rute-yang-tidak-ada"` | Halaman 404 biasa, tanpa jejak kode |
| Migrasi | `art migrate:status --pending` | Tidak ada baris tertunda |
| Penjadwal dan worker | `art lms:ops-status` | JSON dengan `"scheduler_running": true`, `"queue_worker_running": true`, `"problems": []`, dan `pending_jobs_by_queue` per antrean (`priority` harus mendekati 0; `bulk` boleh tinggi sesaat setelah siaran). `push_authenticated` hanya `true` bila FCM sudah diisi; sebelum itu `problems` memuat pesan FCM |
| Jadwal | `art schedule:list` | 10 tugas |
| Cadangan terjadwal | Esok pagi: `ls -l "$BACKUP_DIR"` | Berkas hari itu ada; `backup.log` berakhir `OK:` |
| Tautan aplikasi | `curl -s -o /dev/null -w '%{http_code}\n' "$URL/.well-known/assetlinks.json"` | `404` selama `VBAT_ANDROID_SHA256` kosong; `200` berisi JSON sesudah diisi |
| Webhook | Kirim notifikasi uji dari dashboard Midtrans, lalu `art tinker --execute='echo App\Models\WebhookLog::latest("id")->first(["id","signature_valid","created_at"]);'` | `signature_valid` true. **[BELUM DIVERIFIKASI: Midtrans nyata]** |
| Log | `tail -n 50 storage/logs/laravel.log` | Tanpa galat baru |

## A6. Rollback staging

Kode dan database dikembalikan bersama. Jangan `migrate:rollback`.

1. `art down --retry=60`
2. **Jangan jalankan `backup.sh` lagi**: berkas hari ini akan tertimpa kondisi rusak. Pakai berkas `pra-deploy-*`.
3. Kode: `sudo -u www-data git checkout <COMMIT_SEBELUMNYA>` (dicatat di A1), lalu perintah composer di A3 langkah 1.
4. Database, bila migrasi sudah jalan atau data rusak. Siapkan database kosong dengan nama sama, lalu pulihkan (kata sandi diminta interaktif, tidak di argumen):
   ```bash
   mysql -u <user_db> -p -e "DROP DATABASE <nama_db>; CREATE DATABASE <nama_db> CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   mysql -u <user_db> -p <nama_db> < <(gunzip -c "$BACKUP_DIR/pra-deploy-db-<TANGGAL>.sql.gz")
   ```
   Semua perubahan data sesudah cadangan hilang. Yang sudah **tidak bisa dibatalkan** oleh migrasi (bagian 3) kembali sebagai bagian dari pemulihan ini.
5. Berkas unggahan hanya dipulihkan bila hilang: `sudo -u www tar -xzf "$BACKUP_DIR/pra-deploy-storage-<TANGGAL>.tar.gz" -C "$APP/storage"` (arsip berisi folder `app/`).
6. `art optimize:clear && art optimize && art queue:restart && art up`, lalu ulangi cek A5.

Kode lama di atas skema baru biasanya jalan (kolom hanya dilonggarkan atau ditambah), tetapi itu belum diuji; bila ragu, pulihkan database. **[BELUM DIVERIFIKASI]**

---

# Bagian B. Instalasi pertama di produksi

Domain K5 belum ada. Jangan mulai sebelum domain, DNS, dan sertifikat siap, karena QR sertifikat dan KTA memuat domain itu.

## B1. Sebelum mulai

| Cek | Perintah | Harus |
|---|---|---|
| Domain menunjuk ke server | `dig +short <domain>` | IP server |
| TLS terpasang dan diperpanjang otomatis | `curl -sI https://<domain>/up` dan `echo \| openssl s_client -connect <domain>:443 -servername <domain> 2>/dev/null \| openssl x509 -noout -enddate` | Tidak ada galat sertifikat; tanggal berakhir di masa depan. aaPanel: Site, SSL, Let's Encrypt; atau certbot (`certbot renew --dry-run`). **[BELUM DIVERIFIKASI]** |
| PHP 8.3+ dan ekstensi | Sama dengan A1 | Lengkap |
| MySQL 8 | `mysql --version` | Ada; buat database dan user khusus: `CREATE DATABASE vbat CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;` dan user dengan hak penuh hanya pada database itu |
| Alat | `command -v mysqldump flock pdfinfo clamscan rsync` | Semua ada (rsync hanya bila salinan jarak jauh) |
| Folder cadangan di luar folder web | `sudo mkdir -p /www/backup/vbat && sudo chown www:www /www/backup/vbat && sudo chmod 700 /www/backup/vbat` | Ada |
| Akun layanan FCM | Berkas JSON di luar folder publik, mis. `/www/server/secrets/fcm.json`, dapat dibaca user `www` | Ada (T42) |
| Keputusan | Bagian 2 | K1, K2, K5 terjawab |
| Aplikasi | Bagian 1 | Commit aplikasi cocok |

## B2. Berkas `.env` produksi

Daftar nama kunci; nilai diisi di server saja (`chmod 600 .env`, pemilik `www`). Disalin dari `.env.example`, yang bawaannya SQLite dan lokal, jadi **semua** kunci di bawah wajib ditinjau.

| Kelompok | Kunci |
|---|---|
| Aplikasi | `APP_NAME`, `APP_ENV=production`, `APP_KEY` (dibuat `key:generate`), `APP_DEBUG=false`, `APP_URL` (HTTPS, domain akhir; dipakai untuk URL gambar dan halaman selesai bayar `/payment/finish`), `APP_TIMEZONE=Asia/Jakarta`, `LOG_LEVEL` |
| Database | `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` |
| Sesi, cache, antrean | `SESSION_DRIVER=database`, `SESSION_SECURE_COOKIE=true`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database` (wajib: siaran dan push lewat antrean), `FILESYSTEM_DISK=local` |
| Web | `CORS_ALLOWED_ORIGINS` (daftar origin dipisah koma; `*` hanya untuk pengembangan), `SANCTUM_STATEFUL_DOMAINS` (opsional; aplikasi memakai token) |
| Email | `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` (bawaan `log` berarti kode OTP dan reset sandi tidak terkirim) |
| Midtrans | `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, `MIDTRANS_IS_PRODUCTION=true` (kunci produksi, bukan sandbox) |
| URL dan toko | `VBAT_PUBLIC_URL` (domain di QR; kosong = `APP_URL`), `VBAT_PLAY_STORE_URL`, `VBAT_APP_STORE_URL` |
| Pengaturan aplikasi | `VBAT_SUPPORT_WHATSAPP`, `VBAT_VIP_WHATSAPP` (berbeda dari nomor bantuan), `VBAT_COMMUNITY_WHATSAPP`, `VBAT_MIN_APP_VERSION`, `VBAT_FEATURE_PAYMENTS`, dan `VBAT_FEATURE_*` lain. Nilai di `/admin/rules` mengalahkan `.env` |
| Google | `GOOGLE_CLIENT_IDS` (client ID Web, dipisah koma bila lebih dari satu; kosong = Google mati) |
| Tautan aplikasi | `VBAT_ANDROID_PACKAGE` (bawaan `id.nawa.vbat.vbat_ponsel`, perlu persetujuan pemilik), `VBAT_ANDROID_SHA256` (sidik jari SHA-256 kunci rilis dan kunci Play App Signing, dipisah koma, format `AA:BB:...`; kosong = berkas 404) |
| Push | `LMS_FCM_PROJECT_ID`, `LMS_FCM_CREDENTIALS` (path berkas JSON, bukan isinya) |
| Pemindai | `LMS_CLAMSCAN_BINARY`, `LMS_PDFINFO_BINARY`, `LMS_ALLOW_UNSCANNED_UPLOADS=false`, `LMS_AUTO_SCAN_ON_UPLOAD` |
| Lain | `YOUTUBE_API_KEY` (pemeriksaan publikasi video di server) |

Unggahan: PHP-FPM `upload_max_filesize` dan `post_max_size` minimal 25 MB (tugas boleh sampai 20 MB per berkas, PDF 10 MB).

Vhost nginx staging **dan** produksi wajib memuat `client_max_body_size 50m;`. Tanpa baris itu berlaku bawaan nginx sistem, 1 MB, dan unggahan yang sah ditolak dengan 413 (terjadi di staging, diperbaiki 25-12-2026).

## B3. Perintah, berurutan

```bash
export APP=/www/wwwroot/vbat
export BACKUP_DIR=/www/backup/vbat
sudo mkdir -p "$APP" && sudo chown www:www "$APP"
art() { sudo -u www php artisan "$@"; }

# 1. Kode dari tag rilis
sudo -u www git clone <URL_REPOSITORI> "$APP"           # [BELUM DIVERIFIKASI: URL dan akses]
cd "$APP"
sudo -u www git checkout <TAG_RILIS>
sudo -u www composer install --no-dev --optimize-autoloader --no-interaction

# 2. .env (bagian B2), lalu kunci aplikasi
sudo -u www cp .env.example .env && sudo chmod 600 .env
sudo -u www nano .env
art key:generate --force

# 3. Latihan migrasi (bagian 6) sudah dilakukan? Bila ya, lanjut:
art migrate --force                  # database kosong: semua migrasi, tiap baris "DONE"

# 4. Seeder, satu per kelas (kolom "Produksi baru" bagian 4)
for s in SponsorTierSeeder FeedConfigSeeder GamificationSeeder PaymentPackageSeeder AccessRuleSeeder RegionSeeder LegalContentSeeder DeviceBrandSeeder; do
  art db:seed --class="$s" --force
done

# 5. Penyimpanan dan izin
art storage:link
sudo chown -R www:www storage bootstrap/cache && sudo chmod -R ug+rwX storage bootstrap/cache

# 6. Cache
art optimize
```

Lalu: nginx (bagian 7), cron (di bawah), super admin pertama (B4).

Cron produksi (`sudo crontab -u www -e`):

```cron
* * * * * cd /www/wwwroot/vbat && /www/server/php/83/bin/php artisan schedule:run >> /dev/null 2>&1
30 2 * * * cd /www/wwwroot/vbat && BACKUP_DIR=/www/backup/vbat COPY_TO=<tujuan_salinan> scripts/backup.sh >> /www/backup/vbat/backup.log 2>&1
```

`COPY_TO` berisi folder terpasang atau `user@host:/folder` (rsync); salinan keluar server wajib. Pantau uptime pada `https://<domain>/up`.

## B4. Super admin pertama

Tidak ada seeder untuk ini. Buat manual dengan kata sandi unik (produksi mensyaratkan minimal 12 karakter, huruf besar dan kecil, angka, simbol), tanpa menaruhnya di argumen perintah:

```bash
read -rp 'Email super admin: ' ADMIN_EMAIL
read -rsp 'Kata sandi: ' ADMIN_PW; echo
export ADMIN_EMAIL ADMIN_PW
sudo --preserve-env=ADMIN_EMAIL,ADMIN_PW -u www php artisan tinker --execute='$u = new App\Models\User(["name" => "Super Admin VBAT", "email" => getenv("ADMIN_EMAIL"), "password" => getenv("ADMIN_PW"), "role" => "super_admin"]); $u->forceFill(["email_verified_at" => now()])->save(); echo $u->id, PHP_EOL;'
unset ADMIN_PW ADMIN_EMAIL
```

Hasil: tercetak id pengguna. `password` di-hash otomatis oleh cast model. Masuk di `https://<domain>/login`, lalu `/settings/security` aktifkan 2FA. **[BELUM DIVERIFIKASI: `sudo --preserve-env` dan tinker di server]**

## B5. Layanan luar

1. **Midtrans** (dashboard produksi): Payment Notification URL `https://<domain>/api/v1/webhooks/midtrans`; Finish Redirect URL `https://<domain>/payment/finish`. Kirim notifikasi uji lalu periksa `webhook_logs` (A5). **[BELUM DIVERIFIKASI]**
2. **Email:** kirim email uji: `art tinker --execute='\Illuminate\Support\Facades\Mail::raw("tes", fn ($m) => $m->to("<alamat_anda>")->subject("Tes VBAT"));'`, lalu coba "lupa sandi" dengan email nyata.
3. **Google:** client ID Web dan Android dibuat pemilik di Google Cloud (package `id.nawa.vbat.vbat_ponsel`, SHA-1 kunci rilis dan kunci Play); isi `GOOGLE_CLIENT_IDS`, lalu `art config:cache`.
4. **Firebase/FCM:** isi `LMS_FCM_*`, `art config:cache`, lalu `art lms:ops-status` harus memberi `"push_authenticated": true` dan `"problems": []`. Kirim siaran uji ke satu akun.
5. **Tautan aplikasi:** isi `VBAT_ANDROID_PACKAGE` dan `VBAT_ANDROID_SHA256`, `art config:cache`, lalu `curl -s https://<domain>/.well-known/assetlinks.json` harus JSON berisi package dan sidik jari. Di HP: `adb shell pm get-app-links id.nawa.vbat.vbat_ponsel` menampilkan `verified`; HP tanpa aplikasi membuka halaman web.

## B6. Langkah admin

Sama dengan A4, mulai dari 2FA. Karena database baru: tidak ada akun alumni, jadi impor daftar alumni (K1); alumni membuktikan alamatnya dengan "Lupa sandi" sesudah mendaftar (email produksi wajib, B5), dan konfirmasi admin hanya cadangan. Aturan alumni berakhir 1 Januari 2027 23.59 WIB; ubah `ends_at` di `/admin/sales` bila pemilik memundurkannya (tidak perlu rilis aplikasi).

## B7. Backup dan uji pulih

```bash
cd "$APP"
sudo -u www env BACKUP_DIR="$BACKUP_DIR" scripts/backup.sh
sudo -u www env BACKUP_DIR="$BACKUP_DIR" scripts/restore-check.sh vbat_restore_check
```

Hasil yang diharapkan: `OK: <n> tabel, <n> migrasi, <n> pengguna, <n> berkas storage (<n> PDF).` Lalu buka satu sertifikat PDF dari salinan itu (arahkan salinan aplikasi ke `vbat_restore_check` dan unduh sertifikat) agar terbukti berkas unggahan ikut pulih, bukan hanya database. Hapus database uji: `DROP DATABASE vbat_restore_check;`. Skrip menolak nama database live dan database yang sudah berisi tabel.

## B8. Cek sesudah

Semua cek A5 dengan `URL=https://<domain>`, ditambah:

| Cek | Hasil |
|---|---|
| `curl -s "$URL/api/v1/health"` | `"environment":"production"` |
| `art config:show app.debug` dan `art config:show app.env` | `false` dan `production` |
| "Lupa sandi" dengan email nyata | Kode masuk ke kotak email nyata, bukan ke `storage/logs` |
| QR sertifikat dan KTA | `curl -s -o /dev/null -w '%{http_code}\n' "$URL/verify/<kode>"` memberi `200`, dan `"$URL/membership/verify/<nomor>"` memberi `200` |
| UAT 15 skenario (T45) | Lulus di dua HP Android |

## B9. Rollback produksi

Sebelum peluncuran (belum ada pengguna): hapus database dan ulangi B3. Sesudah peluncuran: sama dengan A6 (kode tag sebelumnya + pulihkan cadangan `pra-deploy-*`), dan **jangan** `migrate:rollback` (ditolak di produksi). Untuk aplikasi: hentikan rilis bertahap di Play Console; naikkan `min_app_version` hanya setelah versi perbaikan ada di toko.

---

# 7. Contoh nginx **[BELUM DIVERIFIKASI: belum diuji di server]**

Root harus `public/`. Tiga hal wajib:

```nginx
# Berkas unggahan publik: jangan sajikan konten aktif dari domain aplikasi (BUG-008, BUG-018)
location /storage/ {
    add_header X-Content-Type-Options nosniff;
    add_header Content-Security-Policy "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; sandbox";
    location ~* \.(html?|svg|xml|js)$ { return 404; }
}

# Android App Links: harus sampai ke Laravel, tanpa pengalihan dan tanpa blokir "berkas titik"
location = /.well-known/assetlinks.json {
    try_files $uri /index.php?$query_string;
}

client_max_body_size 50m;
```

Pastikan aturan bawaan aaPanel yang menolak berkas titik atau `.well-known` tidak mendahului blok di atas. Sesudah mengubah: `sudo nginx -t && sudo systemctl reload nginx`.

# 8. Masalah umum

| Gejala | Tindakan |
|---|---|
| 500 | `tail -n 100 storage/logs/laravel.log`; periksa izin `storage` dan `bootstrap/cache` (A3 langkah 5); `art optimize:clear` |
| Antrean tidak jalan | Pastikan cron `schedule:run` ada; `art lms:ops-status`; `art queue:failed`; ulang yang gagal dengan `art queue:retry all` |
| Uang masuk, akses tidak terbuka | Di `/admin/transactions` tekan **Sinkronkan**; lihat `webhook_logs`; bila gagal, beri akses manual di `/admin/classes/{id}` |
| Push tidak sampai | `art lms:ops-status`, perbaiki isi `problems`; notifikasi tetap ada di kotak masuk aplikasi |
| Migrasi gagal di MySQL | Hentikan deploy, jangan diulang buta; pulihkan cadangan `pra-deploy-*` |
| Belum siap menutup akses alumni 1 Januari | Mundurkan `ends_at` aturan di `/admin/sales` |

# 9. Yang belum diverifikasi

Dari repositori ini hanya kode, rute, dan perintah yang bisa diperiksa. Yang **tidak** diperiksa:

- Semua isi server nyata: path PHP, `composer`, versi PHP/MySQL, ekstensi, `pdfinfo`/`clamscan`, user `www`, `sudo --preserve-env`, `flock`, cron, dan nama folder produksi `/www/wwwroot/vbat` (usulan).
- Nginx dan aaPanel (bagian 7, SSL, aturan berkas titik).
- Migrasi pada data staging yang nyata, dan dua proses yang benar-benar serentak pada satu pesanan (job CI `mysql` memakai database kosong dan satu koneksi).
- Latihan migrasi dengan `DB_DATABASE` ditimpa (bagian 6).
- `backup.sh` dan `restore-check.sh` dengan `mysqldump`/`mysql` sungguhan: hanya diperiksa `bash -n` dan dengan tiruan `mysqldump`/`mysql` di mesin pengembang; `shellcheck` tidak ada. Alur nyata dicoba pertama kali di B7 atau A2.
- Midtrans nyata (webhook, `/cancel` untuk VA belum dibayar), FCM nyata, Google OAuth nyata.
- Rilis bersama (bagian 1) hanya dicocokkan dengan commit aplikasi saat ditulis; periksa lagi sebelum deploy.
