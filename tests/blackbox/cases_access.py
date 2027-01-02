from common import *
from concurrent.futures import ThreadPoolExecutor

ADMIN = ('alumni-shops analytics audit best-deals bulk-upload campaigns certificates classes classes/create classes/1 devices events faqs feed info legal '
         'memberships notifications official-store products rules sales sponsors transactions users').split()
STAFF = ['content', 'quizzes', 'lms/reviews']
SPONSOR = ['sponsor/dashboard', 'sponsor/products', 'sponsor/notifications', 'sponsor/campaigns/hero', 'sponsor/campaigns/card', 'sponsor/campaigns/horizontal', 'sponsor/campaigns/popup']
API_READ = ('analytics/dashboard?from=2026-12-01&to=2027-01-02 audit-logs benefit-categories best-deals feed-configs info lms/assignments lms/reviews lms/submissions notifications notifications/unread-count placement-configs users').split()
API_WRITE = [('POST', p) for p in ('benefit-categories', 'best-deals', 'device-brands', 'feed-configs', 'help/faqs', 'info', 'lms/assignments', 'lms/gradebook/bulk-publish', 'placement-configs', 'push-broadcast', 'users')] + \
    [('PUT', p) for p in ('alumni-shops/999999/moderate', 'campaigns/999999', 'info/999999', 'sponsors/999999/tier', 'users/999999')] + [('DELETE', p) for p in ('best-deals/999999', 'info/999999', 'products/999999', 'users/999999')]


def cases():
    shown_ad = Sess().api('GET', '/banners/hero').json['data'][0]['id']
    who = {'tamu': None, 'siswa biasa': 'siswa-a', 'pembeli belum bayar': 'pembeli-pending', 'alumni aktif': 'alumni-c', 'pembeli bundle (Android tuntas)': 'pembeli-qris'}
    full = app('pembeli-qris')
    first = lambda cid: next(x for m in full.api('GET', f'/lms/courses/{cid}').json['data']['modules'] for x in m['activities'] if x['kind'] == 'material' and x['material_type'] == 'text_content')['id']
    res = {'materi kelas gratis': first(7), 'materi kelas Android': first(1), 'materi kelas iPhone': first(2), 'kasus Hardware Solution Android': first(8), 'kasus Hardware Solution iPhone': first(9)}
    opens = {'siswa biasa': 'Y----', 'pembeli belum bayar': 'Y----', 'alumni aktif': 'YYY--', 'pembeli bundle (Android tuntas)': 'YYYY-'}
    out = []
    for name, key in who.items():
        for i, (label, mid) in enumerate(res.items()):
            ok_codes = (401,) if key is None else ((200,) if opens[name][i] == 'Y' else (403,))
            out.append((DT, f'{name} membuka {label}', {401: 'Harus masuk (401)', 200: 'Terbuka (200)', 403: 'Terkunci (403)'}[ok_codes[0]],
                        lambda key=key, mid=mid, c=ok_codes: http((app(key) if key else Sess()).api('GET', f'/lms/materials/{mid}/content'), *c)))

    def sweep(items, call, good):
        with ThreadPoolExecutor(5) as ex:
            bad = [f'{i}={s}' for i, s in zip(items, ex.map(call, items)) if not good(s)]
        return not bad, f'{len(items)} diperiksa, menyimpang: {" ".join(bad) or "tidak ada"}'

    page = lambda key: lambda p: (web(key) if key else Sess()).get('/' + p).status
    shut = lambda s: s in (302, 403, 404)
    admin_pages = ['dashboard'] + ['admin/' + p for p in ADMIN]; staff_pages = ['admin/' + p for p in STAFF]
    for name, key, allowed, denied in (('Tamu', None, [], admin_pages + staff_pages + SPONSOR), ('Siswa', 'siswa-a', [], admin_pages + staff_pages + SPONSOR),
                                       ('Sponsor', 'sponsor-a', SPONSOR, admin_pages + staff_pages), ('Instruktur', 'instruktur', staff_pages, admin_pages + SPONSOR), ('Admin', 'admin', admin_pages + staff_pages, [])):
        if denied:
            out.append((DT, f'{name} membuka {len(denied)} halaman yang bukan haknya', 'Semua ditolak', lambda k=key, d=denied: sweep(d, page(k), shut)))
        if allowed:
            out.append((DT, f'{name} membuka {len(allowed)} halaman miliknya', 'Semua 200', lambda k=key, d=allowed: sweep(d, page(k), lambda s: s == 200)))
    read = lambda key: lambda p: (app(key) if key else Sess()).api('GET', '/admin/' + p).status
    write = lambda key: lambda mp: (app(key) if key else Sess()).api(mp[0], '/admin/' + mp[1], {}).status
    no = lambda s: s in (403, 404)
    out += [
        (DT, 'Siswa menyetujui kampanye yang benar-benar ada', '403', lambda: http(app('siswa-a').api('PUT', f'/admin/campaigns/{shown_ad}', {'status': 'rejected'}), 403)),
        (DT, 'Sponsor mengubah tiernya sendiri', '403', lambda: http(app('sponsor-a').api('PUT', '/admin/sponsors/11/tier', {'tier': 'diamond'}), 403)),
        (DT, 'API baca admin tanpa token', 'Semua 401', lambda: sweep(API_READ, read(None), lambda s: s == 401)),
        (DT, 'API baca admin sebagai siswa', 'Semua 403', lambda: sweep(API_READ, read('siswa-a'), lambda s: s == 403)),
        (DT, 'API baca admin sebagai sponsor', 'Semua 403', lambda: sweep(API_READ, read('sponsor-a'), lambda s: s == 403)),
        (DT, 'API baca admin sebagai admin', 'Semua 200', lambda: sweep(API_READ, read('admin'), lambda s: s == 200)),
        (DT, 'API tulis admin tanpa token', 'Semua 401', lambda: sweep(API_WRITE, write(None), lambda s: s == 401)),
        (DT, 'API tulis admin sebagai siswa', 'Semua ditolak (403, atau 404 untuk ID karangan)', lambda: sweep(API_WRITE, write('siswa-a'), no)),
        (DT, 'API tulis admin sebagai sponsor', 'Semua ditolak (403, atau 404 untuk ID karangan)', lambda: sweep(API_WRITE, write('sponsor-a'), no)),
    ]
    return out
