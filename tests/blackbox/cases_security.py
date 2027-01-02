from common import *


def cases():
    own_a = product_of(11)  # sponsor-a
    g, a, b = Sess(), app('siswa-a'), app('pembeli-qris')
    leak = lambda r: [x for x in ('Stack trace', '#0 ', '/www/wwwroot', 'vendor/laravel', 'SQLSTATE', 'Whoops') if x in r.text]
    raw = lambda m, p, body, ct='application/json': Sess().req(m, '/api/v1' + p, data=body, headers={'Content-Type': ct, 'Accept': 'application/json'})

    def clean(r, *codes):
        l = leak(r); return r.status in codes and not l, f'HTTP {r.status}, bocor: {l or "tidak ada"}'

    def csrf():
        p = Page(web('admin'), '/admin/faqs'); c = p.comp('faq-manager')
        r = p.s.req('POST', p.upd, js={'components': [{'snapshot': c.snap, 'updates': {}, 'calls': []}]}, headers={'X-Livewire': '1', 'Accept': 'application/json'}); return r.status == 419, f'HTTP {r.status}'

    def snapshot_tamper():
        p = Page(web('admin'), '/admin/faqs'); c = p.comp('faq-manager'); c.snap = c.snap.replace('"faqId":null', '"faqId":1'); c.call(None); return c.status in (403, 419, 500) and c.status != 200, f'HTTP {c.status}'

    def reflected():
        t = web('admin').get('/admin/users?search=' + urllib.parse.quote('"><script>alert(7)</script>')).text; return '<script>alert(7)' not in t, 'dinetralkan'

    def stored():
        pool = []; s = student(pool, 'xss'); s.api('POST', '/user/demographics', {'name': '<img src=x onerror=alert(8)>'})
        c = Page(web('admin'), '/admin/users').comp('user-manager'); c.set(search=s.email); t = c.html; drop(pool)
        return s.email in t and '<img src=x onerror' not in t, 'dinetralkan' if '<img src=x onerror' not in t else 'SKRIP TERTANAM'

    def cert_doc():
        cid = b.api('GET', '/lms/credentials').json['data']['items'][0]['id']; r = a.api('GET', f'/lms/credentials/{cid}/document'); return r.status in (403, 404), f'HTTP {r.status}'

    def headers():
        h = g.get('/login').headers; miss = [k for k in ('X-Frame-Options', 'X-Content-Type-Options', 'Referrer-Policy') if not h.get(k)]; return not miss, f'kurang: {", ".join(miss) or "tidak ada"}'

    def cookie_flags():
        c = ' '.join(v for k, v in g.get('/login').headers.items() if k.lower() == 'set-cookie' and 'session' in v.lower()); return 'httponly' in c.lower() and 'samesite' in c.lower(), 'HttpOnly dan SameSite' if 'httponly' in c.lower() else 'tanpa HttpOnly'

    out = [(EG, f'Membuka {p}', '403 atau 404', lambda p=p: clean(g.get(p), 403, 404)) for p in ('/.env', '/.git/config', '/storage/logs/laravel.log', '/composer.json', '/phpinfo.php', '/telescope', '/horizon')]
    for path in ('../.env', '..%2f..%2f.env', 'learning/pdfs/x.pdf', '/etc/passwd', 'storage/app/private/fcm.json'):
        out.append((EG, f'Media dengan path "{path}"', 'Tidak dilayani', lambda path=path: clean(g.api('GET', '/media-file?path=' + path), 400, 403, 404, 422)))
    return out + [
        (EG, 'JSON rusak pada pendaftaran', '4xx tanpa jejak galat', lambda: clean(raw('POST', '/auth/register', b'{"name":'), 400, 422)),
        (EG, 'Larik sebagai email', '422, bukan 500', lambda: clean(g.api('POST', '/auth/login', {'email': ['a'], 'password': {'x': 1}}), 422)),
        (EG, 'Metode yang salah', '405 tanpa jejak galat', lambda: clean(g.api('GET', '/auth/login'), 405)),
        (EG, 'Alamat API yang tidak ada', '404 tanpa jejak galat', lambda: clean(g.api('GET', '/tidak-ada'), 404)),
        (EG, 'ID sangat besar', '404, bukan 500', lambda: clean(g.api('GET', '/courses/99999999999999999999999'), 404)),
        (EG, 'Form panel tanpa token CSRF', '419', csrf),
        (EG, 'Mengubah data terkunci di form panel', 'Ditolak', snapshot_tamper),
        (EG, 'Skrip pada pencarian pengguna', 'Dinetralkan', reflected),
        (EG, 'Skrip sebagai nama siswa, dilihat admin', 'Dinetralkan', stored),
        (EG, 'Mengunduh sertifikat orang lain', '403 atau 404', cert_doc),
        (EG, 'Membaca percobaan kuis orang lain', '403 atau 404', lambda: http(a.api('GET', f"/lms/attempts/{b.api('GET', '/lms/quizzes/7').json['data']['attempt']['id']}"), 403, 404)),
        (EG, 'Menandai notifikasi yang bukan miliknya', '403 atau 404', lambda: http(a.api('POST', '/user/notifications/999999/read'), 403, 404)),
        (EG, 'Siswa mengubah produk sponsor', '403', lambda: http(a.api('PUT', f'/products/{own_a}', {'price': 1}), 403)),
        (EG, 'Siswa mengubah kelas', '403', lambda: http(a.api('PUT', '/courses/1', {'title': 'x'}), 403)),
        (EP, 'Tajuk keamanan halaman masuk', 'Lengkap', headers),
        (EP, 'Kuki sesi', 'HttpOnly dan SameSite', cookie_flags),
    ]
