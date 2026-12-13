---
id: BUG-041
judul: Alur lupa password hanya tampilan tanpa API
severity: sedang
status: fixed
sumber: Review kode 13 Des 2026
area: mobile
lingkungan: MOCKUP-VBAT main 8a78678 (13 Des 2026), review kode
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, auth, ux]
---

# BUG-041 · Alur lupa password hanya tampilan tanpa API

## Ringkasan
Halaman Lupa Password, OTP, dan Buat Password Baru tidak memanggil server. Tombol Verifikasi langsung pindah ke halaman reset, dan tombol simpan langsung ke login. Pengguna mengira password sudah diganti padahal tidak.

## Langkah reproduksi
1. Di halaman login, tekan Lupa Password.
2. Isi email, lanjut, isi OTP sembarang, tekan Verifikasi.
3. Isi password baru, simpan, lalu coba login dengan password baru.

## Hasil yang diharapkan
Alur memanggil endpoint reset di server (OTP sekali pakai, kedaluwarsa, throttle), atau menu disembunyikan sampai siap.

## Hasil aktual
OTP apa pun diterima, password tidak berubah, login dengan password baru gagal.

## Bukti / lokasi kode
- `lib/features/auth/presentation/pages/forgot_password_page.dart:107`
- `otp_verification_page.dart:98` (Kirim Ulang kosong), `:115`
- `reset_password_page.dart:158`
- Backend `routes/api.php` belum punya endpoint lupa password

## Dampak & alasan severity
Sedang: tidak membuka akses, tetapi menyesatkan pengguna dan akan menambah tiket bantuan.

## Usulan perbaikan
Sembunyikan menu atau arahkan ke WhatsApp admin untuk sementara. Saat dibangun: `POST /auth/forgot-password` + `POST /auth/reset-password` dengan token/OTP acak, kedaluwarsa 10–15 menit, throttle per email dan IP, respons sama untuk email terdaftar atau tidak.

## Riwayat status
- 2026-12-13 · open · ditemukan saat review kode, lihat [[70 Review Keamanan Kode 2026-12-13]].
- 2026-12-13 · in-progress · 8898279, 2416e9d (web) · tes: PasswordResetCodeTest · sisa: sambungkan 3 halaman aplikasi ke API
- 2026-12-13 · fixed · 695498a (mobile) · tes: auth_session_test.dart (forgot/reset, 422, 429) · halaman lupa password, OTP 6 digit, reset password tersambung ke API; uji manual di HP disarankan
