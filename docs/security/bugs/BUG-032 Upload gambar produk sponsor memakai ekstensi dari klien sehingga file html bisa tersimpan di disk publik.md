---
id: BUG-032
judul: Upload gambar produk sponsor menyimpan file dengan ekstensi dari klien, sehingga gambar PNG polyglot bernama .html tersimpan di disk publik dan menjadi stored XSS
severity: tinggi
status: fixed
sumber: Review akhir sebelum merge ke main, 13 Des 2026
area: backend-api
lingkungan: fix/uat-bugs-2026-12 c937764
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, xss, upload]
---

# BUG-032 · Upload gambar produk menerima ekstensi .html

## Ringkasan
`SponsorProductApiController::uploadImage` menyimpan file lewat `storeAs(..., getClientOriginalExtension())`. Validasi `image|mimes:jpeg,png,webp` memeriksa isi file, bukan nama file. Akibatnya PNG valid yang berisi payload HTML/JS (polyglot) dan dikirim dengan nama `x.html` lolos validasi dan tersimpan sebagai `sponsor/products/<id>.html` di disk `public`. File itu tersaji dari domain aplikasi sebagai `text/html`, jadi menjadi stored XSS.

Pola yang sama, risiko lebih rendah (hanya super_admin/instruktur yang bisa upload): `LearningMaterialApiController::uploadThumbnail`.

## Langkah reproduksi (lokal)
1. Login sebagai akun sponsor pemilik produk.
2. Buat PNG valid yang di belakangnya berisi `<script>alert(document.domain)</script>`.
3. `POST /api/v1/products/{id}/image` dengan file tersebut bernama `x.html`.
4. Buka `image_url` dari respons.

## Hasil yang diharapkan
File disimpan dengan ekstensi yang diturunkan dari isi file (`.png`), atau ditolak. Ekstensi dari klien tidak pernah dipakai.

## Hasil aktual
File disimpan sebagai `.html` dan dirender browser sebagai halaman HTML dari domain aplikasi.

## Bukti / lokasi kode
- `app/Http/Controllers/Api/SponsorProductApiController.php:310-318` (`uploadImage`, `storeAs` + `getClientOriginalExtension()`)
- `app/Http/Controllers/Api/LearningMaterialApiController.php:213-214` (`uploadThumbnail`, pola sama)
- Pembanding yang aman: `SponsorApiController::uploadLogo` (`mimetypes:` + `->store('sponsors/logos', 'public')`)

## Dampak & alasan severity
Tinggi: akun sponsor mana pun bisa menaruh halaman HTML/JS di domain aplikasi. Korban (admin yang membuka tautan gambar) bisa kena pencurian sesi/aksi atas nama korban.

## Usulan perbaikan
Tambah `mimetypes:image/jpeg,image/png,image/webp` dan simpan dengan `->store(dir, 'public')` (nama acak + ekstensi dari isi file), sama seperti `uploadLogo`. Terapkan juga ke `uploadThumbnail`. Tes: upload PNG bernama `.html` tersimpan dengan ekstensi `.png`, tidak ada file `.html` di disk.

## Riwayat status
- 2026-12-13 · open · ditemukan saat review akhir sebelum merge ke main.
- 2026-12-13 · fixed · diperbaiki di branch fix/final-wave, commit c01f4ac (dengan tes regresi).
