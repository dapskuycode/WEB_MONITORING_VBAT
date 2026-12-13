---
id: BUG-034
judul: Edit konten kampanye berstatus paused oleh sponsor tidak mengembalikannya ke review admin, padahal kampanye paused tampil publik sebagai fallback dan bisa diaktifkan kembali
severity: rendah
status: fixed
sumber: Review akhir sebelum merge ke main, 13 Des 2026
area: backend-api
lingkungan: fix/uat-bugs-2026-12 c937764
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, kampanye, moderasi]
---

# BUG-034 · Kampanye paused lolos review ulang

## Ringkasan
Perbaikan BUG-009 (`Campaign::markForReReviewIfContentChanged`) hanya mengembalikan kampanye ke `pending` bila status asalnya `approved` atau `active`. Kampanye `paused` tidak ikut. Padahal kampanye paused ditampilkan publik sebagai fallback saat tidak ada kampanye aktif, dan admin bisa melanjutkan (resume) kampanye paused. Sponsor bisa mengganti link/media kampanye paused tanpa moderasi.

## Langkah reproduksi (lokal)
1. Kampanye hero milik sponsor berstatus `paused`.
2. Sponsor mengedit `target_url` lewat form sponsor.

## Hasil yang diharapkan
Status menjadi `pending` dan admin mendapat notifikasi `campaign.resubmitted`.

## Hasil aktual
Status tetap `paused`; konten baru langsung bisa tampil sebagai fallback.

## Bukti / lokasi kode
- `app/Models/Campaign.php:72` (daftar status `['approved', 'active']`)
- `app/Services/PlacementSelectionService.php:247` (kampanye paused dipakai sebagai fallback publik)

## Dampak & alasan severity
Rendah: hanya berlaku untuk kampanye yang sebelumnya sudah disetujui lalu dijeda, dan fallback hanya tampil bila slot kosong.

## Usulan perbaikan
Tambahkan `paused` ke daftar status yang memicu review ulang. Tes: edit link kampanye paused menjadi `pending`.

## Riwayat status
- 2026-12-13 · open · ditemukan saat review akhir sebelum merge ke main.
- 2026-12-13 · fixed · diperbaiki di branch fix/final-wave, commit bbdae9b (dengan tes regresi).
