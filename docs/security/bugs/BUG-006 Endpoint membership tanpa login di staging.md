---
id: BUG-006
judul: POST /api/v1/membership/activate bisa dipanggil tanpa login di staging
severity: kritis
status: fixed
sumber: UAT 9 Des 2026
area: backend-api, staging-infra
lingkungan: staging 157.173.97.6:8088 (branch main). Di progress-lms endpoint sudah ditutup (409).
ditemukan: 2026-12-09
pemilik: ""
tags: [bug, keamanan, membership, staging]
---

# BUG-006 · Endpoint membership tanpa login di staging

## Ringkasan
Siapa pun tanpa login bisa mengaktifkan membership/KTA dan akses kelas berbayar gratis, termasuk untuk email atau user_id orang lain.

## Langkah reproduksi
1. Tanpa header Authorization, `POST http://157.173.97.6:8088/api/v1/membership/activate` dengan `package=android`.
2. Amati respons dan data user.

## Hasil yang diharapkan
401 tanpa login. Aktivasi hanya dari webhook pembayaran terverifikasi atau aksi admin.

## Hasil aktual
2xx. Saat UAT, membership user pertama ber-role student (**ID 9 "Andi Teknisi"**, VBAT-2026-0009) tertimpa: `status=active`, `purchase_type=android`, `issued_at=2026-12-09 09:26 WIB`, `expires_at=null`, entitlement Android dibuat bila belum ada. **Nilai lama tidak diketahui; perlu dicek dan dikembalikan bila akun ini penting.**

## Bukti / lokasi kode
- Branch `main` WEB_MONITORING_VBAT; sudah ditutup di `progress-lms`.
- Temuan terkait staging: `APP_DEBUG` menyala (stack trace + path `/www/wwwroot/vbat-staging/...` tampil di 404).

## Dampak & alasan severity
Kritis: bypass pembayaran Rp 800 rb – 2,5 jt dan manipulasi data user lain.

## Usulan perbaikan
Deploy `progress-lms` ke staging (atau hotfix route di main), matikan `APP_DEBUG`, cek log akses untuk pemanggilan lain, pulihkan data user ID 9.

## Riwayat status
- 2026-12-09 · open · data user ID 9 tertimpa saat pengujian.
- 2026-12-13 · fixed · 277a5c6, e0a688c (web) · tes: MembershipActivationTest · catatan: endpoint activate publik sudah ditutup, tetapi membership tetap dibuat oleh admin, bukan oleh webhook pembayaran · merged ke main
