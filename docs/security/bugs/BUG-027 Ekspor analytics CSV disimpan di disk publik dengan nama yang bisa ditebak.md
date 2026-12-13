---
id: BUG-027
judul: Ekspor analytics CSV admin disimpan di storage/app/public/exports dengan nama yang bisa ditebak, sehingga bisa diunduh tanpa login
severity: sedang
status: fixed
sumber: Temuan reviewer hotfix (Task 3 Extension 2), 13 Des 2026
area: backend-api
lingkungan: main dan progress-lms 1e36152
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, kebocoran-data, privasi]
---

# BUG-027 · Ekspor analytics CSV bisa diunduh publik

## Ringkasan
`AnalyticsEventService::exportToCsv` (`app/Services/AnalyticsEventService.php:214`) menulis file ke `storage/app/public/exports/analytics_{from}_{to}.csv`. Disk `public` tersaji tanpa login lewat symlink web `/storage/...`, dan di `main` juga lewat proxy `/api/v1/storage/...` (yang setelah hotfix BUG-025 mengizinkan CSV). Nama file hanya berisi rentang tanggal, jadi mudah ditebak. Isi ekspor adalah event analytics pengguna.

Di progress-lms, proxy API menolak CSV (whitelist gambar), sehingga `download_url` dari `AdminApiController.php:504` justru 404 di sana. Namun file tetap terbuka lewat symlink web `/storage/exports/...`.

## Langkah reproduksi (jangan dijalankan ke server nyata)
1. Admin memanggil endpoint ekspor analytics untuk rentang tanggal tertentu.
2. Tanpa login, buka `/storage/exports/analytics_<from>_<to>.csv` (atau `/api/v1/storage/exports/...` di main).

## Hasil yang diharapkan
File ekspor hanya bisa diunduh oleh super_admin lewat route yang diautentikasi. File disimpan di disk privat.

## Hasil aktual
File bisa diunduh siapa pun yang menebak rentang tanggal.

## Bukti / lokasi kode
- `app/Services/AnalyticsEventService.php:204-214` (`exportToCsv`)
- `app/Http/Controllers/Api/AdminApiController.php:491-504` (`download_url` ke `api/v1/storage/...`)

## Dampak & alasan severity
Sedang: data perilaku pengguna bisa bocor. Butuh admin pernah membuat ekspor, dan penyerang menebak rentang tanggal (mudah).

## Usulan perbaikan
Simpan ke disk `local` (privat) dengan nama acak (`Str::uuid()`), sajikan lewat route `auth:sanctum` + cek `isSuperAdmin()` (mis. `GET /api/v1/admin/analytics/exports/{file}`) dengan `Content-Disposition: attachment`. Validasi `from`/`to` sebagai tanggal sebelum dipakai di nama file. Hapus file lama dari `storage/app/public/exports` (dengan persetujuan, Task 19). Tes: guest dan non-admin 403/401; admin 200 attachment; file tidak ada di disk publik.

## Riwayat status
- 2026-12-13 · open · dilaporkan reviewer hotfix; dikonfirmasi di kode progress-lms (path baris 214).
- 2026-12-13 · fixed · c1ad68e (web) · tes: AnalyticsApiTest · merged ke main
