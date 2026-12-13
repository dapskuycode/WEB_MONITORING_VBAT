---
id: BUG-033
judul: LegacyDataSeeder dan SponsorTierAccountsSeeder memakai updateOrCreate sehingga setiap db:seed mereset password akun (admin123/sponsor123/password) dan mengganti nama akun yang sudah ada
severity: tinggi
status: fixed
sumber: Review akhir sebelum merge ke main, 13 Des 2026
area: staging-infra
lingkungan: fix/uat-bugs-2026-12 c937764, staging
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, seeder, akun]
---

# BUG-033 · db:seed mereset password akun nyata

## Ringkasan
Seeder akun default memakai `User::updateOrCreate(['email' => ...], [... 'password' => Hash::make(...)])`. Bila email sudah ada, password dan nama ikut ditimpa. Setiap `php artisan db:seed` di staging (mis. saat deploy) mengembalikan password super admin ke `admin123`, owner ke `owner123`, akun sponsor ke `sponsor123`, dan siswa contoh ke `password`. Password yang sudah diganti pengguna hilang dan password default yang terdokumentasi kembali berlaku.

## Langkah reproduksi (lokal)
1. Jalankan `php artisan db:seed`.
2. Ganti password `admin@vbatponsel.com` dan nama akun sponsor.
3. Jalankan `php artisan db:seed` lagi.
4. Login dengan `admin123`.

## Hasil yang diharapkan
Akun yang sudah ada tidak diubah password maupun namanya. Password default hanya diset saat akun pertama kali dibuat.

## Hasil aktual
Login dengan `admin123` berhasil lagi; nama akun kembali ke nilai seeder.

## Bukti / lokasi kode
- `database/seeders/LegacyDataSeeder.php:25,38,62,89`
- `database/seeders/SponsorTierAccountsSeeder.php:79-83`

## Dampak & alasan severity
Tinggi: siapa pun yang tahu password default (tertulis di seeder/dokumentasi) bisa login sebagai super admin di staging setelah seeder dijalankan ulang.

## Usulan perbaikan
Ganti dengan `User::firstOrCreate` (password/nama hanya diisi saat create). Tes: user yang sudah ada dengan password dan nama yang diubah tetap sama setelah seeder dijalankan ulang; tes seeder lama tetap hijau.

## Riwayat status
- 2026-12-13 · open · ditemukan saat review akhir sebelum merge ke main.
- 2026-12-13 · fixed · diperbaiki di branch fix/final-wave, commit 1231299 (dengan tes regresi).
