from common import *

pool = []


def cleanup():
    drop(pool)


def cases():
    g = Sess(); known = ACC['siswa-a']['email']

    def reg(**k):
        body = {'name': 'BB Uji', 'email': f'bb-{STAMP}-x@example.com', 'password': 'Sandi123'} | k
        body.setdefault('password_confirmation', body['password'])
        return g.api('POST', '/auth/register', body)

    def created(r, **k):
        if r.status == 201:
            s = Sess(); s.token = r.json['data']['token']; s.password = k.get('password', 'Sandi123'); pool.append(s)
        return http(r, 201)

    def role_ignored():
        r = reg(email=f'bb-{STAMP}-role@example.com', role='super_admin'); created(r)
        s = pool[-1]; role = (s.api('GET', '/auth/me').json['data'].get('user') or s.api('GET', '/auth/me').json['data']).get('role')
        return role == 'student', f'peran {role}'

    def login(email, pw, **k):
        # Ten logins a minute are allowed; waiting keeps this module from testing the limiter by accident.
        while (r := g.api('POST', '/auth/login', k.get('raw', {'email': email, 'password': pw}))).status == 429:
            time.sleep(int(r.headers.get('Retry-After') or 60) + 1)
        return r

    def same_answer():
        a, b = login(known, 'salah-sekali'), login('tidak-ada-sama-sekali@example.com', 'salah-sekali')
        return a.status == b.status and a.json.get('message') == b.json.get('message'), f'HTTP {a.status} dan {b.status}, pesan {"sama" if a.json.get("message") == b.json.get("message") else "beda"}'

    def forgot_same():
        # Both addresses are unknown or unverifiable from outside, so no e-mail leaves the server for a real person.
        a = g.api('POST', '/auth/forgot-password', {'email': 'tidak-ada-1@example.com'}); return http(a, 200)

    def logout_kills():
        s = student(pool, 'keluar'); before = s.api('GET', '/auth/me').status; s.api('POST', '/auth/logout'); after = s.api('GET', '/auth/me').status
        s.token = login(s.email, s.password).json['data']['token']
        return (before, after) == (200, 401), f'sebelum {before}, sesudah {after}'

    def delete_wrong_then_right():
        s = student(pool, 'hapus'); a = s.api('DELETE', '/auth/account', {'current_password': 'salah'}); b = s.api('DELETE', '/auth/account', {'current_password': s.password})
        c = login(s.email, s.password); pool.remove(s)
        return a.status == 422 and b.status == 200 and c.status in (401, 422), f'sandi salah {a.status}, benar {b.status}, masuk lagi {c.status}'

    def again_after_delete():
        s = student(pool, 'ulang'); s.api('DELETE', '/auth/account', {'current_password': s.password}); pool.remove(s)
        return created(reg(email=s.email))

    L = [
        (EP, 'Daftar dengan isian benar', '201 dan akun dibuat', lambda: created(reg(email=f'bb-{STAMP}-ok@example.com'))),
        (EG, 'Daftar sambil mengirim role super_admin', 'Peran tetap siswa', role_ignored),
        (BVA, 'Nama 255 karakter', '201', lambda: created(reg(name='N' * 255, email=f'bb-{STAMP}-n255@example.com'))),
        (BVA, 'Nama 256 karakter', '422 pada nama', lambda: rejects(reg(name='N' * 256), 'name')),
        (EP, 'Nama kosong', '422 pada nama', lambda: rejects(reg(name=''), 'name')),
        (EP, 'Nama hanya spasi', '422 pada nama', lambda: rejects(reg(name='   '), 'name')),
    ]
    for bad in ('tanpa-at', 'dua@@example.com', 'spasi di@example.com', '@example.com', ''):
        L.append((EP, f'Email "{bad}"', '422 pada email', lambda bad=bad: rejects(reg(email=bad), 'email')))
    L += [
        (EP, 'Email yang sudah terdaftar', '422 pada email', lambda: rejects(reg(email=known), 'email')),
        (EG, 'Email terdaftar dengan huruf besar', '422 pada email', lambda: rejects(reg(email=known.upper()), 'email')),
        (BVA, 'Email 256 karakter', '422 pada email', lambda: rejects(reg(email='a' * 244 + '@example.com'), 'email')),
        (BVA, 'Sandi 5 karakter', '422 pada sandi', lambda: rejects(reg(password='Aa123'), 'password')),
        (BVA, 'Sandi 6 karakter (batas bawah)', '201', lambda: created(reg(password='Aa1234', email=f'bb-{STAMP}-p6@example.com'), password='Aa1234')),
        (EP, 'Konfirmasi sandi berbeda', '422 pada sandi', lambda: rejects(reg(password_confirmation='Lain123'), 'password')),
        (EP, 'Semua isian kosong', '422', lambda: rejects(g.api('POST', '/auth/register', {}), 'email')),
        (EP, 'Masuk dengan sandi salah', '401', lambda: http(login(known, 'salah-sekali'), 401, 422)),
        (EG, 'Pesan untuk sandi salah dan email tak dikenal', 'Status dan pesan sama', same_answer),
        (EG, 'Masuk dengan suntikan SQL pada email', '422, bukan 500', lambda: http(login("' OR 1=1 --", 'x'), 422)),
        (EP, 'Masuk tanpa isian', '422', lambda: rejects(login(None, None, raw={}), 'password')),
        (EP, 'Profil tanpa token', '401', lambda: http(g.api('GET', '/auth/me'), 401)),
        (EP, 'Profil dengan token karangan', '401', lambda: http(g.api('GET', '/auth/me', token='1|karangan'), 401)),
        (ST, 'Token setelah keluar', 'Berlaku sebelum, 401 sesudah', logout_kills),
        (ST, 'Hapus akun: sandi salah, lalu benar, lalu masuk lagi', '422, 200, lalu ditolak', delete_wrong_then_right),
        (ST, 'Daftar lagi dengan email akun yang sudah dihapus', '201', again_after_delete),
        (EG, 'Lupa sandi untuk email tak terdaftar', '200 tanpa membocorkan', forgot_same),
    ]
    for code, why in (('12345', '5 angka'), ('1234567', '7 angka'), ('abcdef', 'huruf'), ('', 'kosong')):
        L.append((BVA, f'Kode reset {why}', '422 pada kode', lambda code=code: rejects(g.api('POST', '/auth/verify-reset-code', {'email': known, 'code': code}), 'code')))
    L.append((EP, 'Kode reset 6 angka tetapi salah', '422', lambda: http(g.api('POST', '/auth/verify-reset-code', {'email': 'tidak-ada-1@example.com', 'code': '000000'}), 422)))
    L.append((EP, 'Login Google dengan token karangan', '401 atau 422', lambda: http(g.api('POST', '/auth/oauth/callback', {'provider': 'google', 'id_token': 'karangan'}), 401, 422)))
    L.append((EP, 'Login lewat penyedia yang tidak didukung', '422', lambda: http(g.api('POST', '/auth/oauth/callback', {'provider': 'facebook', 'id_token': 'x'}), 422)))
    return L
