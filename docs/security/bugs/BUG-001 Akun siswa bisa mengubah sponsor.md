---
id: BUG-001
judul: Akun siswa bisa membuat, mengubah dan menghapus sponsor lewat API
severity: kritis
status: fixed
sumber: UAT 9 Des 2026
area: backend-api
lingkungan: lokal progress-lms 3c0be12 (terbukti); staging main (kode sama, belum diuji di staging)
ditemukan: 2026-12-09
pemilik: ""
tags: [bug, keamanan, otorisasi, sponsor]
---

# BUG-001 · Akun siswa bisa mengubah sponsor

## Ringkasan
Route `POST/PUT/DELETE /api/v1/sponsors` hanya dilindungi `auth:sanctum` tanpa cek role atau kepemilikan. Siswa biasa bisa membuat, mengubah, menghapus sponsor mana pun, termasuk memasang tier diamond. Akun sponsor juga bisa mengubah sponsor milik pihak lain.

## Langkah reproduksi
1. Login sebagai siswa (`qa-android@example.test`) di backend lokal, ambil token Sanctum.
2. `POST /api/v1/sponsors` dengan payload sponsor baru dan `tier=diamond`.
3. `PUT /api/v1/sponsors/{id}` untuk sponsor milik pihak lain.
4. `DELETE /api/v1/sponsors/{id}`.

## Hasil yang diharapkan
403 untuk siswa. Sponsor hanya boleh mengubah entitas miliknya, tanpa bisa mengubah tier. Hanya admin yang bisa membuat/menghapus sponsor dan mengatur tier/frekuensi tayang.

## Hasil aktual
Semua request berhasil (2xx). Data sponsor berubah.

## Bukti / lokasi kode
- Route group `/api/v1/sponsors` di `routes/api.php` (WEB_MONITORING_VBAT), middleware `auth:sanctum` saja.
- Sponsor uji di lokal sudah dihapus lagi.

## Dampak & alasan severity
Kritis: merusak konten beranda (hero slider, sponsor slider, Best Deal) dan model bisnis sponsor berbasis frekuensi. Bisa dieksploitasi siapa pun yang punya akun gratis.

## Usulan perbaikan
Tambah Policy `SponsorPolicy` (admin: semua; sponsor: update miliknya tanpa field tier/frekuensi; siswa: tolak). Pakai `authorizeResource`. Tambah feature test per role. Audit route tulis lain dengan pola sama.

## Riwayat status
- 2026-12-09 · open · terbukti di lokal; staging belum disentuh.
- 2026-12-13 · fixed · be8fc60, f92298f, af901a4 (web) · tes: SponsorAuthorizationTest, ApiWriteRouteAuthorizationAuditTest · merged ke main
