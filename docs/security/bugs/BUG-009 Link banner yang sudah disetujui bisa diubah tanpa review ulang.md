---
id: BUG-009
judul: Link banner yang sudah disetujui bisa diubah tanpa review ulang
severity: sedang
status: fixed
sumber: UAT 13 Des 2026 CRUD admin
area: backend-api, admin-web
lingkungan: lokal (laporan C:\Users\Haidar Ali\Dev\vbat-local\UAT-VBAT-2026-12-13-crud-admin.md); belum dicek ulang di staging
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, sponsor, approval]
---

# BUG-009 · Link banner yang sudah disetujui bisa diubah tanpa review ulang

## Ringkasan
Sponsor bisa mengganti link tujuan banner yang sudah approved, dan status tetap approved. Link baru tayang ke pengguna tanpa dicek admin.

## Langkah reproduksi
1. Sponsor membuat banner, admin menyetujui.
2. Sponsor mengubah field link banner itu.
3. Cek status dan tampilan di aplikasi.

## Hasil yang diharapkan
Perubahan konten (link, media, judul) mengembalikan status ke pending sampai admin menyetujui lagi.

## Hasil aktual
Status tetap approved, link baru langsung aktif.

## Bukti / lokasi kode
- Endpoint update kampanye/banner sponsor (versi lokal UAT).

## Dampak & alasan severity
Sedang: celah moderasi. Sponsor bisa mengarahkan pengguna ke situs yang tidak disetujui (phishing, kompetitor).

## Usulan perbaikan
Saat field konten berubah pada banner approved, set `status=pending` dan catat di riwayat review. Tambah tes fitur.

## Riwayat status
- 2026-12-13 · open · dicatat dari laporan uji CRUD admin 13 Des.
- 2026-12-13 · fixed · d394393 (web) · tes: CampaignReReviewTest · merged ke main
