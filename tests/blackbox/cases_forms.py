from common import *
from datetime import date, timedelta
from pathlib import Path

PARALLEL = 4  # every case opens its own form
pool = []
KIT = Path(__file__).parents[2] / 'docs/testing/kit'


def cleanup():
    drop(pool)


def cases():
    adm = web('admin'); day = lambda n: (date.today() + timedelta(days=n)).isoformat(); out = []

    def add(path, comp, opening, save, base):
        """Checks one field at a time: base holds a deliberate error, so an accepted value is never stored."""
        def rows(field, label, good=(), bad=(), technique=BVA, **extra):
            for ok_, values in ((True, good), (False, bad)):
                for v in values:
                    shown = f'{len(v)} karakter' if isinstance(v, str) and len(v) > 40 else (repr(v) if v in ('', []) else v)
                    def run(v=v, ok_=ok_):
                        c = form(adm, path, comp, *opening); c.call(save, **{**base, **extra, field: v}); return (form_accepts if ok_ else form_rejects)(c, field)
                    out.append((technique, f'{label}: {shown}', 'Diterima' if ok_ else 'Ditolak', run))
        return rows

    f = add('/admin/sales?tab=packages', 'sales-manager', ['newPackage'], 'savePackage', {'name': '', 'price': '50000', 'courseTypes': ['android']})
    f('price', 'Harga paket', good=['1000', '999999999'], bad=['999', '1000000000', 'abc', ''])
    f('originalPrice', 'Harga coret (harga Rp50.000)', good=['50001'], bad=['50000', '49999'])
    f('courseTypes', 'Kelas dalam paket', bad=[[]], technique=EP)
    f('accessDays', 'Lama akses paket (hari)', good=['1', '3650'], bad=['0', '3651'], accessMode='days')
    f = add('/admin/sales?tab=rules', 'sales-manager', ['newRule'], 'saveRule', {'ruleName': '', 'audience': 'new_users', 'periodMode': 'duration', 'durationDays': '30'})
    f('benefitValue', 'Diskon aturan (%)', good=['1', '99'], bad=['0', '100'], benefit='percent')
    f('benefitValue', 'Potongan aturan (Rp)', good=['1000'], bad=['999'], benefit='amount')
    f('durationDays', 'Lama akses gratis (hari)', good=['1', '3650'], bad=['0', '3651'])
    f('endsAt', 'Akhir aturan (mulai hari ini)', good=[day(0)], bad=[day(-1)], startsAt=day(0), periodMode='fixed')
    f = add('/admin/events', 'discount-event-manager', ['openCreateModal'], 'save', {'name': '', 'discount_type': 'percentage', 'discount_value': '10', 'publish_mode': 'instant', 'end_at': day(5) + 'T10:00'})
    f('discount_value', 'Diskon event (%)', good=['1', '100'], bad=['0', '101', 'abc'])
    f = add('/admin/info', 'content-manager', ['newInfo'], 'saveInfo', {'title': 'Judul uji', 'body': 'pendek', 'category': 'Pengumuman'})
    f('title', 'Judul info', good=['Abcd', 'J' * 200], bad=['Abc', 'J' * 201])
    f('external_url', 'Tautan info', good=['https://contoh.com'], bad=['http://contoh.com', 'javascript:alert(1)'], technique=EP)
    f = add('/admin/info', 'content-manager', ['newInfo'], 'saveInfo', {'title': '', 'category': 'Pengumuman'})
    f('body', 'Isi info', good=['i' * 10], bad=['i' * 9, 'i' * 10001])
    f = add('/admin/official-store', 'official-store-manager', ['newProduct'], 'save', {'name': '', 'category': 'Merchandise', 'price': '1000', 'marketplace_url': 'https://shopee.co.id/x'})
    f('price', 'Harga toko resmi', good=['0', '999999999'], bad=['-1', '1000000000'])
    f('marketplace_url', 'Tautan toko resmi', good=['https://tokopedia.com/x'], bad=['https://contoh.com/x', ''], technique=EP)
    f = add('/admin/devices', 'device-catalog-manager', ['newBrand'], 'saveBrand', {'name': 'Merek uji', 'sort_order': '-1'})
    f('name', 'Nama merek HP', good=['AB', 'M' * 100], bad=['A', 'M' * 101])
    f = add('/admin/notifications', 'push-notification-manager', ['openCreateModal'], 'send', {'title': 'x', 'message': '', 'target_audience': 'all'})
    f('title', 'Judul siaran', good=['J' * 255], bad=['', 'J' * 256])
    f = add('/admin/notifications', 'push-notification-manager', ['openCreateModal'], 'send', {'title': '', 'message': 'x', 'target_audience': 'all'})
    f('message', 'Isi siaran', good=['i' * 1000], bad=['i' * 1001])
    f('scheduled_at', 'Jadwal siaran', bad=['2026-01-01T10:00'], sendType='scheduled')
    f('target_audience', 'Sasaran siaran', bad=['semua-orang'], technique=EP)
    f = add('/admin/users', 'user-manager', ['openCreateModal'], 'save', {'name': '', 'email': f'bb-{STAMP}-f@example.com', 'role': 'student', 'password': 'Sandi1234', 'password_confirmation': 'Sandi1234'})
    f('email', 'Email pengguna baru', good=['baru@example.com'], bad=['bukan-email', ACC['siswa-a']['email']], technique=EP)
    f('role', 'Peran pengguna', bad=['raja'], technique=EP)
    f('phone', 'Telepon pengguna', good=['+62 812-3456'], bad=['telepon', '0' * 31])
    for pw, ok_, why in (('Abcd123', False, '7 karakter'), ('Abcd1234', True, '8 karakter'), ('Abcdefgh', False, 'tanpa angka'), ('12345678', False, 'tanpa huruf')):
        def password(pw=pw, ok_=ok_):
            c = form(adm, '/admin/users', 'user-manager', 'openCreateModal'); c.call('save', name='', email=f'bb-{STAMP}-f@example.com', role='student', password=pw, password_confirmation=pw); return (form_accepts if ok_ else form_rejects)(c, 'password')
        out.append((BVA if 'karakter' in why else EP, f'Sandi pengguna baru: {why}', 'Diterima' if ok_ else 'Ditolak', password))
    f = add('/admin/quizzes', 'quiz-manager', [], 'saveQuiz', {'quizTitle': '', 'quizMaterialId': 12, 'quizGradingMode': 'auto', 'quizPlacement': 'after_material'})
    f('quizPassingScore', 'Nilai lulus kuis', good=['0', '100'], bad=['-1', '101'])
    f('quizMaxAttempts', 'Percobaan kuis', good=['0', '10'], bad=['-1', '11'])
    f('quizTimeLimit', 'Batas waktu kuis (menit)', good=['1', '240'], bad=['0', '241'])
    f = add('/admin/classes/1?tab=participants', 'class-detail', [], 'grant', {'grantEmail': 'bukan-email', 'grantReason': 'Uji batas'})
    f('grantReason', 'Alasan memberi akses', good=['abc'], bad=['', 'ab', 'a' * 501])
    f('grantUntil', 'Akses sampai tanggal', good=[day(0)], bad=[day(-1)])

    def membership(reason, ok_):
        c = form(adm, '/admin/memberships', 'membership-manager', ('openIssueModal', 28)); c.call('issueMembership', purchaseType='karangan', reason=reason); return (form_accepts if ok_ else form_rejects)(c, 'reason')
    out += [(BVA, f'Alasan menerbitkan KTA: {len(r)} karakter', 'Diterima' if ok_ else 'Ditolak', lambda r=r, ok_=ok_: membership(r, ok_)) for r, ok_ in (('a' * 4, False), ('a' * 5, True), ('a' * 2000, True), ('a' * 2001, False))]

    def emails():
        c = form(adm, '/admin/sales?tab=rules', 'sales-manager', ('manageEmails', 1)); text = (KIT / 'tidak-valid/alumni-campuran.csv').read_text(encoding='utf-8'); c.call('previewEmails', emailText=text)
        p = c.data['emailPreview'][0]; n = {k: len(p[k][0]) for k in ('matched', 'unmatched', 'invalid')}; return n['matched'] == 1 and n['unmatched'] >= 1 and n['invalid'] >= 2, str(n)

    def no_reason(path, comp, opening, action, field):
        c = form(adm, path, comp); c.call(opening, int(re.search(opening + r'\((\d+)\)', c.html).group(1))); c.call(action); return form_rejects(c, field)

    def brand_logo(name, mime, ok_):
        c = form(adm, '/admin/devices', 'device-catalog-manager', 'newBrand'); data = (KIT / name).read_bytes() if name else png(1000, 800, noise=True)
        c.upload('logo', Path(name or 'besar.png').name, data, mime)
        if getattr(c, 'upstatus', 200) != 200: return not ok_, f'unggahan ditolak HTTP {c.upstatus}'
        c.call('saveBrand', name='', sort_order='0'); return (form_accepts if ok_ else form_rejects)(c, 'logo')
    out += [(EP if ok_ else EG, f'Logo merek: {label}', 'Diterima' if ok_ else 'Ditolak', lambda n=n, m=m, ok_=ok_: brand_logo(n, m, ok_)) for n, m, ok_, label in (
        ('valid/logo-sponsor.jpg', 'image/jpeg', True, 'JPG'), ('tidak-valid/logo-berisi-skrip.svg', 'image/svg+xml', False, 'SVG berisi skrip'), ('tidak-valid/gambar-palsu.jpg', 'image/jpeg', False, 'HTML bernama .jpg'),
        ('tidak-valid/berkas-kosong.jpg', 'image/jpeg', False, 'berkas kosong'), (None, 'image/png', False, 'PNG lebih dari 2 MB'))]

    def csv(name, want):
        r = app('admin').api('POST', '/lms/imports', files=[('file', Path(name).name, (KIT / name).read_bytes(), 'text/csv')]); d = (r.json or {}).get('data') or {}
        got = 'lolos' if d.get('is_valid') else 'ditolak'; return got == want and r.status in (200, 422), f"HTTP {r.status} {got}, {d.get('ready_rows', 0)} baris siap"
    out += [(EP if w == 'lolos' else EG, f'Impor materi: {n.split("/")[1]}', 'Pratinjau ' + w, lambda n=n, w=w: csv(n, w)) for n, w in (
        ('valid/impor-materi.csv', 'lolos'), ('tidak-valid/impor-materi-salah.csv', 'ditolak'), ('tidak-valid/impor-kolom-salah.csv', 'ditolak'), ('tidak-valid/impor-kode-ganda.csv', 'ditolak'),
        ('tidak-valid/impor-hanya-header.csv', 'ditolak'), ('tidak-valid/impor-formula.csv', 'ditolak'))]

    def pdf_kit(name, ok_):
        r = app('admin').api('POST', '/lms/uploads', files=[('file', Path(name).name, (KIT / name).read_bytes(), 'application/pdf')], fields=[('purpose', 'course_material')])
        return (r.status in (200, 201, 202)) is ok_, f'HTTP {r.status} ' + ','.join(fields(r))
    out += [(EP if ok_ else EG, f'Unggah PDF materi: {n.split("/")[1]}', 'Diterima untuk dipindai' if ok_ else 'Ditolak', lambda n=n, ok_=ok_: pdf_kit(n, ok_)) for n, ok_ in (
        ('valid/materi-reballing.pdf', True), ('tidak-valid/pdf-palsu.pdf', False), ('tidak-valid/berkas-kosong.jpg', False))]

    def event_end(end):
        # Start first, then end, as a person does: changing the start moves an earlier end by itself.
        c = form(adm, '/admin/events', 'discount-event-manager', 'openCreateModal'); c.set(publish_mode='scheduled'); c.set(start_at=day(3) + 'T10:00'); c.call('save', name='BB tanggal terbalik', discount_value='10', end_at=end); return form_rejects(c, 'end_at')
    out += [(BVA, f'Akhir event {label}', 'Ditolak', lambda e=e: event_end(e)) for label, e in (('sehari sebelum mulai', day(2) + 'T10:00'), ('sama dengan mulai', day(3) + 'T10:00'))]

    def access_cycle():
        s = student(pool, 'akses'); has = lambda: s.api('GET', '/entitlements/access').json['data']['access']['android']['has_access']; seen = [has()]
        tab = lambda: Page(adm, '/admin/classes/1?tab=participants').comp('class-detail')
        c = tab(); c.call('grant', grantEmail=s.email, grantUntil=day(0), grantReason='Uji black box'); seen.append(has())
        c = tab(); html_ = c.html; i = html_.find(s.email); m = re.search(r'editAccess\((\d+)\)', html_[i:] if i >= 0 else html_); c.call('editAccess', int(m.group(1))); c.call('revoke', editReason=''); refused = bool(c.errors); seen.append(has())
        c.call('revoke', editReason='Uji black box selesai'); seen.append(has()); return seen == [False, True, True, False] and refused, f'terkunci, terbuka, tetap terbuka tanpa alasan, terkunci: {seen}'

    out += [
        (EP, 'Daftar alumni campuran dari paket uji', 'Dipisah: cocok, belum terdaftar, tidak sah', emails),
        (EP, 'Menolak konter tanpa alasan', 'Ditolak', lambda: no_reason('/admin/alumni-shops', 'alumni-shop', 'startReject', 'reject', 'reason')),
        (EP, 'Mencabut sertifikat tanpa alasan', 'Ditolak', lambda: no_reason('/admin/certificates', 'certificate-manager', 'openRevokeModal', 'revokeCertificate', 'revokeReason')),
        (ST, 'Akses kelas: belum punya, diberi, dicabut tanpa alasan, dicabut', 'Terkunci, terbuka, tetap terbuka, terkunci', access_cycle),
    ]
    return out
