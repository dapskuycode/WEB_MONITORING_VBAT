---
id: BUG-021
judul: Diskon event tipe persentase bisa di atas 100% sehingga harga event menjadi negatif
severity: sedang
status: fixed
sumber: Temuan reviewer Task 13 (perbaikan BUG-013), 13 Des 2026
area: backend-admin
lingkungan: lokal progress-lms 1e36152
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, validasi, harga]
---

# BUG-021 · Diskon event persentase di atas 100% menghasilkan harga negatif

## Ringkasan
Form admin Discount Event hanya memvalidasi `discount_value` dengan `required|numeric|min:1`, tanpa batas atas untuk tipe `percentage`. Rumus harga event `round(price * (1 - value/100))` lalu menghasilkan harga negatif bila nilai > 100. Setelah BUG-013, harga event ini juga tampil di `/api/v1/products`, jadi aplikasi bisa menampilkan harga minus.

## Langkah reproduksi
1. Login sebagai super_admin, buka manajemen Discount Event.
2. Buat event tipe Persentase dengan nilai 150, pilih satu produk, publish instan.
3. Panggil `GET /api/v1/campaigns/all-products` atau `GET /api/v1/products`.

## Hasil yang diharapkan
Form menolak nilai persentase di atas 100 dengan pesan berbahasa Indonesia. Harga event tidak pernah negatif.

## Hasil aktual
Event tersimpan. Harga event produk = negatif (mis. harga 100.000 → -50.000).

## Bukti / lokasi kode
- `resources/views/components/admin/⚡discount-event-manager.blade.php:183` (`'discount_value' => 'required|numeric|min:1'`).
- Rumus: `CampaignApiController`, `EventApiController` (setelah Task 13: `app/Services/ProductPricingService.php`).

## Dampak & alasan severity
Sedang: harga tidak masuk akal tampil ke siswa. Hanya admin yang bisa memicunya, tetapi salah ketik (mis. 150 alih-alih 15) cukup.

## Usulan perbaikan
Validasi kondisional: tipe `percentage` → `max:100` (pesan Indonesia, mis. "Diskon persentase maksimal 100."). Sebagai pertahanan berlapis, rumus persentase di `ProductPricingService` di-clamp minimal 0. Tes: nilai 150 ditolak, 100 diterima, harga event tidak negatif.

## Riwayat status
- 2026-12-13 · open · dilaporkan reviewer Task 13; dikonfirmasi di kode (tidak ada `max`).
- 2026-12-13 · fixed · 28d108c (web) · tes: DiscountEventPercentageCapTest · merged ke main
