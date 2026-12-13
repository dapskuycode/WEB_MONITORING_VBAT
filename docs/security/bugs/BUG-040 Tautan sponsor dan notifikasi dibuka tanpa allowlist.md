---
id: BUG-040
judul: Tautan sponsor dan notifikasi dibuka tanpa allowlist
severity: sedang
status: fixed
sumber: Review kode 13 Des 2026
area: mobile, backend-api, admin-web
lingkungan: MOCKUP-VBAT main 8a78678 (13 Des 2026), review kode; WEB_MONITORING_VBAT main 71cae6d (13 Des 2026), review kode
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, tautan, sponsor]
---

# BUG-040 · Tautan sponsor dan notifikasi dibuka tanpa allowlist

## Ringkasan
Aplikasi membuka URL apa pun yang datang dari server (iklan, produk, sponsor, notifikasi) lewat `launchUrl`, tanpa membatasi skema. Target iklan yang tidak dikenali juga dicoba dibuka sebagai tautan luar. Di portal sponsor web, link Shopee/Tokopedia hanya dicek format URL, domainnya bebas.

## Langkah reproduksi
1. Login portal sponsor web, buka Produk.
2. Isi link Shopee dengan `https://situs-lain.example/` lalu simpan.
3. Buka produk itu di aplikasi dan tekan tombol marketplace.

## Hasil yang diharapkan
Portal menolak domain selain Shopee/Tokopedia (seperti API). Aplikasi hanya membuka `https` ke luar dan `vbat://` di dalam aplikasi.

## Hasil aktual
Dari kode: portal Livewire memakai `nullable|url` saja; aplikasi meneruskan URL ke `launchUrl` apa adanya.

## Bukti / lokasi kode
- Aplikasi: `lib/core/utils/ad_link_handler.dart:117` dan `:181`, `product_detail_page.dart:290`, `sponsor_detail_page.dart:93`, `notification_page.dart:372`, `push_notification_service.dart:536`, `home_page.dart:1750`, `wishlist_helper.dart:474`
- Backend: `resources/views/components/sponsor/⚡sponsor-products.blade.php:153-154` (`image_url` string bebas, `shopee_url`/`tokopedia_url` hanya `url`); `SponsorProductApiController.php:461` hanya cek host, tidak cek skema

## Dampak & alasan severity
Sedang: sponsor adalah pihak luar; produk tidak melalui moderasi seperti banner, jadi pengguna bisa diarahkan ke situs phishing atau skema aplikasi lain tanpa review.

## Usulan perbaikan
- Aplikasi: satu helper `SafeLink.open(uri)` yang hanya menerima `https` (dan rute internal `vbat://`), dipakai di semua tempat di atas; target iklan tak dikenal diabaikan, bukan dibuka.
- Backend: aturan bersama `url:https` + allowlist domain marketplace untuk API dan Livewire; validasi `image_url` sebagai path internal atau `url:https`; cek `scheme === 'https'` di `validateMarketplaceUrls`.

## Riwayat status
- 2026-12-13 · open · ditemukan saat review kode, lihat [[70 Review Keamanan Kode 2026-12-13]].
- 2026-12-13 · in-progress · 3b9dec1 (web), 6154561 (mobile) · tes: ProductLinkValidationTest, safe_link_test.dart · sisa: pakai SafeLink di 5 halaman aplikasi
- 2026-12-13 · fixed · 4415f08 (mobile) · tes: safe_link_test.dart, flutter test 125/125 · SafeLink dipakai di product_detail, sponsor_detail, notification, home, material_text
