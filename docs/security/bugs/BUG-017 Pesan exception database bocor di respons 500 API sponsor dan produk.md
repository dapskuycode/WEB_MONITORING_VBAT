---
id: BUG-017
judul: Pesan exception (termasuk SQL) bocor ke klien di respons 500 API sponsor dan produk
severity: rendah
status: fixed
sumber: Review kode 13 Des 2026 (perencanaan perbaikan bug UAT)
area: backend-api
lingkungan: lokal progress-lms 1e36152; berlaku juga saat APP_DEBUG=false
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, kebocoran-informasi]
---

# BUG-017 · Pesan exception bocor di respons 500

## Ringkasan
Blok `catch (\Throwable $e)` di controller sponsor dan produk mengembalikan `'errors' => ['general' => [$e->getMessage()]]`. Pesan exception database berisi nama tabel, kolom, constraint, bahkan potongan query. Ini tetap bocor walaupun `APP_DEBUG=false`, karena controller sendiri yang menaruhnya di JSON.

## Langkah reproduksi
1. Picu error database di endpoint tulis sponsor/produk, mis. constraint gagal atau kolom tidak ada di skema staging.
2. Amati body respons 500.

## Hasil yang diharapkan
Pesan umum ("Terjadi kesalahan, coba lagi"), exception dicatat di log lewat `report($e)`.

## Hasil aktual
Body berisi teks exception mentah.

## Bukti / lokasi kode
- `app/Http/Controllers/Api/SponsorApiController.php` (`store`, `update`, `destroy`).
- `app/Http/Controllers/Api/SponsorProductApiController.php` (`store`, `update`, `destroy`).
- `app/Http/Controllers/Api/HealthController.php` juga memakai `getMessage()` (perlu dicek apakah boleh untuk health check internal).

## Dampak & alasan severity
Rendah: tidak langsung bisa dieksploitasi, tetapi memberi peta skema database ke penyerang. Memperparah [[BUG-010 Email sponsor duplikat menyebabkan error 500|BUG-010]].

## Usulan perbaikan
Ganti dengan pesan generik dan `report($e)`. Tambah tes yang memaksa exception dan memastikan teks exception tidak muncul di respons.

## Riwayat status
- 2026-12-13 · open · ditemukan saat review kode untuk rencana perbaikan.
- 2026-12-13 · fixed · ccc92e8 (web) · tes: ErrorResponseLeakTest · merged ke main
