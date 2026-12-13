---
id: BUG-008
judul: File .html diterima sebagai media banner hero
severity: tinggi
status: fixed
sumber: UAT 13 Des 2026 CRUD admin
area: backend-api, admin-web
lingkungan: lokal (laporan C:\Users\Haidar Ali\Dev\vbat-local\UAT-VBAT-2026-12-13-crud-admin.md); belum dicek ulang di staging
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, upload, xss, sponsor]
---

# BUG-008 · File .html diterima sebagai media banner hero

## Ringkasan
Upload media banner hero menerima file .html dan menyimpannya di `/storage` publik. File itu bisa dibuka langsung di domain VBAT dan menjalankan script (stored XSS).

## Langkah reproduksi
1. Login sebagai sponsor atau admin, buat kampanye hero_slider.
2. Upload file `.html` berisi script sebagai media.
3. Buka URL `/storage/...` hasil upload.

## Hasil yang diharapkan
Ditolak dengan pesan validasi. Hanya jpeg, png, webp (dan video yang disepakati) yang diterima.

## Hasil aktual
File tersimpan dan tersaji sebagai text/html dari domain aplikasi.

## Bukti / lokasi kode
- `SponsorApiController.php:449` memvalidasi `header_banner` dengan `image|mimes:jpeg,png,webp`, tetapi validasi media kampanye hero ada di jalur lain dan tidak membatasi tipe.
- Disk `public` (storage:link) menyajikan file apa adanya.

## Dampak & alasan severity
Tinggi: script di domain yang sama bisa mencuri sesi admin web atau menipu pengguna. Bisa diunggah oleh akun sponsor (pihak luar).

## Usulan perbaikan
Validasi `mimes` + `mimetypes` di semua endpoint upload media kampanye, simpan dengan nama acak + ekstensi dari MIME, tolak SVG/HTML. Hapus file .html yang sudah terunggah. Pertimbangkan header `Content-Disposition`/`X-Content-Type-Options: nosniff` untuk /storage.

## Riwayat status
- 2026-12-13 · open · dicatat dari laporan uji CRUD admin 13 Des.
- 2026-12-13 · fixed · 8e29fd2 (web) · tes: CampaignMediaUploadTest, PurgeUnsafeCampaignMediaTest · merged ke main
