---
id: BUG-007
judul: Akun sponsor tanpa data sponsor bisa kelola produk sponsor lain
severity: tinggi
status: fixed
sumber: UAT 13 Des 2026 CRUD admin
area: backend-api, admin-web
lingkungan: lokal (laporan C:\Users\Haidar Ali\Dev\vbat-local\UAT-VBAT-2026-12-13-crud-admin.md); belum dicek ulang di staging
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, sponsor, idor]
---

# BUG-007 · Akun sponsor tanpa data sponsor bisa kelola produk sponsor lain

## Ringkasan
Akun ber-role sponsor yang belum punya baris di tabel sponsors tetap bisa membuat, mengubah, dan menghapus produk. Karena controller jatuh ke `Sponsor::first()`, produk itu tercatat milik sponsor pertama, jadi akun ini mengelola produk sponsor lain.

## Langkah reproduksi
1. Buat user role sponsor tanpa membuat data sponsor yang terkait.
2. Login sebagai user itu, buka kelola produk sponsor.
3. Tambah atau ubah produk.

## Hasil yang diharapkan
Ditolak (403) atau diarahkan melengkapi profil sponsor. Setiap aksi produk hanya untuk sponsor milik user yang login.

## Hasil aktual
Aksi berhasil, produk tersimpan dengan sponsor_id sponsor pertama.

## Bukti / lokasi kode
- Pola `Sponsor::first()` sebagai fallback di controller produk sponsor (versi lokal).
- Tidak ditemukan di checkout WEB_MONITORING_VBAT 5aebf5f (23 Okt), jadi kemungkinan ada di versi lokal yang lebih baru. Perlu dicek di branch yang dipakai UAT.

## Dampak & alasan severity
Tinggi: pelanggaran batas data antar sponsor (IDOR). Sponsor membayar paket, jadi produk dan iklannya tidak boleh bisa diubah pihak lain.

## Usulan perbaikan
Hapus fallback `Sponsor::first()`. Ambil sponsor dari relasi user (`auth()->user()->sponsor`) dan `abort(403)` bila kosong. Tambah policy kepemilikan produk dan tes fitur untuk kasus tanpa sponsor.

## Riwayat status
- 2026-12-13 · open · dicatat dari laporan uji CRUD admin 13 Des.
- 2026-12-13 · open · terkonfirmasi di progress-lms 1e36152: fallback `$user?->sponsor ?? Sponsor::first()` ada di 8 komponen Volt `resources/views/components/sponsor/⚡sponsor-{dashboard,products,campaigns,hero-slider,horizontal-slider,card-slider,popup-ad,notifications}.blade.php`. Dampak lebih luas dari produk: profil, logo, kampanye, dan notifikasi sponsor pertama juga bisa diubah. Super admin di portal sponsor juga otomatis memakai sponsor "Quantum". API `SponsorProductApiController` sudah benar (403 bila user tanpa sponsor).
- 2026-12-13 · fixed · 18c6539 (web) · tes: CurrentSponsorTest, SponsorPortalWithoutProfileTest, SponsorProductApiTest · merged ke main
