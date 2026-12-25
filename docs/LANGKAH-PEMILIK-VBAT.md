# Langkah Pemilik VBAT: dari staging sampai rilis

Diperbarui 25 Desember 2026. Hanya Anda yang bisa mengerjakan atau memutuskan langkah-langkah di sini. Semua langkah kode sudah selesai.

**Tenggat paling dekat: 28 Desember 2026.** Akses gratis alumni berakhir **1 Januari 2027 pukul 23.59 WIB**. Akses tertutup pada detik 23:59:59.

---

## 0. Posisi sekarang

| | Status |
|---|---|
| Kode web | Semua sudah di `main` (PR #4 merged, 26 Des). Hanya ada branch `main`; branch lain disimpan sebagai tag `archive/*`. |
| Kode mobile | Semua sudah di `main` (PR #1 merged). Hanya ada branch `main`. |
| Staging | `http://157.173.97.6:8088`, versi terbaru. Smoke test 8/8 lulus. Scheduler dan queue worker hidup. |
| UAT staging | UAT-WEB 29 lulus, 0 gagal, 6 tertahan. UAT-SYS 9 lulus, 0 gagal, 15 tertahan. Kasus yang tertahan menunggu langkah di dokumen ini. |
| Penulis Claude | Tidak ada di commit maupun kode. |

File `.env` staging ada di `/www/wwwroot/vbat-staging/.env`. Bukan lewat chat, buka dengan **aaPanel → Files**. Setiap kali selesai mengubah `.env`, jalankan perintah ini di Terminal aaPanel, atau minta saya yang menjalankannya:

```bash
cd /www/wwwroot/vbat-staging && sudo -u www php artisan config:cache
```

> Jangan kirim password, kunci, atau isi `.env` lewat chat. Cukup kabari "sudah diisi", lalu saya uji.

---

## 1. Paling lambat 28 Desember: supaya alumni aktif sebelum 1 Januari

### 1.1 Daftar email alumni (wajib)
- [ ] Siapkan file CSV dengan satu email per baris, atau daftar email biasa.
- [ ] Pilih satu cara:
  - **(a)** Masuk `/admin/sales` → tab **Aturan Akses & Promo** → aturan **Alumni Free Premium**. Unggah CSV atau tempel daftarnya, lalu simpan.
  - **(b)** Kirim file CSV-nya ke saya, nanti saya yang mengimpor.
- [ ] Setelah daftar masuk, aktifkan aturan **Alumni Free Premium** dan paket **Perpanjangan Tahunan Rp100.000**. Keduanya sekarang **nonaktif**. Langkah ini juga bisa saya kerjakan.
- Alumni hanya mendapat akses kalau emailnya terbukti miliknya (lewat "Lupa sandi") atau dikonfirmasi admin.

### 1.2 SMTP (agar "Lupa sandi" dan email lain terkirim)
Isi di `.env` staging. Mailbox yang sudah dipakai `vbatponsel.id` boleh dipakai juga.
```
MAIL_MAILER=smtp
MAIL_SCHEME=            # kosong untuk STARTTLS port 587, atau smtps untuk port 465
MAIL_HOST=
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=
MAIL_FROM_NAME="VBAT Ponsel"
```
- [ ] Isi, jalankan `config:cache`, lalu kabari saya. Saya akan menguji "Lupa sandi".

### 1.3 Midtrans sandbox (agar pembayaran bisa diuji)
- [ ] Buka `dashboard.sandbox.midtrans.com` → **Settings → Access Keys**, lalu isi:
```
MIDTRANS_SERVER_KEY=
MIDTRANS_CLIENT_KEY=
MIDTRANS_IS_PRODUCTION=false
```
- [ ] Di dashboard Midtrans: **Settings → Payment → Notification URL** = `http://157.173.97.6:8088/api/v1/webhooks/midtrans`
- [ ] **Finish Redirect URL** = `http://157.173.97.6:8088/payment/finish`
- Setelah itu saya menjalankan Checkpoint 1: transaksi VA dan QRIS harus membuka kelas, premium, dan KTA, lalu sisa kasus UAT pembayaran.
- [ ] Beri persetujuan untuk menjalankan `payments:backfill-grants --apply`. Dry run di staging menunjukkan 0, jadi tidak ada data yang berubah.

---

## 2. Agar sisa fitur di staging bisa diuji

| Langkah | Isi di `.env` staging | Didapat dari |
|---|---|---|
| [ ] Push notification | `LMS_FCM_PROJECT_ID=` dan `LMS_FCM_CREDENTIALS=/www/wwwroot/vbat-staging/storage/app/private/fcm.json` | Firebase Console → Project settings → Service accounts → **Generate new private key**. Unggah JSON-nya ke path itu lewat aaPanel. File harus bisa dibaca user `www`. |
| [ ] Video YouTube | `YOUTUBE_API_KEY=` | Google Cloud Console → aktifkan **YouTube Data API v3** → Credentials → API key. Sampai kunci ini diisi, video uji tetap draft. |
| [ ] Login Google | `GOOGLE_CLIENT_IDS=<web client id>,<android client id>` | Google Cloud Console → OAuth consent screen, lalu buat OAuth Client tipe **Web** dan **Android** (package `id.nawa.vbat.vbat_ponsel`, SHA-1 dari keystore di langkah 4). |
| [ ] Nomor WhatsApp | `VBAT_SUPPORT_WHATSAPP=` (CS umum) dan `VBAT_VIP_WHATSAPP=` (Pak Tomi, **harus berbeda**) | Anda |

**Akun uji staging.** Akun berlabel `[UAT]` sudah ada: super admin, instruktur, sponsor Gold, sponsor Kontribusi, siswa, dan alumni. Password dan kode 2FA-nya hanya tersimpan terenkripsi di laptop ini. Untuk melihatnya, jalankan di PowerShell Anda:
```powershell
Import-Clixml "$env:USERPROFILE\.ssh\vbat-staging-uat-accounts.xml" |
  ForEach-Object { $_.Key; $_.Credential.UserName; $_.Credential.GetNetworkCredential().Password }
```

---

## 3. Keputusan yang Anda perlukan

Jawab di chat; nomornya cukup. Sampai Anda menjawab, sistem memakai perilaku yang tertulis di kolom "Sekarang".

| # | Pertanyaan | Sekarang |
|---|---|---|
| 1 | **Domain resmi:** apakah `vbatponsel.id` (sekarang aplikasi lama, Laravel 12) akan diganti aplikasi baru ini, atau aplikasi baru memakai subdomain? Ini harus final sebelum QR sertifikat dan KTA dicetak. | Belum ada domain. Staging masih HTTP. |
| 2 | Apakah kuota push bulanan sponsor ditegakkan? Permintaan apa saja yang dihitung? | Tidak ditegakkan |
| 3 | Apakah jumlah slot kampanye per tier dibatasi? | Yang dibatasi hanya jenis kampanyenya |
| 4 | Apakah Card Slider dibatasi menurut tier? | Tidak |
| 5 | Kuota push tier Kontribusi: 12 per bulan (nilai di staging) atau 0 (nilai seeder)? | 12 di staging |
| 6 | Apakah kartu analitik ikut filter tanggal? | Hanya ekspor Excel yang ikut |
| 7 | Apakah halaman "lupa sandi" di web perlu berhenti memberi tahu bahwa email belum terdaftar? | Masih memberi tahu |
| 8 | Apakah email bisa dipakai daftar lagi setelah akunnya dihapus admin? | Tidak bisa |
| 9 | Apakah penghapusan akun oleh admin juga menghapus data pribadi? Termasuk akun lama yang dihapus tanpa catatan siapa penghapusnya. | Akun hanya disembunyikan |
| 10 | Nama direktur LPK Quantum dan gambar tanda tangan untuk PDF sertifikat. | PDF belum memuat keduanya |
| 11 | Teks persetujuan pengguna (`consent`). Saat ini hanya ada teks uji `[UAT]`. | Teks uji |
| 12 | Apakah fitur ikon tier dari `haidarreview` masih dipakai? Branch-nya sudah disimpan sebagai tag `archive/haidarreview` (bentrok dengan `main`). | Tidak digabung |
| 13 | Paket `clamav` dan `poppler-utils` sudah terpasang di server bersama, karena runbook mewajibkannya untuk memindai PDF. Dibiarkan atau dicopot? | Terpasang. Hanya `clamav-freshclam` yang berjalan. |
| 14 | Bacaan offline lebih dari 24 jam tidak tercatat di server. Perlu lebih lama? | 24 jam |
| 15 | Penjualan kelas digital lewat Midtrans di aplikasi Play Store: sudah cek kebijakan pembayaran Google Play? | Belum dicek |

---

## 4. Sebelum rilis ke Play Store

- [ ] **Domain dan HTTPS (T40).** Setelah keputusan #1:
  - di aplikasi baru, buat situs di aaPanel dengan SSL Let's Encrypt;
  - siapkan subdomain staging HTTPS, misalnya `staging.<domain>`, supaya APK rilis bisa diuji;
  - di vhost nginx, tambahkan `client_max_body_size 50m;`, karena nginx sistem hanya mengizinkan 1 MB. **`vbatponsel.id` sekarang juga terkena batas 1 MB.**
- [ ] **Keystore rilis (T41).** Buat sekali, lalu simpan cadangannya di dua tempat aman. Kalau keystore hilang, aplikasi tidak bisa diperbarui lagi. Bisa dibuat di komputer mana pun yang punya Java (`keytool`):
  ```powershell
  keytool -genkeypair -v -keystore vbat-upload.jks -alias vbat -keyalg RSA -keysize 2048 -validity 10000
  ```
  Lalu buat `VBAT-MOBILE/android/key.properties`, yang tidak ikut ke git:
  ```
  storeFile=<path lengkap ke vbat-upload.jks>
  storePassword=...
  keyAlias=vbat
  keyPassword=...
  ```
- [ ] **Firebase produksi (T42).**
  - Buat app Android `id.nawa.vbat.vbat_ponsel`.
  - Isi `VBAT-MOBILE/release.env.json`, yang tidak ikut ke git: `GOOGLE_SERVER_CLIENT_ID`, `APP_LINK_HOST`, `FIREBASE_PUSH_ENABLED=true`, `FIREBASE_PROJECT_ID`, `FIREBASE_API_KEY`, `FIREBASE_APP_ID`, `FIREBASE_MESSAGING_SENDER_ID`.
- [ ] **App Links / QR (T43).** Setelah Play Console aktif, salin SHA-256 dari **App integrity → App signing**, lalu isi `VBAT_ANDROID_SHA256=` di `.env` server.
- [ ] **Build rilis.** Butuh JDK 17 di komputer yang dipakai build:
  ```powershell
  powershell -ExecutionPolicy Bypass -File tool\build_release.ps1 -ApiBaseUrl https://<domain>/api/v1
  ```
- [ ] **Play Console (T46).** Buat aplikasi, isi listing dan kebijakan privasi, lalu rilis bertahap ke jalur internal testing dulu. Naikkan `VBAT_MIN_APP_VERSION` hanya setelah versi baru ada di Play Store.

---

## 5. UAT di HP (T45)

- [ ] Ambil APK debug, yang sudah mengarah ke staging: GitHub → repo **MOCKUP-VBAT** → **Actions** → workflow **tests** → **Run workflow** pada branch `main`. Setelah selesai, unduh artifact **vbat-debug-apk-…**; artifact itu disimpan 14 hari.
- [ ] Pasang di HP Android uji, lalu jalankan `VBAT-MOBILE/docs/testing/uat-mobile.md` (48 kasus). Pakai akun `[UAT]` dari bagian 2.
- [ ] Isi kolom Status. Kirim kasus yang gagal ke saya beserta screenshot.
- UAT web ada di `VBAT-WEBSITE/docs/testing/uat-web.md`. Hasil otomatis yang sudah dijalankan tercatat di `docs/testing/runs/2026-12-25-staging.md`.

---

## 6. Menuju produksi

- [x] Merge PR #4 (web) dan PR #1 (mobile) ke `main` — selesai.
- [ ] Jalankan deploy produksi mengikuti `VBAT-WEBSITE/deployment-runbook.md` bagian **A0**, dari atas ke bawah. Saya bisa menjalankannya setelah Anda menyetujui.
- [ ] Sebelum produksi, hapus data uji `[UAT]` di staging (T22). Saya bisa membersihkannya kalau Anda minta.
- [ ] Seminggu setelah deploy, hapus berkas cadangan `pra-deploy-*` (runbook langkah 21).

---

## Ringkasan: yang saya butuhkan dari Anda

1. Daftar email alumni **(28 Des)**
2. SMTP di `.env` **(28 Des)**
3. Kunci Midtrans sandbox, plus URL notifikasi di dashboard Midtrans
4. Jawaban keputusan #1–#15
5. Firebase, `YOUTUBE_API_KEY`, client ID Google, dan nomor WhatsApp
6. Keystore, Play Console, dan orang untuk UAT di HP
