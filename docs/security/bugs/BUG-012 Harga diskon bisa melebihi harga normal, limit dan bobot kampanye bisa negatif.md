---
id: BUG-012
judul: Harga diskon bisa melebihi harga normal, limit dan bobot kampanye bisa negatif
severity: rendah
status: fixed
sumber: UAT 13 Des 2026 CRUD admin
area: admin-web, backend-api
lingkungan: lokal (laporan C:\Users\Haidar Ali\Dev\vbat-local\UAT-VBAT-2026-12-13-crud-admin.md); belum dicek ulang di staging
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, validasi, produk, kampanye]
---

# BUG-012 · Harga diskon bisa melebihi harga normal, limit dan bobot kampanye bisa negatif

## Ringkasan
Validasi angka kurang: harga diskon boleh lebih besar dari harga normal, serta limit harian dan bobot kampanye boleh bernilai negatif.

## Langkah reproduksi
1. Tambah produk dengan harga 100.000 dan harga diskon 150.000.
2. Buat kampanye dengan daily limit -5 dan weight -1.
3. Simpan.

## Hasil yang diharapkan
Ditolak: `discount_price < price`, `daily_limit >= 0`, `weight >= 1` (atau >= 0 sesuai aturan rotasi).

## Hasil aktual
Tersimpan. Kartu produk bisa menampilkan "diskon" yang justru lebih mahal, dan rotasi iklan bisa berperilaku aneh.

## Bukti / lokasi kode
- Form request produk dan kampanye sponsor.

## Dampak & alasan severity
Rendah: tidak membuka celah keamanan, tetapi merusak tampilan harga coret di ProductCard dan logika rotasi.

## Usulan perbaikan
Tambah `lt:price` untuk harga diskon, `min:0`/`min:1` untuk limit dan bobot, plus CHECK di migrasi bila perlu.

## Riwayat status
- 2026-12-13 · open · dicatat dari laporan uji CRUD admin 13 Des.
- 2026-12-13 · fixed · c5ca1d3, 3eb3589, 96673f3, 8902987, 8292986 (web) · tes: PriceAndLimitValidationTest, SponsorProductApiTest · merged ke main
