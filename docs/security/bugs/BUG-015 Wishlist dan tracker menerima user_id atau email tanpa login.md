---
id: BUG-015
judul: Endpoint wishlist dan tracker menerima user_id/email dari klien tanpa login (IDOR)
severity: tinggi
status: fixed
sumber: Review kode 13 Des 2026 (perencanaan perbaikan bug UAT)
area: backend-api, mobile
lingkungan: lokal progress-lms 1e36152 (web), a1aeaf8 (mobile); belum diuji di staging
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, idor, privasi, wishlist]
---

# BUG-015 · Wishlist dan tracker menerima user_id atau email tanpa login

## Ringkasan
`POST /api/v1/wishlist/toggle`, `GET /api/v1/wishlist/user` dan `POST /api/v1/track` tidak memakai `auth:sanctum`. Identitas pengguna diambil dari field `user_id` atau `email` yang dikirim klien. Siapa pun tanpa login bisa membaca dan mengubah wishlist pengguna lain, cukup dengan menebak ID atau mengetahui email. Bila identitas kosong, `toggleWishlist` jatuh ke `user_id = 1` (biasanya akun admin).

## Langkah reproduksi
1. Tanpa header Authorization: `GET /api/v1/wishlist/user?user_id=9`. Respons berisi wishlist user 9.
2. Tanpa header Authorization: `POST /api/v1/wishlist/toggle` dengan `{"product_id": 1, "email": "<email user lain>"}`. Wishlist user itu berubah.
3. `POST /api/v1/wishlist/toggle` dengan `{"product_id": 1}` saja. Baris wishlist tercatat untuk user ID 1.
4. `POST /api/v1/track` dengan `user_id` sembarang. Log analitik tercatat atas nama user itu.

## Hasil yang diharapkan
Wishlist hanya untuk user yang login (401 tanpa token). Identitas selalu dari token, field `user_id`/`email` dari klien ditolak. Tracker anonim boleh, tetapi tidak boleh mengatasnamakan user lain.

## Hasil aktual
Semua request berhasil (2xx) dan memakai identitas dari payload.

## Bukti / lokasi kode
- `routes/api.php:62-64`: ketiga route di luar group `auth:sanctum`.
- `app/Http/Controllers/Api/TrackerApiController.php`: `logInteraction` (resolve `user_id`/`email`), `toggleWishlist` (`$userId = $userId ?? 1; // Fallback`), `getUserWishlist` (`$request->input('user_id')`).
- Mobile `lib/core/utils/analytics_tracker.dart:53-54, 113-114` mengirim `user_id` dan `email` di payload.

## Dampak & alasan severity
Tinggi: kebocoran data minat belanja pengguna, enumerasi email terdaftar, dan pencemaran data analitik yang dipakai sponsor (heat index, klik). Tidak butuh akun.

## Usulan perbaikan
Pindahkan `wishlist/toggle` dan `wishlist/user` ke group `auth:sanctum`, tolak field `user_id`/`email` dengan aturan `prohibited` (pola `StudentCourseController::validateIdentity`). Untuk `/track`, abaikan identitas dari payload dan pakai user dari token bila ada. Hapus fallback user 1. Mobile berhenti mengirim `user_id`/`email` dan memastikan token terkirim.

## Riwayat status
- 2026-12-13 · open · ditemukan saat review kode untuk rencana perbaikan BUG-001 s.d. BUG-014.
- 2026-12-13 · fixed · 58ceb58, dfe328e (web), b3dc39f (mobile) · tes: WishlistTrackerIdentityTest; analytics_tracker_test.dart · merged ke main
