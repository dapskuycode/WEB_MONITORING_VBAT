---
id: BUG-028
judul: Edit kampanye video di Hero Slider tanpa upload media baru meregenerasi thumbnail dan menimpa thumbnail kustom sponsor
severity: rendah
status: fixed
sumber: Temuan implementer & reviewer Task 6 (perbaikan BUG-009), 13 Des 2026
area: sponsor-portal
lingkungan: lokal progress-lms 1e36152
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, sponsor, kampanye, thumbnail]
---

# BUG-028 · Edit video hero slider menimpa thumbnail kustom

## Ringkasan
Di `⚡sponsor-hero-slider.blade.php` (`submit()`, sekitar baris 138), cabang `elseif ($this->media_type === 'video')` meregenerasi thumbnail lewat `VideoThumbnailService` setiap kali kampanye video disimpan, walaupun sponsor tidak mengunggah media baru. Thumbnail kustom yang pernah diunggah tertimpa `<base>_thumb.jpg`. Setelah perbaikan [[BUG-009 Kampanye yang sudah disetujui tetap tayang setelah diedit|BUG-009]], perubahan `thumbnail_path` ini juga membuat edit tanggal saja mengembalikan kampanye ke status pending. Komponen card, horizontal, dan popup sudah memakai guard `&& $mediaPath` sehingga tidak terdampak.

## Langkah reproduksi
1. Sponsor membuat kampanye Hero Slider tipe video dengan thumbnail kustom; admin menyetujui.
2. Sponsor mengedit hanya tanggal mulai/selesai, simpan.

## Hasil yang diharapkan
Thumbnail kustom tetap; kampanye tetap disetujui (edit tanggal saja).

## Hasil aktual
Thumbnail diganti hasil generate; kampanye kembali pending.

## Bukti / lokasi kode
- `resources/views/components/sponsor/⚡sponsor-hero-slider.blade.php:138-139`
- Pembanding: card:139, horizontal:139, popup:141 (guard `&& $mediaPath`).

## Dampak & alasan severity
Rendah: kehilangan thumbnail kustom dan review ulang yang tidak perlu; arah aman (tidak melewati moderasi).

## Usulan perbaikan
Regenerasi thumbnail hanya bila ada file media baru (`&& $this->mediaFile`/`$mediaPath`), sama seperti tiga komponen lain. Tes: edit tanggal saja pada kampanye video hero dengan thumbnail kustom → `thumbnail_path` tidak berubah dan status tetap approved.

## Riwayat status
- 2026-12-13 · open · dilaporkan implementer Task 6; dikonfirmasi reviewer (hanya hero slider).
- 2026-12-13 · fixed · 2aed022 (web) · tes: CampaignReReviewTest · merged ke main
