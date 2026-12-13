---
id: BUG-020
judul: Endpoint publik GET /api/v1/health membocorkan pesan exception database, storage, dan cache
severity: rendah
status: fixed
sumber: Temuan implementer Task 9 (perbaikan BUG-017), 13 Des 2026
area: backend-api
lingkungan: lokal progress-lms 1e36152; berlaku juga saat APP_DEBUG=false
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, kebocoran-informasi]
---

# BUG-020 · Endpoint health publik membocorkan pesan exception

## Ringkasan
`GET /api/v1/health` tidak memerlukan login (`routes/api.php:46`). Saat cek database, storage, atau cache gagal, `HealthController` menaruh `$e->getMessage()` mentah di field `data.checks.*.error`. Pesan PDO bisa berisi host, port, nama database, dan username. Siapa pun bisa membacanya saat terjadi gangguan.

## Langkah reproduksi
1. Buat koneksi database gagal (mis. kredensial salah atau server DB mati).
2. Panggil `GET /api/v1/health` tanpa token.
3. Amati body respons 503.

## Hasil yang diharapkan
Respons hanya memuat status per komponen (`ok`/`error`) tanpa teks exception. Exception dicatat di log lewat `report($e)`.

## Hasil aktual
`data.checks.database.error` (juga `storage`, `cache`) berisi teks exception mentah.

## Bukti / lokasi kode
- `app/Http/Controllers/Api/HealthController.php:61` (`checkDatabase`)
- `app/Http/Controllers/Api/HealthController.php:85` (`checkStorage`)
- `app/Http/Controllers/Api/HealthController.php:113` (`checkCache`)
- Sudah dicatat sebagai catatan di [[BUG-017 Pesan exception database bocor di respons 500 API sponsor dan produk|BUG-017]], tetapi di luar cakupan perbaikannya.

## Dampak & alasan severity
Rendah: hanya muncul saat ada gangguan, tetapi endpoint publik dan bisa memberi detail infrastruktur ke penyerang.

## Usulan perbaikan
Hapus key `error` dari respons dan panggil `report($e)` di tiap catch. Tambah tes yang memaksa exception (mis. mock `DB::connection()` atau disk storage) dan memastikan teks exception tidak muncul di respons, sementara status `degraded`/503 tetap benar.

## Riwayat status
- 2026-12-13 · open · dilaporkan implementer Task 9 saat memperbaiki BUG-017; dikonfirmasi di kode.
- 2026-12-13 · fixed · 48f9074 (web) · tes: HealthEndpointLeakTest · merged ke main
