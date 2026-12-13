---
id: BUG-044
judul: Verifikasi membership publik tanpa throttle menampilkan nama
severity: rendah
status: fixed
sumber: Review kode 13 Des 2026
area: backend-api
lingkungan: WEB_MONITORING_VBAT main 71cae6d (13 Des 2026), review kode
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, privasi, rate-limit]
---

# BUG-044 · Verifikasi membership publik tanpa throttle menampilkan nama

## Ringkasan
`GET /api/v1/membership/verify/{nomor}` bisa dipanggil tanpa login dan tanpa batas kecepatan, dan mengembalikan nama lengkap pemilik. Nomor format lama berurutan (contoh `VBAT-2026-0009`) mudah ditebak. `/auth/register` juga tanpa throttle.

## Langkah reproduksi
1. Baca `routes/api.php:144` dan `MembershipController::verify`.
2. (Jangan diuji massal ke staging.)

## Hasil yang diharapkan
Endpoint dibatasi kecepatannya dan nama disamarkan.

## Hasil aktual
Tanpa throttle; respons memuat `user_name` lengkap.

## Bukti / lokasi kode
- `routes/api.php:144`, `:50`
- `app/Http/Controllers/Api/MembershipController.php:55`
- `app/Models/Membership.php:49` (format baru acak 6 hex per bulan)

## Dampak & alasan severity
Rendah: kebocoran nama anggota bila nomor ditebak; tidak membuka akses.

## Usulan perbaikan
`->middleware('throttle:30,1')` di verify dan register, samarkan nama (`Andi T.`), migrasikan nomor format lama ke format acak.

## Riwayat status
- 2026-12-13 · open · ditemukan saat review kode, lihat [[70 Review Keamanan Kode 2026-12-13]].
- 2026-12-13 · fixed · 9836546 (web) · tes: MembershipVerifyPrivacyTest · nomor lama tidak dimigrasi
