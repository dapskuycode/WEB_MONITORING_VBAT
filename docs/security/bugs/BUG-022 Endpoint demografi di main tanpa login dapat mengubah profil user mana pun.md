---
id: BUG-022
judul: POST /api/v1/user/demographics di branch main tanpa login dan memilih user dari payload email/user_id
severity: tinggi
status: fixed
sumber: Temuan implementer Task 3 (hotfix BUG-006), 13 Des 2026
area: backend-api
lingkungan: branch main (dan staging/produksi yang deploy dari main); sudah tertutup di progress-lms 1e36152
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, otorisasi, hotfix]
---

# BUG-022 · Endpoint demografi di main dapat mengubah profil user mana pun tanpa login

## Ringkasan
Di branch `main`, route `POST /api/v1/user/demographics` tidak memakai `auth:sanctum` (`routes/api.php:39` di main). `DemographicApiController::updateDemographics` mengambil user dari token bila ada; bila tidak, dari `email` di payload, lalu `user_id`, lalu **siswa pertama di database**. Siapa pun tanpa login bisa mengubah nama, tanggal lahir, gender, domisili, nomor telepon/WhatsApp, alamat, dan akun media sosial user mana pun.

Di `progress-lms` (1e36152) hal ini sudah diperbaiki: route di dalam `auth:sanctum` dan `user_id`/`email` divalidasi `prohibited`. Masalahnya ada di kode yang ter-deploy dari `main`, sama seperti [[BUG-006 Endpoint aktivasi membership tanpa autentikasi|BUG-006]].

## Langkah reproduksi
1. Tanpa token: `POST /api/v1/user/demographics` dengan body `{"email":"<email korban>","name":"Diubah","phone":"0800"}`.
2. Cek data user korban.

## Hasil yang diharapkan
401 tanpa token. Dengan token, hanya profil pemilik token yang berubah; `user_id`/`email` di payload tidak bisa memilih user lain.

## Hasil aktual
200 dan profil korban berubah. Tanpa email/user_id pun, siswa pertama di database yang berubah.

## Bukti / lokasi kode
- `main:routes/api.php:39` — tanpa middleware auth.
- `main:app/Http/Controllers/Api/DemographicApiController.php` — fallback `User::where('email', ...)`, `User::find($validated['user_id'])`, `User::where('role','student')->first()`.
- Pola sama di `main`: `/track`, `/wishlist/toggle`, `/wishlist/user` publik dengan identitas dari payload (lihat [[BUG-015 Wishlist dan tracker menerima user_id atau email tanpa login|BUG-015]]).

## Dampak & alasan severity
Tinggi: perubahan data pribadi user mana pun tanpa autentikasi di lingkungan yang aktif dipakai (staging/UAT, dan produksi bila deploy dari main).

## Usulan perbaikan
Hotfix di branch dari `main` (bersama hotfix BUG-006): pindahkan route ke grup `auth:sanctum`, hapus fallback email/user_id/siswa pertama, identitas hanya dari token. Backport sekalian perbaikan BUG-015 (tracker/wishlist) ke hotfix. Tes: tanpa token 401; dengan token A + `email` B → hanya A yang berubah. Deploy hanya dengan persetujuan (Task 19).

## Riwayat status
- 2026-12-13 · open · dilaporkan implementer Task 3; dikonfirmasi lewat `git show main:...`.
- 2026-12-13 · fixed · 8a61a88, e0a688c (web) · tes: DemographicsIdentityTest · merged ke main
