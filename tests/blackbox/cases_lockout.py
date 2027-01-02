from common import *


def cases():
    def api():
        codes = [Sess().api('POST', '/auth/login', {'email': 'bb-lockout@example.com', 'password': 'salah'}) for _ in range(12)]
        last = codes[-1]; return last.status == 429 and bool(last.headers.get('Retry-After')), f'HTTP {[r.status for r in codes][-3:]} {last.json.get("message", "")[:60]}'

    def indonesian():
        m = Sess().api('POST', '/auth/login', {'email': 'bb-lockout@example.com', 'password': 'salah'}).json.get('message', '')
        return 'Too Many' not in m and bool(m), m[:80]

    def other_pages_stay_open():
        r = Sess().get('/verify/ACAK123'); return r.status == 404, f'HTTP {r.status}'

    return [
        (BVA, '12 kali masuk dengan sandi salah dalam satu menit', '429 dengan Retry-After', api),
        (EG, 'Pesan saat diblokir', 'Bahasa Indonesia', indonesian),
        (EG, 'Halaman publik saat login diblokir', 'Tetap terbuka', other_pages_stay_open),
    ]
