---
id: BUG-005
judul: Siswa yang login di web diarahkan ke /dashboard lalu mendapat 403
severity: sedang
status: fixed
sumber: UAT 9 Des 2026 (juga 1 tes otomatis web gagal: siswa buka `/` dapat 302)
area: admin-web
lingkungan: lokal progress-lms 3c0be12
ditemukan: 2026-12-09
pemilik: ""
tags: [bug, web, routing, ux]
---

# BUG-005 · 403 untuk siswa di web

## Ringkasan
Panel web hanya untuk admin/sponsor/instruktur, tapi siswa tetap bisa login. Setelah login diarahkan ke `/dashboard` dan mendapat halaman 403 mentah.

## Langkah reproduksi
1. Buka `http://127.0.0.1:8000/login`.
2. Login sebagai siswa.
3. Amati redirect.

## Hasil yang diharapkan
Siswa melihat halaman ramah: "Akun siswa dipakai di aplikasi VBAT Ponsel" + tautan unduh Play Store/App Store + tombol keluar. Atau ditolak di form login dengan pesan yang sama.

## Hasil aktual
Redirect ke `/dashboard` → 403.

## Dampak & alasan severity
Sedang: membingungkan, terlihat seperti sistem rusak; tidak ada kebocoran data.

## Usulan perbaikan
Redirect berbasis role setelah login; halaman `/student-app` sederhana. Perbaiki tes `/` yang mengharapkan 200.

## Riwayat status
- 2026-12-09 · open
- 2026-12-13 · fixed · 915e9dd, 548ee30 (web) · tes: StudentWebLandingTest, AuthenticationTest, RbacMatrixTest, RegistrationTest, EmailVerificationTest · merged ke main
