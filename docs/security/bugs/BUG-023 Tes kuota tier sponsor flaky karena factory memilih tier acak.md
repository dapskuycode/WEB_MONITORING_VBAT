---
id: BUG-023
judul: SponsorQuotaManagementTest::test_multiple_tiers_have_different_quotas flaky karena SponsorFactory memilih tier acak
severity: rendah
status: fixed
sumber: Temuan implementer Task 4 dan Task 12, 13 Des 2026
area: tes-backend
lingkungan: lokal progress-lms 1e36152, PHPUnit SQLite in-memory
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, tes, flaky]
---

# BUG-023 · Tes kuota tier sponsor flaky

## Ringkasan
`SponsorQuotaManagementTest::test_multiple_tiers_have_different_quotas` kadang lulus, kadang gagal tanpa perubahan kode. `SponsorFactory` memilih tier secara acak, sehingga data awal tes berbeda tiap run. Tes yang flaky menutupi regresi asli dan mengganggu verifikasi perbaikan bug lain.

## Langkah reproduksi
1. Jalankan `php vendor/bin/phpunit --filter=test_multiple_tiers_have_different_quotas` beberapa kali.
2. Amati hasil berubah-ubah (dilaporkan: gagal 2 dari 3 run).

## Hasil yang diharapkan
Tes deterministik: setiap sponsor di tes punya tier yang ditetapkan eksplisit.

## Hasil aktual
Hasil bergantung pada tier acak dari factory.

## Bukti / lokasi kode
- `tests/Feature/SponsorQuotaManagementTest.php` (`test_multiple_tiers_have_different_quotas`)
- `database/factories/SponsorFactory.php` (tier acak)

## Dampak & alasan severity
Rendah: tidak memengaruhi pengguna, tetapi membuat hasil suite tidak bisa dipercaya.

## Usulan perbaikan
Tetapkan `tier` eksplisit di setiap `Sponsor::factory()->create([...])` pada tes tersebut (dan tes lain yang mengandalkan tier). Tes: jalankan 10x berturut-turut, semua lulus.

## Riwayat status
- 2026-12-13 · open · dilaporkan implementer Task 4 dan Task 12.
- 2026-12-13 · fixed · f61ef74 (web) · tes: SponsorQuotaManagementTest · merged ke main
