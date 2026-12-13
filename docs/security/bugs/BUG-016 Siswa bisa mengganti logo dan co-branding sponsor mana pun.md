---
id: BUG-016
judul: Siswa (dan user non-sponsor lain) bisa mengganti logo dan aset co-branding sponsor mana pun
severity: kritis
status: fixed
sumber: Review kode 13 Des 2026 (perencanaan perbaikan bug UAT)
area: backend-api
lingkungan: lokal progress-lms 1e36152; belum diuji di staging
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, otorisasi, sponsor, upload]
---

# BUG-016 · Siswa bisa mengganti logo dan co-branding sponsor mana pun

## Ringkasan
`POST /api/v1/sponsors/{id}/logo` hanya menolak user ber-role sponsor yang bukan pemilik. User ber-role lain (siswa, teknisi, instruktur) lolos karena kondisinya `$user->isSponsor() && ...`. `POST /api/v1/sponsors/{id}/co-branding` sama sekali tidak memeriksa role atau kepemilikan, hanya memeriksa tier Diamond. Siswa dengan akun gratis bisa mengganti logo sponsor mana pun, serta header banner dan splash logo sponsor Diamond.

## Langkah reproduksi
1. Login sebagai siswa, ambil token Sanctum.
2. `POST /api/v1/sponsors/{id}/logo` (multipart `logo` = gambar PNG) untuk sponsor milik orang lain.
3. `POST /api/v1/sponsors/{id_diamond}/co-branding` (multipart `header_banner` = gambar).

## Hasil yang diharapkan
403 untuk siswa. Logo hanya boleh diganti admin atau pemilik sponsor. Co-branding hanya admin atau pemilik sponsor Diamond.

## Hasil aktual
Keduanya 200, file tersimpan dan `logo_path` / `co_branding_header_url` berubah.

## Bukti / lokasi kode
- `app/Http/Controllers/Api/SponsorApiController.php:388-397` (`uploadLogo`, cek hanya untuk role sponsor).
- `app/Http/Controllers/Api/SponsorApiController.php:435-451` (`uploadCoBranding`, tanpa cek user).
- Route di group `auth:sanctum` saja (`routes/api.php:231-232`), sama dengan [[BUG-001 Akun siswa bisa mengubah sponsor|BUG-001]].

## Dampak & alasan severity
Kritis: defacement konten beranda dan splash screen aplikasi, merusak nilai paket Diamond. Bisa dieksploitasi akun gratis. Sama kelasnya dengan BUG-001.

## Usulan perbaikan
Tangani bersama BUG-001 lewat `SponsorPolicy` (ability `uploadMedia`: admin semua; sponsor hanya miliknya; role lain tolak). Nama file disimpan dengan `store()` (ekstensi dari MIME, bukan dari nama asli klien).

## Riwayat status
- 2026-12-13 · open · ditemukan saat review kode untuk rencana perbaikan BUG-001.
- 2026-12-13 · fixed · becb7f1 (web) · tes: SponsorAuthorizationTest · merged ke main
