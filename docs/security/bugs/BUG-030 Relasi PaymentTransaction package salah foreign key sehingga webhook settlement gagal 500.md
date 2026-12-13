---
id: BUG-030
judul: Relasi PaymentTransaction::package() tidak menyebut foreign key sehingga Laravel mencari package_id, padahal kolomnya payment_package_id; webhook settlement/capture gagal 500 dan entitlement tidak diberikan
severity: tinggi
status: fixed
sumber: Temuan implementer Task 27 (perbaikan BUG-029), 13 Des 2026
area: backend-api
lingkungan: main e0a688c dan fix/uat-bugs-2026-12
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, pembayaran, webhook, entitlement]
---

# BUG-030 · Webhook settlement Midtrans gagal karena relasi package salah

## Ringkasan
`app/Models/PaymentTransaction.php:41-44` mendefinisikan `return $this->belongsTo(PaymentPackage::class);`. Tanpa argumen foreign key, Laravel menurunkannya dari nama method: `package_id`. Kolom sebenarnya `payment_package_id` (lihat `$fillable` baris 14). Akibatnya `$transaction->package` selalu null. Saat webhook `settlement`/`capture` dengan signature valid diproses, kode yang membaca paket untuk membuat entitlement gagal → respons 500, transaksi tidak tuntas, pengguna yang sudah membayar tidak mendapat akses. Endpoint daftar/detail transaksi yang memuat relasi ini menampilkan paket null.

## Langkah reproduksi (lokal)
1. Set `MIDTRANS_SERVER_KEY` lokal, buat `PaymentTransaction` pending dengan `payment_package_id` valid.
2. Kirim webhook `transaction_status=settlement` dengan signature benar.

## Hasil yang diharapkan
200, transaksi `settled`, entitlement/membership dibuat sesuai paket.

## Hasil aktual
500; tidak ada entitlement.

## Bukti / lokasi kode
- `app/Models/PaymentTransaction.php:41-44`
- `app/Http/Controllers/Api/WebhookController.php` (cabang settlement/capture)

## Dampak & alasan severity
Tinggi: alur pembayaran utama tidak pernah memberikan akses setelah bayar. Ditemukan saat menulis tes BUG-029 (tes "signature valid diproses" terpaksa memakai `expire`).

## Usulan perbaikan
`return $this->belongsTo(PaymentPackage::class, 'payment_package_id');`. Tes: webhook settlement bertanda tangan valid → 200, status settled, entitlement dibuat; `PaymentTransaction::with('package')` mengembalikan paket.

## Riwayat status
- 2026-12-13 · open · dilaporkan implementer Task 27; dikonfirmasi di kode (`belongsTo` tanpa foreign key).
- 2026-12-13 · fixed · 4f21902 (web) · tes: MidtransWebhookSignatureTest · merged ke main
