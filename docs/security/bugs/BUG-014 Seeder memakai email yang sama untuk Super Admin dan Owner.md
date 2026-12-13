---
id: BUG-014
judul: Seeder memakai email yang sama untuk Super Admin dan Owner
severity: rendah
status: fixed
sumber: UAT 13 Des 2026 CRUD admin (seeder)
area: backend-api
lingkungan: WEB_MONITORING_VBAT 5aebf5f (23 Okt 2026), dan versi lokal UAT
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, seeder, akun]
---

# BUG-014 · Seeder memakai email yang sama untuk Super Admin dan Owner

## Ringkasan
LegacyDataSeeder membuat Super Admin dan Owner dengan email yang sama, jadi baris kedua menimpa yang pertama dan password admin123 berubah menjadi owner123.

## Langkah reproduksi
1. Jalankan `php artisan db:seed` (LegacyDataSeeder) di database kosong.
2. Coba login `admin@vbatponsel.com` / `admin123`.

## Hasil yang diharapkan
Dua akun terpisah dengan email berbeda, masing-masing bisa login dengan password yang didokumentasikan.

## Hasil aktual
Login admin123 gagal, yang berlaku owner123, dan hanya ada satu akun.

## Bukti / lokasi kode
- `database/seeders/LegacyDataSeeder.php` baris 26 dan 39: keduanya `['email' => 'admin@vbatponsel.com']` (WEB_MONITORING_VBAT 5aebf5f).

## Dampak & alasan severity
Rendah: hanya lingkungan dev/UAT, tetapi membuat penguji salah login dan role Super Admin hilang.

## Usulan perbaikan
Pakai email berbeda untuk Owner (mis. `owner@vbatponsel.com`) dan perbarui dokumentasi akun uji.

## Riwayat status
- 2026-12-13 · open · dicatat dari laporan uji CRUD admin 13 Des.
- 2026-12-13 · fixed · 6dba8d9 (web) · tes: LegacyDataSeederTest · merged ke main
