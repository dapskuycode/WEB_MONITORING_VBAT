---
id: BUG-018
judul: Proxy media publik /api/v1/storage menyajikan SVG dari disk unggahan pengguna
severity: sedang
status: fixed
sumber: Review kode 13 Des 2026 (perencanaan perbaikan BUG-008)
area: backend-api
lingkungan: lokal progress-lms 1e36152; belum diuji di staging
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, xss, upload]
---

# BUG-018 · Proxy media publik menyajikan SVG unggahan pengguna

## Ringkasan
`PublicMediaController::serve` (route `GET /api/v1/storage/{path}` dan `GET /api/v1/media-file?path=`) mengizinkan MIME `image/svg+xml` untuk file di disk `public`, yaitu tempat file unggahan sponsor disimpan. SVG bisa berisi `<script>`. Saat URL SVG dibuka langsung di browser, script berjalan di domain aplikasi. Header `X-Content-Type-Options: nosniff` tidak mencegah ini karena tipe kontennya memang SVG.

## Langkah reproduksi
1. Unggah file `.svg` berisi `<script>alert(document.domain)</script>` lewat form kampanye sponsor (field media hanya divalidasi `file`, lihat [[BUG-008 File .html diterima sebagai media banner hero|BUG-008]]).
2. Buka `/api/v1/storage/campaigns/hero/<nama-file>.svg`.

## Hasil yang diharapkan
404 untuk SVG yang berasal dari disk unggahan. SVG hanya boleh dari aset repo di `public/` (dikontrol developer).

## Hasil aktual
File tersaji sebagai `image/svg+xml` dan script berjalan.

## Bukti / lokasi kode
- `app/Http/Controllers/Api/PublicMediaController.php:32` daftar MIME berisi `image/svg+xml` untuk kedua sumber (disk public dan `public_path`).

## Dampak & alasan severity
Sedang: stored XSS di domain aplikasi bila ada SVG yang lolos unggah. Perbaikan BUG-008 menutup jalur unggah baru, tetapi file lama dan jalur lain tetap tersaji lewat proxy ini.

## Usulan perbaikan
Izinkan `image/svg+xml` hanya bila file berasal dari `public_path()` (aset repo), tolak untuk file dari disk `public`. Tambah header `Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; sandbox` pada respons proxy. Tambah tes.

## Riwayat status
- 2026-12-13 · open · ditemukan saat review kode BUG-008.
- 2026-12-13 · fixed · ae83b90 (web) · tes: PublicMediaSvgTest · merged ke main
