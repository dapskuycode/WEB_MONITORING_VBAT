---
id: BUG-031
judul: Webhook refund Midtrans untuk transaksi yang sudah settled dijawab "Already processed" sehingga cabang refund tidak pernah jalan dan entitlement tidak dicabut
severity: sedang
status: fixed
sumber: Temuan implementer Task 28 (perbaikan BUG-030), 13 Des 2026
area: backend-api
lingkungan: main dan fix/uat-bugs-2026-12 (setelah BUG-030)
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, pembayaran, webhook, entitlement]
---

# BUG-031 · Refund Midtrans tidak mencabut akses

## Ringkasan
`WebhookController::midtrans` menghentikan pemrosesan dengan respons "Already processed" bila transaksi sudah tidak pending. Refund dari Midtrans selalu datang untuk transaksi yang sudah `settled`, jadi cabang refund (yang sejak BUG-030 mengubah entitlement menjadi `revoked`) tidak pernah tercapai. Pengguna yang uangnya dikembalikan tetap memiliki akses.

## Langkah reproduksi (lokal)
1. Transaksi settled dengan entitlement aktif.
2. Kirim webhook bertanda tangan valid `transaction_status=refund`.

## Hasil yang diharapkan
Transaksi ditandai refunded, entitlement terkait `revoked`.

## Hasil aktual
"Already processed"; entitlement tetap aktif.

## Bukti / lokasi kode
- `app/Http/Controllers/Api/WebhookController.php` (guard idempoten sebelum switch status)

## Dampak & alasan severity
Sedang: kebocoran akses berbayar setelah refund; refund jarang dan dilakukan manual oleh admin di dashboard Midtrans.

## Usulan perbaikan
Guard idempoten hanya untuk transisi yang sama (status tujuan == status sekarang); izinkan transisi `settled -> refund/partial_refund/chargeback`. Tes: settled + webhook refund valid → entitlement revoked; webhook settlement berulang tetap tidak menggandakan entitlement.

## Riwayat status
- 2026-12-13 · open · dilaporkan implementer Task 28.
- 2026-12-13 · fixed · ac23d9b, a8034c3 (web) · tes: MidtransWebhookSignatureTest · merged ke main
