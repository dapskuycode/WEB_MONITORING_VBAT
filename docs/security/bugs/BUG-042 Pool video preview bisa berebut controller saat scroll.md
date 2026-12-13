---
id: BUG-042
judul: Pool video preview bisa berebut controller saat scroll
severity: sedang
status: in-progress
sumber: Review kode 13 Des 2026
area: mobile
lingkungan: MOCKUP-VBAT main 8a78678 (13 Des 2026), review kode
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, performa, video, beranda, perlu-verifikasi]
---

# BUG-042 · Pool video preview bisa berebut controller saat scroll

## Ringkasan
Perbaikan BUG-002 membatasi pemutar ke 1 controller, tetapi bila dua kartu video terlihat ≥60% bersamaan (daftar horizontal di beranda), tiap laporan visibilitas merebut pool dan mengusir kartu lain. Saat scroll, controller dibuat dan dibuang berulang, dan dispose tidak ditunggu sebelum controller baru dibuat.

## Langkah reproduksi
1. Build `main` 8a78678, data beranda dengan beberapa kartu video berdampingan.
2. Scroll beranda naik-turun cepat selama 1–2 menit.
3. Amati logcat (jumlah `ExoPlayer`/decoder) dan memori.

## Hasil yang diharapkan
Hanya kartu paling terlihat yang memutar; kartu lain tetap thumbnail tanpa membuat controller baru; memori stabil.

## Hasil aktual
Belum diuji di perangkat. Dari kode: `VideoPreviewWidget` memanggil `_activate()` di setiap callback ≥60%, pool `maxActive: 1` langsung mengusir pemilik lama.

## Bukti / lokasi kode
- `lib/core/widgets/video_preview_pool.dart:38`
- `lib/core/widgets/video_preview_widget.dart:117`
- `lib/features/home/presentation/pages/home_page.dart:2729` (kartu non-produk selalu video)
- 24 `Image.network` tanpa `cacheWidth`

## Dampak & alasan severity
Sedang: risiko lag/OOM kembali di HP RAM kecil; perlu uji untuk memastikan.

## Usulan perbaikan
Koordinator pusat yang memilih satu kartu dengan `visibleFraction` tertinggi (atau debounce 300 ms), kartu yang diusir tidak merebut ulang sampai visibilitasnya turun dulu, `await` dispose sebelum membuat controller baru, `cacheWidth`/`cacheHeight` pada gambar kartu. Uji di POCO X6 Pro dan HP RAM 3 GB.

## Riwayat status
- 2026-12-13 · open · ditemukan saat review kode, lihat [[70 Review Keamanan Kode 2026-12-13]].
- 2026-12-13 · in-progress · 0c47ab3, 6801708 (mobile) · tes: video_preview_pool_test.dart · sisa: cacheWidth di home_page, uji di HP
- 2026-12-13 · in-progress · 9c96a51 (mobile) · tes: flutter test 125/125 · cacheWidth di gambar home_page · sisa: uji di HP
