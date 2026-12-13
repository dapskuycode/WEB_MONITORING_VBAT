---
id: BUG-019
judul: PUT /api/v1/products/{id} yang hanya mengubah discount_price selalu ditolak 422
severity: rendah
status: fixed
sumber: Review kode 13 Des 2026 (perencanaan perbaikan BUG-012)
area: backend-api
lingkungan: lokal progress-lms 1e36152 (terbukti lewat Validator di tinker)
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, validasi, produk, api]
---

# BUG-019 · Update diskon produk lewat API selalu ditolak bila harga tidak ikut dikirim

## Ringkasan
Validasi `update` produk memakai `'price' => ['sometimes', ...]` dan `'discount_price' => [..., 'lt:price']`. Bila request hanya membawa `discount_price`, aturan `lt:price` membandingkan dengan nilai `null` dan selalu gagal. Sponsor tidak bisa mengubah harga diskon saja, padahal nilainya valid terhadap harga yang tersimpan.

## Langkah reproduksi
1. Produk tersimpan dengan `price = 100000`.
2. `PUT /api/v1/products/{id}` sebagai pemilik dengan body `{"discount_price": 50000}`.

## Hasil yang diharapkan
200, `discount_price` menjadi 50000 (karena 50000 < harga tersimpan 100000). Ditolak 422 hanya bila diskon ≥ harga efektif (harga baru bila dikirim, harga tersimpan bila tidak).

## Hasil aktual
422 "The discount price field must be less than price." Terbukti: `Validator::make(['discount_price'=>5000], ['price'=>['sometimes','numeric','min:0'],'discount_price'=>['nullable','numeric','min:0','lt:price']])` gagal.

## Bukti / lokasi kode
- `app/Http/Controllers/Api/SponsorProductApiController.php:204-205`.

## Dampak & alasan severity
Rendah: alur web memakai komponen Livewire (bukan endpoint ini), tetapi API publik untuk sponsor rusak untuk kasus umum.

## Usulan perbaikan
Bandingkan `discount_price` dengan harga efektif (`$request->input('price', $product->price)`) memakai closure rule. Tangani bersama [[BUG-012 Harga diskon bisa melebihi harga normal, limit dan bobot kampanye bisa negatif|BUG-012]].

## Riwayat status
- 2026-12-13 · open · ditemukan saat review kode BUG-012.
- 2026-12-13 · fixed · 6737bd4 (web) · tes: SponsorProductApiTest · merged ke main
