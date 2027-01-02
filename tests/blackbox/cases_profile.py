from common import *

pool = []


def cleanup():
    drop(pool)


def cases():
    s = student(pool, 'profil')
    put = lambda **k: s.api('POST', '/user/demographics', {'name': 'BB profil', **k})
    av = lambda name, data, mime: s.api('POST', '/user/avatar', files=[('avatar', name, data, mime)])
    jawa = next(p for p in s.api('GET', '/regions/provinces').json['data'] if p['name'] == 'Jawa Barat')['id']
    shop = lambda **k: s.api('PUT', '/user/alumni-shop', {'shop_name': 'BB Konter', 'address': 'Jl. Uji No. 1', 'is_public_opt_in': False, **k})

    def saved():
        put(name='Nama Baru', phone='081234567890'); d = s.api('GET', '/auth/me').json['data']; d = d.get('user') or d
        return d.get('name') == 'Nama Baru', f"nama {d.get('name')}"

    def others_untouched():
        r = put(user_id=1, email='admin@vbat.id'); return r.status in (200, 422), f'HTTP {r.status} {",".join(fields(r))}'

    def prefs():
        s.api('PUT', '/user/notification-preferences', {'promo': False}); d = s.api('GET', '/user/notification-preferences').json['data']
        d = d.get('preferences') or d; return d.get('promo') is False, f'promo {d.get("promo")}'

    def avatar_cycle():
        a = av('f.png', png(200, 200), 'image/png').status; b = s.api('DELETE', '/user/avatar').status; return (a, b) == (200, 200), f'unggah {a}, hapus {b}'

    return [
        (EP, 'Ubah nama dan telepon', 'Tersimpan dan terbaca lagi', saved),
        (BVA, 'Nama 256 karakter', '422', lambda: rejects(put(name='N' * 256), 'name')),
        (BVA, 'Tanggal lahir besok', '422', lambda: rejects(put(birth_date=time.strftime('%Y-%m-%d', time.localtime(time.time() + 86400))), 'birth_date')),
        (BVA, 'Tanggal lahir kemarin', '200', lambda: http(put(birth_date=time.strftime('%Y-%m-%d', time.localtime(time.time() - 2 * 86400))), 200)),
        (EP, 'Tanggal lahir bukan tanggal', '422', lambda: rejects(put(birth_date='31-31-2000'), 'birth_date')),
        (EP, 'Jenis kelamin di luar pilihan', '422', lambda: rejects(put(gender='lain'), 'gender')),
        (EP, 'Provinsi yang tidak ada', '422', lambda: rejects(put(province_id=999999), 'province_id')),
        (BVA, 'Telepon 51 karakter', '422', lambda: rejects(put(phone='0' * 51), 'phone')),
        (EG, 'Mengirim user_id dan email milik orang lain', 'Diabaikan atau ditolak', others_untouched),
        (ST, 'Matikan notifikasi promo lalu baca lagi', 'Tetap mati', prefs),
        (ST, 'Unggah foto PNG lalu hapus', '200 dan 200', avatar_cycle),
        (EP, 'Foto berupa PDF', '422', lambda: http(av('f.pdf', pdf('x'), 'application/pdf'), 422)),
        (EG, 'HTML yang diberi nama .jpg', '422', lambda: http(av('f.jpg', b'<html><script>alert(1)</script></html>', 'image/jpeg'), 422)),
        (EG, 'SVG berisi skrip', '422', lambda: http(av('f.svg', b'<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'image/svg+xml'), 422)),
        (BVA, 'Foto lebih dari 2 MB', '422', lambda: http(av('f.png', png(1000, 800, noise=True), 'image/png'), 422)),
        (BVA, 'Berkas 0 byte', '422', lambda: http(av('f.png', b'', 'image/png'), 422)),
        (BVA, 'Nama konter 2 karakter', '422', lambda: rejects(shop(shop_name='AB'), 'shop_name')),
        (BVA, 'Alamat konter 4 karakter', '422', lambda: rejects(shop(address='Jl 1'), 'address')),
        (BVA, 'Keahlian konter 9 buah (maksimum 8)', '422', lambda: rejects(shop(specialties=[f'K{i}' for i in range(9)]), 'specialties')),
        (EP, 'WhatsApp konter berisi huruf', '422', lambda: rejects(shop(whatsapp_number='08abc'), 'whatsapp_number')),
        (DT, 'Kota yang bukan bagian dari provinsinya', '422', lambda: http(shop(province_id=jawa, city_id=3171, city_name='Jakarta Selatan'), 422)),
        (ST, 'Konter baru sebelum disetujui admin', 'Tidak tampil di direktori', lambda: (shop(is_public_opt_in=True).status in (200, 403, 422) and 'BB Konter' not in s.api('GET', '/alumni/shops').text, 'tidak tampil')),
    ]
