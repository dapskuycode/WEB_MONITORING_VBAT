---
id: BUG-029
judul: MidtransService memakai kunci hard-coded 'SB-Mid-server-mock-key' bila MIDTRANS_SERVER_KEY kosong, sehingga signature webhook bisa dipalsukan; payload tak terverifikasi juga dicatat sebelum verifikasi
severity: tinggi
status: fixed
sumber: Temuan reviewer Task 15 (audit otorisasi route API), 13 Des 2026
area: backend-api
lingkungan: main dab8ab0 dan progress-lms (fix/uat-bugs-2026-12)
ditemukan: 2026-12-13
pemilik: ""
tags: [bug, keamanan, pembayaran, webhook]
---

# BUG-029 · Signature webhook Midtrans bisa dipalsukan saat server key kosong

## Ringkasan
`app/Services/MidtransService.php:20` mengisi `$this->serverKey = config('services.midtrans.server_key') ?? 'SB-Mid-server-mock-key'`. `config/services.php:30` membaca `env('MIDTRANS_SERVER_KEY')` tanpa default. Bila env tidak diisi (mis. staging baru, salah ketik nama variabel), signature SHA512(order_id+status_code+gross_amount+server_key) dihitung dengan kunci yang tertulis di repo. Siapa pun yang tahu kode bisa mengirim `POST /api/webhooks/midtrans` bertanda tangan sah dan menandai transaksi lunas → entitlement/membership aktif tanpa bayar.

Selain itu `WebhookController::midtrans` (`app/Http/Controllers/Api/WebhookController.php:27`) menyimpan seluruh payload mentah ke `webhook_logs` sebelum `verifySignature` (baris 41). Endpoint publik ini bisa dipakai membanjiri tabel log dengan data sembarang.

## Langkah reproduksi (hanya lokal, jangan ke server nyata)
1. Kosongkan `MIDTRANS_SERVER_KEY` di `.env` lokal.
2. Buat transaksi pending dengan `order_id` X dan `gross_amount` G.
3. Kirim webhook `transaction_status=settlement`, `status_code=200`, `signature_key=sha512(X.'200'.G.'SB-Mid-server-mock-key')`.

## Hasil yang diharapkan
Webhook ditolak (konfigurasi tidak lengkap → gagal tertutup); tidak ada baris log berisi payload penuh dari request tak terverifikasi.

## Hasil aktual
Signature dianggap valid, transaksi diproses sebagai settlement. Payload tercatat sebelum verifikasi.

## Bukti / lokasi kode
- `app/Services/MidtransService.php:20-21`
- `config/services.php:29-33`
- `app/Http/Controllers/Api/WebhookController.php:24-50`

## Dampak & alasan severity
Tinggi: bypass pembayaran bila env salah konfigurasi (kondisi realistis di staging/deploy baru). Dikunci oleh konfigurasi, bukan default aman.

## Usulan perbaikan
Hapus fallback mock key. Bila server key kosong: `verifySignature` selalu false dan log error (atau lempar di luar environment `local`/`testing`). Bandingkan signature dengan `hash_equals`. Di controller, verifikasi dulu; untuk signature tidak valid simpan log minimal (order_id, status `failed`, tanpa payload penuh) atau tidak sama sekali. Tes: server key null → webhook bertanda tangan mock key ditolak dan transaksi tetap pending; signature salah → tidak ada payload penuh di `webhook_logs`; signature benar → tetap diproses.

## Riwayat status
- 2026-12-13 · open · dilaporkan reviewer Task 15; dikonfirmasi di kode main dan fix/uat-bugs-2026-12.
- 2026-12-13 · fixed · 78e1aa6, e73ae91 (web) · tes: MidtransWebhookSignatureTest, ApiWriteRouteAuthorizationAuditTest · merged ke main
