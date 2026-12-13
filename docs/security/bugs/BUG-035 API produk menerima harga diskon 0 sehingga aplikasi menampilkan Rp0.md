---
id: BUG-035
judul: API produk sponsor menerima discount_price = 0, sementara form web mengubah 0 menjadi null, sehingga aplikasi menampilkan harga "Rp0"
severity: rendah
status: fixed
sumber: Review akhir sebelum merge ke main, 13 Des 2026
area: backend-api
lingkungan: fix/uat-bugs-2026-12 c937764
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, harga, validasi]
---

# BUG-035 · Harga diskon 0 diterima API

## Ringkasan
Validasi `discount_price` di `POST /api/v1/products` dan `PUT /api/v1/products/{id}` memakai `min:0`, jadi nilai 0 diterima dan tersimpan. Form Livewire sponsor/admin justru mengubah 0 menjadi null (tanpa diskon). Produk yang dibuat lewat API dengan diskon 0 tampil di aplikasi sebagai "Rp0".

## Langkah reproduksi (lokal)
1. Login sebagai sponsor pemilik produk.
2. `PUT /api/v1/products/{id}` dengan `discount_price: 0`.

## Hasil yang diharapkan
422 pada `discount_price`; diskon harus lebih dari 0 atau null.

## Hasil aktual
200; `discount_price` tersimpan 0.

## Bukti / lokasi kode
- `app/Http/Controllers/Api/SponsorProductApiController.php:101` (`store`)
- `app/Http/Controllers/Api/SponsorProductApiController.php:216` (`update`)

## Dampak & alasan severity
Rendah: hanya tampilan harga yang salah, dan hanya lewat API.

## Usulan perbaikan
Ganti `min:0` menjadi `gt:0` pada `discount_price` (tetap `nullable`). Tes: create dan update dengan diskon 0 ditolak 422.

## Riwayat status
- 2026-12-13 · open · ditemukan saat review akhir sebelum merge ke main.
- 2026-12-13 · fixed · diperbaiki di branch fix/final-wave, commit 1559328 (dengan tes regresi).
