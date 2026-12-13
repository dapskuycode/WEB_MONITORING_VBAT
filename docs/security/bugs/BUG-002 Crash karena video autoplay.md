---
id: BUG-002
judul: Aplikasi crash (OutOfMemoryError) karena banyak video preview autoplay sekaligus
severity: tinggi
status: fixed
sumber: UAT 9 Des 2026
area: mobile
lingkungan: emulator MEmu Android 9, mobile progress-lms c672f06; belum dikonfirmasi di HP fisik
ditemukan: 2026-12-09
pemilik: ""
tags: [bug, performa, video, beranda, ui-ux]
---

# BUG-002 · Crash karena video autoplay

## Ringkasan
Aplikasi tertutup sendiri kurang dari semenit setelah dibuka, tanpa disentuh. Log: `OutOfMemoryError` (batas heap 256 MB) setelah 12 pemutar video dibuat bersamaan dan tidak dilepas.

## Langkah reproduksi
1. Install build debug `progress-lms` di Android 9 (MEmu), backend dengan data sponsor/kartu berisi video.
2. Buka aplikasi sampai Beranda, diamkan.
3. Dalam < 60 detik aplikasi crash. Ulangi: crash lagi.

## Hasil yang diharapkan
Paling banyak 1 video preview aktif (yang paling terlihat di viewport). Video lain berupa thumbnail statis. Controller dilepas saat kartu keluar layar.

## Hasil aktual
`lib/core/widgets/video_preview_widget.dart` memanggil `initialize()` lalu `play()` untuk setiap kartu di beranda dan slider sponsor, termasuk yang belum terlihat. Controller tidak di-dispose saat keluar layar.

## Dampak & alasan severity
Tinggi: crash di layar pertama, paling parah di HP RAM kecil yang dominan dipakai teknisi. Menghambat semua alur lain.

## Usulan perbaikan
- Pola desain: thumbnail + ikon play; autoplay hanya untuk 1 item hero yang terlihat ≥ 60% (pakai `visibility_detector` yang sudah ada di pubspec), mute, berhenti saat di-scroll.
- `VideoPreviewPool` global maksimal 1–2 controller; dispose saat tidak terlihat.
- Matikan autoplay saat Data Saver / koneksi seluler (opsional, P1).
- Uji ulang di HP fisik RAM 3–4 GB.

## Riwayat status
- 2026-12-09 · open · reproduksi 2× di emulator; menunggu HP fisik.
- 2026-12-13 · fixed · 3788437 (mobile) · tes: video_preview_pool_test.dart, video_preview_widget_test.dart · perlu uji di HP: fix kode sudah ada, tetapi belum diverifikasi di perangkat fisik; lihat BUG-042 · merged ke main
