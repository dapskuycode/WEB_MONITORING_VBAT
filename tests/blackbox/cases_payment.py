from common import *


def cases():
    g, a, p, owner, alumni = Sess(), app('siswa-a'), app('pembeli-pending'), app('pembeli-qris'), app('alumni-c')
    buy = lambda s, **k: s.api('POST', '/payment/transactions', k)
    order = lambda: p.api('GET', '/payment/transactions/4').json['data']
    hook = lambda body: g.api('POST', '/webhooks/midtrans', body)
    code = lambda r, c: (r.status == 422 and err(r) == c, f'HTTP {r.status} {err(r)}')

    def tampered():
        r = buy(p, package_id=2, amount=1, price=1, gross_amount=1); return r.status in (200, 201) and int(float(r.json['data']['amount'])) == 2000000, f"Rp{r.json['data'].get('amount')}"

    def twice():
        x = [buy(p, package_id=2).json['data'].get('order_id') for _ in range(2)]; return x[0] == x[1] == order()['external_reference'], 'pesanan sama' if x[0] == x[1] else 'pesanan berbeda'

    def forged(**k):
        before = order()['status']
        r = hook({'order_id': order()['external_reference'], 'status_code': '200', 'gross_amount': '2000000.00', 'transaction_status': 'settlement', 'signature_key': 'f' * 128, **k})
        return r.status in (400, 401, 403) and order()['status'] == before == 'pending', f'HTTP {r.status}, pesanan {order()["status"]}'

    def packages(s, want):
        n = [x['name'] for x in s.api('GET', '/payment/packages').json['data']]; has = 'Perpanjangan Tahunan' in n; return has is want, 'tampil' if has else 'tidak tampil'

    def own_only():
        l = a.api('GET', '/payment/transactions').json['data']; return all(x['user_id'] == (a.user.get('user') or a.user).get('id') for x in l), f'{len(l)} transaksi, semua miliknya'

    return [
        (DT, 'Tamu membeli paket', '401', lambda: http(buy(g, package_id=1), 401)),
        (EP, 'Tanpa paket', '422', lambda: rejects(buy(a), 'package_id')),
        (EP, 'Paket berupa huruf', '422', lambda: rejects(buy(a, package_id='abc'), 'package_id')),
        (BVA, 'Paket nomor 0', '422', lambda: rejects(buy(a, package_id=0), 'package_id')),
        (BVA, 'Paket yang tidak ada', '422', lambda: rejects(buy(a, package_id=999999), 'package_id')),
        (EP, 'Metode pembayaran karangan', '422', lambda: rejects(buy(a, package_id=1, payment_method='tunai'), 'payment_method')),
        (EG, 'Mengirim harga Rp1 dari aplikasi', 'Tetap harga server Rp2.000.000', tampered),
        (ST, 'Checkout paket yang sama dua kali', 'Pesanan yang sama', twice),
        (DT, 'Pembeli permanen membeli paket yang dimiliki', 'PACKAGE_ALREADY_OWNED', lambda: code(buy(owner, package_id=3), 'PACKAGE_ALREADY_OWNED')),
        (DT, 'Bukan alumni membeli perpanjangan', 'RENEWAL_NOT_ELIGIBLE', lambda: code(buy(a, package_id=4), 'RENEWAL_NOT_ELIGIBLE')),
        (DT, 'Paket perpanjangan untuk alumni', 'Tampil', lambda: packages(alumni, True)),
        (DT, 'Paket perpanjangan untuk siswa biasa', 'Tidak tampil', lambda: packages(a, False)),
        (DT, 'Paket perpanjangan untuk tamu', 'Tidak tampil', lambda: packages(g, False)),
        (EP, 'Riwayat transaksi', 'Hanya milik sendiri', own_only),
        (EG, 'Membuka transaksi orang lain', '403 atau 404', lambda: http(a.api('GET', '/payment/transactions/4'), 403, 404)),
        (EG, 'Webhook lunas dengan tanda tangan palsu', 'Ditolak, pesanan tetap menunggu', forged),
        (EG, 'Webhook tanpa tanda tangan', 'Ditolak, pesanan tetap menunggu', lambda: forged(signature_key=None)),
        (EP, 'Webhook kosong', '400 atau 422', lambda: http(hook({}), 400, 422)),
        (ST, 'Transaksi kedaluwarsa', 'Status kedaluwarsa, tanpa akses', lambda: ((lambda b: (b.api('GET', '/payment/transactions/5').json['data']['status'] == 'expired' and not b.api('GET', '/entitlements/access').json['data']['access']['android']['has_access'], 'expired, Android terkunci'))(app('pembeli-batal')))),
        (EP, 'Halaman kembali setelah bayar', '200', lambda: http(g.get('/payment/finish'), 200)),
    ]
