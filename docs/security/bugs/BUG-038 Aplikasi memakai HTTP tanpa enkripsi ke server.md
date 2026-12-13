---
id: BUG-038
judul: Aplikasi memakai HTTP tanpa enkripsi ke server
severity: tinggi
status: in-progress
sumber: Review kode 13 Des 2026
area: mobile
lingkungan: MOCKUP-VBAT main 8a78678 (13 Des 2026), review kode
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, jaringan, tls]
---

# BUG-038 · Aplikasi memakai HTTP tanpa enkripsi ke server

## Ringkasan
Aplikasi memanggil API lewat `http://157.173.97.6:8088/api/v1` dan mengizinkan lalu lintas tanpa enkripsi di Android dan iOS. Password, token sesi, email, dan ID video kelas berbayar bisa disadap atau diubah oleh siapa pun di jaringan yang sama (Wi-Fi publik, hotspot konter).

## Langkah reproduksi
1. Pasang APK build saat ini di HP, sambungkan ke Wi-Fi yang lalu lintasnya bisa diamati (lab sendiri).
2. Login.
3. Amati request `POST /auth/login` dan header `Authorization` di jaringan.

## Hasil yang diharapkan
Semua request ke API memakai HTTPS. Build produksi menolak HTTP.

## Hasil aktual
Dari kode: URL default HTTP, `usesCleartextTraffic="true"`, `NSAllowsArbitraryLoads=true`. Request login, `/auth/me`, `/entitlements/access`, `/media/serve/video/...` (berisi `video_id`) dan `/wishlist/user?email=...` terkirim tanpa enkripsi.

## Bukti / lokasi kode
- `lib/core/config/app_config.dart:12` `_defaultApiUrl = 'http://157.173.97.6:8088/api/v1'`
- `android/app/src/main/AndroidManifest.xml:8` `android:usesCleartextTraffic="true"`
- `ios/Runner/Info.plist:71` `NSAllowsArbitraryLoads`
- `lib/core/utils/wishlist_helper.dart:66` email dikirim di query string

## Dampak & alasan severity
Tinggi: pengambilalihan akun dan pencurian akses kelas berbayar cukup dengan menyadap jaringan. Semua perbaikan otorisasi di backend tidak berarti bila token bisa dicuri di jalan.

## Usulan perbaikan
- Domain untuk API + sertifikat TLS (Let's Encrypt).
- Build produksi: `--dart-define=API_BASE_URL=https://...`; ganti default ke HTTPS.
- Hapus `usesCleartextTraffic`; bila perlu HTTP untuk dev, pakai `network_security_config` khusus debug.
- Hapus `NSAllowsArbitraryLoads`.
- Jangan kirim email di query `/wishlist/user` (backend sudah memakai token).
- Opsional: certificate pinning setelah domain stabil.

## Riwayat status
- 2026-12-13 · open · ditemukan saat review kode, lihat [[70 Review Keamanan Kode 2026-12-13]].
- 2026-12-13 · in-progress · 733e32f (mobile) · release memblokir HTTP, email tidak lagi di query wishlist · sisa: ganti URL default ke domain HTTPS
