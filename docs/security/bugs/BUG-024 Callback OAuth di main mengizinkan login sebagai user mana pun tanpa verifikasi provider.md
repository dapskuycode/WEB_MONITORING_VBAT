---
id: BUG-024
judul: POST /api/v1/auth/oauth/callback di branch main menerbitkan token untuk akun mana pun berdasarkan email dari payload, tanpa verifikasi ke provider
severity: kritis
status: fixed
sumber: Temuan reviewer Task 3 (hotfix), 13 Des 2026
area: backend-api
lingkungan: branch main (staging/produksi yang deploy dari main); progress-lms 1e36152 sudah menonaktifkan endpoint (503 OAUTH_UNAVAILABLE)
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, autentikasi, account-takeover, hotfix]
---

# BUG-024 · Callback OAuth di main = login sebagai siapa pun

## Ringkasan
Di `main`, `OAuthController::callback` (route publik `routes/api.php:36`) hanya memvalidasi bentuk payload `provider_user.{id,email,...}` lalu memanggil `SocialLoginService::handleCallback`. Tidak ada verifikasi ID token ke Google/Apple. Bila `provider_user.email` cocok dengan user yang ada, service menautkan provider baru ke user itu (`User::where('email', $email)->first()`) dan controller mengembalikan `createToken('mobile-app')`. Siapa pun bisa mendapat token API untuk akun mana pun, termasuk super_admin.

## Langkah reproduksi (jangan dijalankan ke server nyata)
1. `POST /api/v1/auth/oauth/callback` tanpa token, body `{"provider":"apple","provider_user":{"id":"x-123","email":"<email korban>"}}`.
2. Respons berisi token Sanctum milik korban.

## Hasil yang diharapkan
Endpoint menolak (atau memverifikasi ID token ke provider di server). Tidak ada token yang diterbitkan berdasarkan email dari klien.

## Hasil aktual
Token akun korban diterbitkan.

## Bukti / lokasi kode
- `main:routes/api.php:36` (publik)
- `main:app/Http/Controllers/Api/OAuthController.php` (`callback`)
- `app/Services/SocialLoginService.php:37-39` (tautkan ke user berdasarkan email)
- progress-lms: `OAuthController::callback` sudah mengembalikan 503 `SSO belum tersedia. Gunakan email dan kata sandi.`

## Dampak & alasan severity
Kritis: pengambilalihan akun apa pun tanpa kredensial, termasuk admin. Juga meniadakan perbaikan [[BUG-022 Endpoint demografi di main tanpa login dapat mengubah profil user mana pun|BUG-022]] dan [[BUG-015 Wishlist dan tracker menerima user_id atau email tanpa login|BUG-015]].

## Usulan perbaikan
Hotfix: samakan dengan progress-lms — `callback` mengembalikan 503 `OAUTH_UNAVAILABLE` dengan pesan yang sama, tanpa memanggil service. SSO baru diaktifkan lagi setelah ada verifikasi ID token Google/Apple di server (pekerjaan terpisah). Tes: POST dengan email user yang ada → 503, tidak ada token baru, tidak ada baris `oauth_providers` baru. Setelah deploy: cabut token `mobile-app` yang mencurigakan bila log menunjukkan penyalahgunaan.

## Riwayat status
- 2026-12-13 · open · dilaporkan reviewer Task 3; dikonfirmasi lewat `git show main:...` (kode saja, tidak dieksploitasi).
- 2026-12-13 · fixed · 5b0cfed, e0a688c (web) · tes: OAuthCallbackDisabledTest · merged ke main
