---
id: BUG-010
judul: Email sponsor duplikat menyebabkan error 500
severity: sedang
status: fixed
sumber: UAT 13 Des 2026 CRUD admin
area: admin-web
lingkungan: lokal (laporan C:\Users\Haidar Ali\Dev\vbat-local\UAT-VBAT-2026-12-13-crud-admin.md); belum dicek ulang di staging
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, validasi, sponsor]
---

# BUG-010 · Email sponsor duplikat menyebabkan error 500

## Ringkasan
Membuat akun sponsor dengan email yang sudah terdaftar menghasilkan halaman error 500, bukan pesan validasi.

## Langkah reproduksi
1. Admin web, menu Sponsor, tambah sponsor.
2. Isi email yang sudah dipakai user lain.
3. Simpan.

## Hasil yang diharapkan
Pesan validasi "Email sudah digunakan" di form.

## Hasil aktual
Error 500 (pelanggaran unique constraint di database).

## Bukti / lokasi kode
- Form request pembuatan sponsor tidak punya aturan `unique:users,email`.

## Dampak & alasan severity
Sedang: admin bingung, dan bila APP_DEBUG menyala (lihat [[BUG-006 Endpoint membership tanpa login di staging|BUG-006]]) stack trace bocor.

## Usulan perbaikan
Tambah `unique:users,email` (dan ignore id saat edit) di validasi.

## Riwayat status
- 2026-12-13 · open · dicatat dari laporan uji CRUD admin 13 Des.
- 2026-12-13 · fixed · f750807 (web) · tes: SponsorAccountValidationTest · merged ke main
