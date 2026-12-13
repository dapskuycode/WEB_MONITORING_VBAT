---
id: BUG-043
judul: Komponen Livewire SponsorManager lama tanpa validasi upload
severity: rendah
status: fixed
sumber: Review kode 13 Des 2026
area: backend-api, admin-web
lingkungan: WEB_MONITORING_VBAT main 71cae6d (13 Des 2026), review kode
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, upload, kode-mati]
---

# BUG-043 · Komponen Livewire SponsorManager lama tanpa validasi upload

## Ringkasan
`app/Livewire/SponsorManager.php` menyimpan logo sponsor dan foto produk ke disk publik tanpa validasi tipe file, tanpa validasi URL, dan tanpa `lt:price`. Komponen ini tidak dipasang di halaman mana pun saat ini, tetapi bila dipasang lagi BUG-008 dan BUG-012 terbuka kembali.

## Langkah reproduksi
1. Cari pemakaian `<livewire:sponsor-manager>` (tidak ada; halaman admin memakai `admin.sponsor-manager`).
2. Baca `saveSponsor()` dan `saveProduct()`.

## Hasil yang diharapkan
Tidak ada kode upload tanpa validasi di repo.

## Hasil aktual
`$this->sponsorLogo->store(...)` dan `$this->productImage->store(...)` tanpa aturan `image|mimes`.

## Bukti / lokasi kode
- `app/Livewire/SponsorManager.php:126`, `:233`

## Dampak & alasan severity
Rendah: tidak bisa diakses sekarang, risiko regresi.

## Usulan perbaikan
Hapus file dan view-nya, atau samakan validasinya dengan `CampaignMediaRules`.

## Riwayat status
- 2026-12-13 · open · ditemukan saat review kode, lihat [[70 Review Keamanan Kode 2026-12-13]].
- 2026-12-13 · fixed · b075200 (web) · komponen lama dihapus
