---
id: BUG-011
judul: Akun sponsor bisa dibuat dengan email tidak valid dan password 1 karakter
severity: sedang
status: fixed
sumber: UAT 13 Des 2026 CRUD admin
area: admin-web
lingkungan: lokal (laporan C:\Users\Haidar Ali\Dev\vbat-local\UAT-VBAT-2026-12-13-crud-admin.md); belum dicek ulang di staging
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, validasi, keamanan, sponsor]
---

# BUG-011 · Akun sponsor bisa dibuat dengan email tidak valid dan password 1 karakter

## Ringkasan
Form pembuatan akun sponsor menerima email tanpa format yang benar dan password sepanjang 1 karakter.

## Langkah reproduksi
1. Admin web, tambah sponsor.
2. Isi email `abc` dan password `1`.
3. Simpan.

## Hasil yang diharapkan
Ditolak: email harus valid, password minimal 8 karakter (sesuai aturan akun lain).

## Hasil aktual
Akun tersimpan dan bisa dipakai login.

## Bukti / lokasi kode
- Validasi form sponsor tidak memakai `email` dan `Password::min(8)`.

## Dampak & alasan severity
Sedang: akun pihak luar dengan password lemah mudah ditebak, dan email tidak valid membuat notifikasi gagal.

## Usulan perbaikan
Samakan aturan dengan registrasi: `required|email|unique`, `Password::min(8)`.

## Riwayat status
- 2026-12-13 · open · dicatat dari laporan uji CRUD admin 13 Des.
- 2026-12-13 · fixed · efb0c01, be9a772 (web) · tes: SponsorAccountValidationTest · merged ke main
