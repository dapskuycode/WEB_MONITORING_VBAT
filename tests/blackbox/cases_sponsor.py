from common import *


def cases():
    own_a = product_of(11)  # sponsor-a
    A, B, b = web('sponsor-a'), web('sponsor-b'), app('sponsor-b'); IMG = png(600, 600)
    OK = {'name': '', 'price': '50000', 'shopee_url': 'https://shopee.co.id/x'}

    def product(s=A, image=None, **k):
        c = form(s, '/sponsor/products', 'sponsor-products', 'openCreateModal')
        if image:
            c.upload('imageFile', *image)
        c.call('save', **{**OK, **k}); return c

    def quota():
        made, last = [], ''
        for n in range(6):
            c = form(B, '/sponsor/products', 'sponsor-products', 'openCreateModal'); c.call('save', **{**OK, 'name': f'BB kuota {STAMP}-{n}'}); last = str(c.val('flashMessage') or '')
            if f'BB kuota {STAMP}-{n}' not in Page(B, '/sponsor/products').html:
                break
            made.append(n)
        h = Page(B, '/sponsor/products'); ids = set(re.findall(r'(?:deleteProduct|editProduct)\((\d+)\)', h.html)) - {'29', '30'}
        for i in ids:
            h.comp('sponsor-products').call('deleteProduct', int(i))
        return 0 < len(made) <= 5 and 'kuota' in last.lower() and not re.search(f'BB kuota {STAMP}', Page(B, '/sponsor/products').html), f'{len(made)} diterima, lalu: {last[:60]}'

    def campaign(s, kind, comp, media=('b.png', png(1080, 608), 'image/png'), **k):
        c = form(s, '/sponsor/campaigns/' + kind, comp, 'openCreateModal')
        if media:
            c.upload('mediaFile', *media)
        c.call('submit', **{'title': '', 'target_url': 'https://shopee.co.id/x', **k}); return c

    links = [('https://shopee.co.id/produk', True), ('https://www.tokopedia.com/toko/produk', True), ('http://shopee.co.id/produk', False), ('https://contoh.com/produk', False),
             ('https://palsushopee.co.id/', False), ('https://shopee.co.id.contoh.com/', False), ('https://shopee.co.id@contoh.com/', False), ('javascript:alert(1)', False)]
    return [(DT, f'Tautan produk {u}', 'Diterima' if good else 'Ditolak', lambda u=u, good=good: (form_accepts if good else form_rejects)(product(shopee_url=u), 'shopee_url')) for u, good in links] + [
        (BVA, 'Harga -1', 'Ditolak', lambda: form_rejects(product(price='-1'), 'price')),
        (EP, 'Harga berupa huruf', 'Ditolak', lambda: form_rejects(product(price='murah'), 'price')),
        (BVA, 'Harga diskon sama dengan harga', 'Ditolak', lambda: form_rejects(product(discount_price='50000'), 'discount_price')),
        (BVA, 'Harga diskon Rp1 di bawah harga', 'Diterima', lambda: form_accepts(product(discount_price='49999'), 'discount_price')),
        (BVA, 'Nama produk 256 karakter', 'Ditolak', lambda: form_rejects(product(name='N' * 256), 'name')),
        (EP, 'Gambar produk berupa PDF', 'Ditolak', lambda: form_rejects(product(image=('a.pdf', pdf('x'), 'application/pdf')), 'imageFile')),
        (BVA, 'Gambar produk lebih dari 3 MB', 'Ditolak', lambda: form_rejects(product(image=('a.png', png(1200, 1000, noise=True), 'image/png')), 'imageFile')),
        (BVA, 'Kuota tier Kontribusi: 5 produk baru per bulan', 'Yang ke-6 ditolak dengan penjelasan', quota),
        (DT, 'Tier Kontribusi mengajukan Hero Slider', 'Ditolak', lambda: form_rejects(campaign(B, 'hero', 'hero-slider', title='x'), 'title')),
        (EP, 'Kampanye tanpa gambar', 'Ditolak', lambda: form_rejects(campaign(A, 'hero', 'hero-slider', media=None, title='x'), 'mediaFile')),
        (BVA, 'Tanggal selesai sebelum mulai', 'Ditolak', lambda: form_rejects(campaign(A, 'hero', 'hero-slider', start_date='2027-02-02', end_date='2027-02-01'), 'end_date')),
        (EP, 'Tautan kampanye bukan URL', 'Ditolak', lambda: form_rejects(campaign(A, 'hero', 'hero-slider', target_url='bukan url'), 'target_url')),
        (EG, 'Tautan kampanye javascript:', 'Ditolak', lambda: form_rejects(campaign(A, 'hero', 'hero-slider', target_url='javascript:alert(1)'), 'target_url')),
        (EG, 'Gambar kampanye berupa HTML', 'Ditolak', lambda: form_rejects(campaign(A, 'hero', 'hero-slider', media=('a.png', b'<script>x</script>', 'image/png')), 'mediaFile')),
        (EG, 'Sponsor B mengubah produk sponsor A lewat API', '403', lambda: http(b.api('PUT', f'/products/{own_a}', {'price': 1}), 403)),
        (EG, 'Sponsor B menghapus produk sponsor A lewat API', '403', lambda: http(b.api('DELETE', f'/products/{own_a}'), 403)),
        (EG, 'Sponsor B membuka produk sponsor A di panel', '404', lambda: (lambda c: (c.status in (403, 404), f'HTTP {c.status}'))(form(B, '/sponsor/products', 'sponsor-products', ('editProduct', own_a)))),
        (EG, 'Sponsor B mengubah profil sponsor A', '403', lambda: http(b.api('PUT', '/sponsors/11', {'name': 'x'}), 403)),
    ]
