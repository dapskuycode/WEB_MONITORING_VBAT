---
id: BUG-025
judul: GET /api/v1/media-file dan /api/v1/storage/{path} di branch main rentan path traversal (bisa membaca .env)
severity: kritis
status: fixed
sumber: Temuan reviewer Task 3 (hotfix), 13 Des 2026
area: backend-api
lingkungan: branch main (staging/produksi yang deploy dari main); progress-lms 1e36152 sudah memakai PublicMediaController dengan pengecekan realpath dan whitelist MIME gambar
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, path-traversal, kebocoran-rahasia, hotfix]
---

# BUG-025 · Path traversal di proxy media main

## Ringkasan
Di `main`, closure route `GET /api/v1/media-file?path=...` dan `GET /api/v1/storage/{path}` (publik, `routes/api.php:283-323` di branch hotfix yang berbasis main) memasukkan `path` mentah ke `storage_path('app/public/'.$path)` lalu `public_path($path)` tanpa pengecekan `..`, realpath, atau batas direktori, dan tanpa whitelist tipe file. `?path=../.env` jatuh ke `public_path('../.env')` = file `.env` proyek, yang berisi APP_KEY, kredensial database, mail, dan payment gateway.

## Langkah reproduksi (jangan dijalankan ke server nyata)
1. `GET /api/v1/media-file?path=../.env` tanpa token.
2. Respons berisi isi `.env`.

## Hasil yang diharapkan
404 untuk path di luar `storage/app/public` dan `public/`, dan untuk file yang bukan gambar.

## Hasil aktual
File di luar direktori publik bisa dibaca (berdasarkan pembacaan kode; tidak dieksploitasi).

## Bukti / lokasi kode
- `main:routes/api.php` bagian "6. Storage File Proxy with CORS" (`/media-file` dan `/storage/{path}`).
- Pembanding aman: progress-lms `app/Http/Controllers/Api/PublicMediaController.php` (tolak `..`, `\`, NUL; `realpath` + prefix; whitelist MIME gambar).

## Dampak & alasan severity
Kritis: kebocoran APP_KEY (pemalsuan session/cookie terenkripsi) dan kredensial database ke siapa pun.

## Usulan perbaikan
Hotfix minimal di main: kedua closure menolak path yang mengandung `..`, `\`, atau NUL; resolve `realpath` dan pastikan berada di dalam `storage/app/public` atau `public/`; hanya sajikan MIME gambar (jpeg, png, gif, webp, avif — tanpa SVG, lihat [[BUG-018 Proxy media publik menyajikan SVG unggahan pengguna|BUG-018]]). Tes: `../.env`, `..%2F.env`, path absolut, dan file non-gambar → 404; gambar valid → 200.

**Tindakan operasional (Task 19, perlu persetujuan):** cek access log staging untuk request `media-file`/`storage` berisi `..`. Bila ada, rotasi APP_KEY, password database, dan semua secret di `.env`.

## Riwayat status
- 2026-12-13 · open · dilaporkan reviewer Task 3; dikonfirmasi dengan membaca `routes/api.php` di branch hotfix (berbasis main).
- 2026-12-13 · fixed · 5732499, 637705f, dab8ab0 (web) · tes: PublicMediaProxyTest · merged ke main
