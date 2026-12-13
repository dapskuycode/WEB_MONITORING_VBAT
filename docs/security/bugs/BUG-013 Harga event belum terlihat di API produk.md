---
id: BUG-013
judul: Harga event belum terlihat di API produk
severity: rendah
status: fixed
sumber: UAT 13 Des 2026 CRUD admin
area: backend-api
lingkungan: lokal (laporan C:\Users\Haidar Ali\Dev\vbat-local\UAT-VBAT-2026-12-13-crud-admin.md); belum dicek ulang di staging
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, api, event, perlu-verifikasi]
---

# BUG-013 · Harga event belum terlihat di API produk

## Ringkasan
Saat UAT, harga event (harga promo selama event berjalan) tidak muncul di respons API produk, sehingga aplikasi tidak bisa menampilkannya. Perlu dicek apakah ini bug atau memang belum dibuat.

## Langkah reproduksi
1. Admin membuat event dengan harga khusus untuk produk X.
2. Panggil API detail/daftar produk untuk X saat event aktif.
3. Cek field harga.

## Hasil yang diharapkan
Respons memuat harga event dan periode berlakunya (atau aturan jelas bahwa field ini belum ada).

## Hasil aktual
Tidak ada field harga event.

## Bukti / lokasi kode
- API produk (`/api/v1/products...`). Perlu verifikasi ulang di branch UAT.

## Dampak & alasan severity
Rendah sampai sedang: bila event dipakai untuk promo berbayar sponsor, harga yang tidak tampil berarti promo tidak efektif.

## Usulan perbaikan
Verifikasi dulu. Bila memang belum ada, tambahkan `event_price`, `event_starts_at`, `event_ends_at` ke resource produk dan tiket di backlog.

## Riwayat status
- 2026-12-13 · open · dicatat dari laporan uji CRUD admin 13 Des.
- 2026-12-13 · fixed · 0f655d4 (web) · tes: ProductEventPriceTest · merged ke main
