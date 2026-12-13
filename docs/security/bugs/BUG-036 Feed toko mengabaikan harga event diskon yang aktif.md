---
id: BUG-036
judul: Feed toko (/feed/shop) dan feed beranda mengabaikan event diskon aktif sehingga harga berbeda dengan /shop/products dan /products
severity: rendah
status: fixed
sumber: Review akhir sebelum merge ke main, 13 Des 2026
area: backend-api
lingkungan: fix/uat-bugs-2026-12 af901a4
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, harga, event-diskon, feed]
---

# BUG-036 · Feed tidak memakai harga event

## Ringkasan
`FeedService::formatProductItem` mengisi `discount_price` dengan `discount_price ?: price` tanpa melihat event diskon. Endpoint lain (`/shop/products`, `/products`) sudah memakai `ProductPricingService::activeEvents()` / `eventPrice()`. Produk yang ikut event aktif tampil dengan harga berbeda di feed dan di katalog.

## Langkah reproduksi (lokal)
1. Produk harga 100.000 tanpa diskon, ikut event aktif diskon 20%.
2. `GET /api/v1/feed/shop`.

## Hasil yang diharapkan
`discount_price` = 80.000, sama dengan `/shop/products`.

## Hasil aktual
`discount_price` = 100.000.

## Bukti / lokasi kode
- `app/Services/FeedService.php:249`
- Pembanding: `app/Http/Controllers/Api/CampaignApiController.php:205-217`, `app/Services/ProductPricingService.php`

## Dampak & alasan severity
Rendah: harga tidak konsisten antar layar; tidak ada kerugian langsung karena transaksi terjadi di marketplace.

## Usulan perbaikan
Di `FeedService`, ambil `ProductPricingService::activeEvents()` sekali per request dan pakai `eventPrice()` untuk produk yang ikut event aktif. Tes: feed shop menampilkan harga event.

## Riwayat status
- 2026-12-13 · open · ditemukan saat review akhir sebelum merge ke main.
- 2026-12-13 · fixed · diperbaiki di branch fix/final-wave, commit 5411542 (dengan tes regresi).
