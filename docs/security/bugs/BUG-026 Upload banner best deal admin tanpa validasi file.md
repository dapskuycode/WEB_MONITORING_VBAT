---
id: BUG-026
judul: Upload banner Best Deal di FeedManager admin disimpan ke disk publik tanpa validasi tipe file
severity: rendah
status: fixed
sumber: Temuan reviewer Task 5 (perbaikan BUG-008/018), 13 Des 2026
area: backend-admin
lingkungan: lokal progress-lms 1e36152
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, upload]
---

# BUG-026 · Banner Best Deal admin tanpa validasi file

## Ringkasan
`FeedManager::saveBestDeal` (`app/Livewire/FeedManager.php:182-199`) menyimpan `bestDealBannerFile` ke disk `public` (`best-deals/`) tanpa aturan validasi file. Admin bisa mengunggah `.html` atau `.svg`, lalu file itu tersaji dari domain aplikasi (stored XSS). Hanya super_admin yang bisa mengakses, tetapi akun admin yang bocor atau salah unggah cukup untuk memicunya.

## Langkah reproduksi
1. Login sebagai super_admin, buka Feed Manager → Best Deal.
2. Unggah file `.html` berisi `<script>` sebagai banner, simpan.
3. Buka URL file di `/storage/best-deals/...`.

## Hasil yang diharapkan
Upload ditolak kecuali gambar jpeg/png/webp (maks 5 MB, sama dengan thumbnail kampanye), dengan pesan Indonesia.

## Hasil aktual
File tersimpan dan tersaji apa adanya.

## Bukti / lokasi kode
- `app/Livewire/FeedManager.php:182-199` (`saveBestDeal`)
- Pembanding: `App\Support\CampaignMediaRules::thumbnail()` dari perbaikan [[BUG-008 Upload media kampanye menerima file berbahaya|BUG-008]].

## Dampak & alasan severity
Rendah: butuh akun super_admin. Mitigasi sebagian: aturan nginx `.html` 404 dari runbook Task 5 (setelah dipasang).

## Usulan perbaikan
Terapkan `CampaignMediaRules::thumbnail()` (atau aturan image setara) di `saveBestDeal` dengan pesan Indonesia. Tes: `.html`, `.svg`, dan PNG berisi SVG ditolak; PNG valid diterima.

## Riwayat status
- 2026-12-13 · open · dilaporkan reviewer Task 5; dikonfirmasi lewat laporan review (kode belum diubah).
- 2026-12-13 · fixed · 0510a34 (web) · tes: BestDealBannerUploadTest · merged ke main
