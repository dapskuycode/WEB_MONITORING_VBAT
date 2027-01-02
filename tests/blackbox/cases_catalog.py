from common import *

PARALLEL = 3


def cases():
    g = Sess(); a = app('siswa-a')
    get = lambda p, s=g: s.api('GET', p)
    q = lambda text, **k: get('/search?' + urllib.parse.urlencode({'q': text, **k}))
    hits = lambda r: {k: len(v) for k, v in r.json['data'].items() if isinstance(v, list)}
    titles = lambda p: json.dumps(get(p).json, ensure_ascii=False)

    def search(text, want, **k):
        r = q(text, **k); n = hits(r) if r.status == 200 else {}; return r.status == 200 and want(n), f'HTTP {r.status} {n}'

    none = lambda n: sum(n.values()) == 0
    hidden = lambda path, text: lambda: (text not in titles(path), 'tidak tampil' if text not in titles(path) else 'TAMPIL')
    shown = lambda path, text: lambda: (text in titles(path), 'tampil' if text in titles(path) else 'tidak tampil')

    def no_event_price():
        bad = [p['name'] for p in get('/shop/products').json['data'] if int(float(p.get('discount_price') or p['price'])) != int(float(p['price']))]
        return not bad, f'{len(bad)} produk berubah harga'

    def real_links():
        page = r'^https://(shopee\.co\.id/.+-i\.\d+\.\d+|www\.tokopedia\.com/[\w-]+/[\w-]{12,})$'
        rows = get('/shop/products').json['data']; bad = [p['name'] for p in rows if not re.search(page, p.get('shopee_url') or p.get('tokopedia_url') or '')]
        return rows and not bad, f'{len(rows)} produk, {len(bad)} tanpa tautan produk'

    def wishlist():
        first = get('/shop/products').json['data'][0]['id']; r = [a.api('POST', '/wishlist/toggle', {'product_id': first}) for _ in range(2)]; s = [x.json.get('is_wishlisted') for x in r]
        return all(x.status == 200 for x in r) and s[0] != s[1], f'{s[0]} lalu {s[1]}'

    def paid_leak():
        r = get('/courses/1'); t = r.text; bad = [x for x in ('mjOSWGxr4-E', 'youtube_video_id":"', 'learning/pdfs', 'mode dioda mengukur') if x in t]
        m = get('/learning-materials?per_page=100').text; bad += [x for x in ('mjOSWGxr4-E', '5jdrG8f2Q7o') if x in m]
        return r.status == 200 and not bad, f'bocor: {bad or "tidak ada"}'

    def pages(n):
        r = get(f'/courses?per_page={n}'); return r.status in (200, 422), f'HTTP {r.status} {len(r.json.get("data") or []) if r.status == 200 else ""}'

    def kta_masked():
        no = app('pembeli-qris').api('GET', '/membership').json['data']['membership_number']; r = get('/membership/verify/' + no); t = r.text
        return r.status == 200 and r.json['data']['is_active'] and 'Pembeli' not in t, f"nama {r.json['data']['user_name']}"

    return [
        (EP, 'Cari "LCD"', 'Ada produk', lambda: search('LCD', lambda n: n['products'] > 0)),
        (EP, 'Cari huruf kecil "lcd"', 'Sama seperti huruf besar', lambda: (hits(q('lcd')) == hits(q('LCD')), str(hits(q('lcd'))))),
        (EP, 'Cari kata yang tidak ada', 'Semua kosong, 200', lambda: search('xqzkata', none)),
        (BVA, 'Cari teks kosong', 'Semua kosong, 200', lambda: search('', none)),
        (BVA, 'Cari 100 karakter', '200', lambda: search('a' * 100, lambda n: True)),
        (BVA, 'Cari 5.000 karakter', '200, tidak error', lambda: search('a' * 5000, lambda n: True)),
        (EG, 'Cari "L%D" (tanda persen di tengah kata)', 'Tidak dianggap pengganti huruf', lambda: search('L%D', none)),
        (EG, 'Cari tanda "_"', 'Tidak cocok dengan semua data', lambda: search('_', none)),
        (EG, 'Cari kutip dan suntikan SQL', '200, kosong', lambda: search("' OR '1'='1", none)),
        (EG, 'Cari emoji', '200', lambda: search('\U0001f527', lambda n: True)),
        (BVA, 'Batas hasil 0, 1, 30, dan 31', 'Paling banyak 30 per jenis', lambda: (all(max(hits(q('a', limit=x)).values()) <= 30 for x in (0, 1, 30, 31, -5)), 'paling banyak ' + str(max(max(hits(q('a', limit=x)).values()) for x in (0, 31))))),
        (EP, 'Kelas yang tidak ada', '404', lambda: http(get('/courses/999999'), 404)),
        (EP, 'ID kelas berupa huruf', '404', lambda: http(get('/courses/abc'), 404)),
        (ST, 'Kelas yang diarsipkan', '404', lambda: http(get('/courses/3'), 404)),
        (ST, 'Kelas arsip di daftar katalog', 'Tidak tampil', hidden('/courses', '[UAT]')),
        (DT, 'Detail kelas berbayar sebagai tamu', 'Tanpa ID video, PDF, atau isi materi', paid_leak),
        (BVA, 'Kelas per halaman 0', '200 atau 422, tidak error', lambda: pages(0)),
        (BVA, 'Kelas per halaman 1000', '200 atau 422, tidak error', lambda: pages(1000)),
        (EP, 'Produk yang sudah dihapus', 'Tidak tampil', hidden('/shop/products', 'Blower Quick 857D')),
        (EP, 'Mitra nonaktif di daftar mitra', 'Tidak tampil', hidden('/sponsors/partners', 'TITAN')),
        (DT, 'Harga produk tanpa event yang berjalan', 'Sama dengan harga dasar', no_event_price),
        (EP, 'Tautan marketplace tiap produk', 'Menuju halaman produk, bukan beranda toko', real_links),
        (EP, 'Produk yang tidak ada', '404', lambda: http(get('/products/999999'), 404)),
        (ST, 'Event yang dinonaktifkan', 'Tidak tampil', hidden('/shop/events/active', 'Promo Awal Tahun 2027')),
        (ST, 'Banner yang sudah lewat tanggalnya', 'Tidak tampil', hidden('/banners/popup', 'Mega Promo Diskon Sparepart 2026')),
        (ST, 'Banner yang menunggu persetujuan', 'Tidak tampil', hidden('/banners/hero', 'Mikroskop trinokuler Digital Ways')),
        (EP, 'Banner beranda, kartu, toko, dan popup', 'Masing-masing ada isinya', lambda: (all(get('/banners/' + b).json['data'] for b in ('hero', 'cards', 'shop-horizontal', 'popup')), 'semua terisi')),
        (ST, 'Konter yang menunggu persetujuan', 'Tidak tampil', hidden('/alumni/shops', 'Surabaya Gadget Clinic')),
        (ST, 'Simpan lalu batalkan wishlist', 'Status berganti', wishlist),
        (EP, 'Wishlist produk yang tidak ada', '404 atau 422', lambda: http(a.api('POST', '/wishlist/toggle', {'product_id': 999999}), 404, 422)),
        (EP, 'Wishlist tanpa masuk', '401', lambda: http(g.api('POST', '/wishlist/toggle', {'product_id': 37}), 401)),
        (EP, 'Jenis bookmark di luar pilihan', '422', lambda: http(a.api('POST', '/bookmarks/toggle', {'bookmarkable_type': 'user', 'bookmarkable_id': 1}), 422)),
        (EP, 'Model HP untuk merek yang ada', '200 dan ada model', lambda: (len(get('/device-brands/samsung/models').json['data']) > 0, 'ada model')),
        (EP, 'Model HP untuk merek yang tidak ada', '404', lambda: http(get('/device-brands/merek-karangan/models'), 404)),
        (EP, 'Kota di Jawa Barat', '27 kabupaten/kota', lambda: (len(get('/regions/cities/32').json['data']) == 27, f"{len(get('/regions/cities/32').json['data'])}")),
        (EP, 'Info yang tidak ada', '404', lambda: http(get('/info/slug-karangan'), 404)),
        (EP, 'Syarat, privasi, tentang, persetujuan', 'Semua 200', lambda: ([get('/legal/' + x).status for x in ('terms', 'privacy', 'about', 'consent')] == [200] * 4, 'HTTP 200 x4')),
        (DT, 'Inbox tamu', 'Tanpa pengumuman khusus pemilik Android', hidden('/notifications', 'Kelas offline mulai')),
        (EP, 'Verifikasi nomor sertifikat acak', '404 tanpa nama', lambda: http(get('/certificates/verify/ACAK123'), 404)),
        (ST, 'Halaman sertifikat yang dicabut', 'Tertulis dicabut', lambda: ((lambda r: ('abut' in r.text, f'HTTP {r.status}'))(g.get('/verify/76957769-0b0f-43be-b2c3-5d079fb55371')))),
        (EP, 'Verifikasi KTA yang sah', 'Aktif, nama disamarkan', kta_masked),
        (EP, 'Verifikasi KTA karangan', '404', lambda: http(get('/membership/verify/VBAT-202701-ZZZZZZ'), 404)),
    ]
