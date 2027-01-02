from common import *

pool = []
FREE, ANDROID, IPHONE = 7, 1, 2
U = lambda: str(uuid.uuid4())


def cleanup():
    drop(pool)


def cases():
    low, high, al, other = student(pool, 'gagal'), student(pool, 'lulus'), app('alumni-c'), app('siswa-a')
    acts = lambda s, cid: [x for m in s.api('GET', f'/lms/courses/{cid}').json['data']['modules'] for x in m['activities']]
    free = acts(low, FREE); texts = [x['id'] for x in free if x.get('material_type') == 'text_content']; quiz = next(x['id'] for x in free if x['kind'] == 'quiz')
    short = next(x['id'] for x in free if x['title'].startswith('Video 1 Menit')); pdf_id = next(x['id'] for x in acts(al, IPHONE) if x.get('material_type') == 'pdf_document')
    st = {}

    def complete(s, mid, step, h=None):
        h = h or s.api('GET', f'/lms/materials/{mid}/content').json['data']['source_hash']
        return s.api('POST', f'/lms/materials/{mid}/complete', {'step': step, 'source_hash': h})

    def finish(s):
        for m in texts:
            complete(s, m, 'reached_end'); r = complete(s, m, 'confirm')
        return http(r, 200)

    def start(s, rid=None):
        r = s.api('POST', f'/lms/quizzes/{quiz}/attempts', {'request_id': rid or U()}); d = (r.json or {}).get('data') or {}; return r, d.get('attempt', d)

    def same_attempt():
        rid = U(); a, b = start(low, rid)[1], start(low, rid)[1]; st['a'] = b; return a['id'] == b['id'], 'percobaan sama' if a['id'] == b['id'] else 'dobel'

    def second_attempt():
        r, d = start(low); return r.status in (403, 409, 422) or d.get('id') == st['a']['id'], f'HTTP {r.status} ' + ('percobaan sama' if d.get('id') == st['a']['id'] else str(err(r)))

    def save(s, a, answers, **k):
        return s.api('POST', f"/lms/attempts/{a['id']}/answers", {'request_id': U(), 'expected_version': a['version'], 'answers': answers, **k})

    questions = lambda a: a.get('questions') or a['snapshot']['questions']

    def answer(s, right):
        a = start(s)[1]; key = {'Huruf C': 'Kapasitor', 'pengatur daya': 'IC daya'}; out = []
        for q in questions(a):
            text = q.get('question_text') or q.get('text'); label = next((v for k, v in key.items() if k in text), None)
            v = (next(o['value'] for o in q['options'] if (o['label'] == label) is right) if q['question_type'] == 'mcq' else ('resistor' if right else 'bukan'))
            out.append({'question_id': q['id'], 'value': v})
        d = save(s, a, out).json['data']; a = d.get('attempt', d)
        r = s.api('POST', f"/lms/attempts/{a['id']}/submit", {'request_id': U(), 'expected_version': a['version']}); d = r.json['data']; return r, d.get('attempt', d)

    def no_answer_key():
        t = json.dumps(st['a']); bad = [k for k in ('correct_answer', 'answer_aliases') if k in t]; return not bad, f'kunci jawaban bocor: {bad or "tidak"}'

    def fail_quiz():
        r, a = answer(low, False); st['done'] = a; return r.status == 200 and a['score'] == 0, f"HTTP {r.status}, nilai {a['score']}"

    def resubmit():
        a = st['done']; r = low.api('POST', f"/lms/attempts/{a['id']}/submit", {'request_id': U(), 'expected_version': a['version']})
        return r.status in (409, 422) or (r.status == 200 and low.api('GET', f"/lms/attempts/{a['id']}").json['data'].get('attempt', low.api('GET', f"/lms/attempts/{a['id']}").json['data'])['score'] == 0), f'HTTP {r.status}, nilai tetap'

    def limit():
        codes = []
        for _ in range(6):
            r, a = start(low)
            if r.status != 200:
                codes.append(r.status); break
            answer(low, False); codes.append(200)
        return codes == [200] * 4 + [codes[-1]] and codes[-1] in (403, 409, 422), f'percobaan 2 sampai 5 diterima, ke-6 HTTP {codes[-1]}' if len(codes) == 5 else str(codes)

    cert = lambda s: s.api('POST', f'/lms/courses/{FREE}/certificate')

    def pass_class():
        finish(high); r, a = answer(high, True); p = high.api('GET', f'/lms/courses/{FREE}').json['data']['course']['progress']['percent']; return a['score'] == 100 and p == 100, f"nilai {a['score']}, progres {p}%"

    def one_cert():
        a, b = cert(high).json['data'], cert(high).json['data']; st['cert'] = a; return a['number'] == b['number'], 'nomor sama'

    def private_cert():
        u = st['cert']['verification_url'].replace(BASE, ''); a = Sess().get(u).text; high.api('POST', f"/lms/credentials/{st['cert']['id']}/visibility", {'is_public': True}); b = Sess().get(u).text
        return 'BB lulus' not in a and 'BB lulus' in b, 'nama tersembunyi, lalu tampil setelah dipublikasikan'

    def play(events):
        r = low.api('POST', f'/lms/materials/{short}/playback', {'request_id': U()}); sid = r.json['data']['session_id']; out = None
        for n, (pos, state) in enumerate(events, 1):
            out = low.api('POST', f'/lms/playback/{sid}/events', {'event_id': U(), 'sequence': n, 'position_seconds': pos, 'state': state})
        return out

    def skip_video():
        play([(0, 'playing'), (59, 'playing'), (60, 'ended')]); x = next(x for x in acts(low, FREE) if x['id'] == short); return not x['progress'].get('completed'), f"selesai {x['progress'].get('completed')}, {x['progress'].get('percent')}%"

    def open_pdf():
        """The iPhone PDF opens after the first text and its quiz; done once for this alumni account."""
        first = next(x for x in acts(al, IPHONE) if x.get('material_type') == 'text_content')
        complete(al, first['id'], 'reached_end'); complete(al, first['id'], 'confirm')
        q = next(x for x in acts(al, IPHONE) if x['kind'] == 'quiz'); info = al.api('GET', f"/lms/quizzes/{q['id']}").json['data']
        if info.get('passed'):
            return
        a = al.api('POST', f"/lms/quizzes/{q['id']}/attempts", {'request_id': U()}).json['data']; a = a.get('attempt', a)
        right = [{'question_id': x['id'], 'value': next(o['value'] for o in x['options'] if o['label'] in ('Pentalobe P2', 'Konektor baterai'))} for x in questions(a)]
        d = save(al, a, right).json['data']; a = d.get('attempt', d); al.api('POST', f"/lms/attempts/{a['id']}/submit", {'request_id': U(), 'expected_version': a['version']})

    def reading(pages, confirm):
        d = al.api('POST', f'/lms/materials/{pdf_id}/reading', {'request_id': U()}).json['data']; sid = d.get('session_id') or d.get('id')
        return al.api('POST', f'/lms/reading/{sid}/events', {'event_id': U(), 'sequence': 1, 'page': pages, 'confirm_read': confirm})

    up = lambda name, data, mime: other.api('POST', '/lms/uploads', files=[('file', name, data, mime)], fields=[('purpose', 'assignment_submission')])
    lic = lambda s, mid, dev: s.api('POST', f'/lms/materials/{mid}/offline-license', {'request_id': U(), 'device_id': dev, 'device_name': dev, 'platform': 'android'})

    def devices():
        r = [lic(al, pdf_id, f'bb-{STAMP}-{n}') for n in range(1, 4)]; codes = [x.status for x in r]; lid = r[0].json['data']['license_id']
        get = lambda dev: al.req('GET', f'/api/v1/lms/offline/licenses/{lid}/file', headers={'Authorization': 'Bearer ' + al.token, 'Accept': 'application/json', 'X-LMS-Device-Id': dev}).status
        st['offline'] = (get(f'bb-{STAMP}-1'), get('hp-lain')); al.api('POST', f'/lms/offline/devices/bb-{STAMP}-1/revoke'); st['revoked'] = get(f'bb-{STAMP}-1'); al.api('POST', f'/lms/offline/devices/bb-{STAMP}-2/revoke')
        return codes == [201, 201, 409], f'HTTP {codes}'

    def late_change():
        a = st['done']; q = questions(a)[0]; save(low, a, [{'question_id': q['id'], 'value': next(o['value'] for o in q['options'] if o['value'] != a['answers'].get(str(q['id'])))}])
        d = low.api('GET', f"/lms/attempts/{a['id']}").json['data']; d = d.get('attempt', d); return d['answers'] == a['answers'] and d['score'] == a['score'], 'jawaban dan nilai tetap' if d['answers'] == a['answers'] else 'JAWABAN BERUBAH'

    open_pdf()
    link = lambda s, to: s.api('POST', '/lms/notifications/resolve-deep-link', {'deep_link': to})
    asg = next(x['id'] for x in acts(al, ANDROID) if x['kind'] == 'assignment')
    return [
        (DT, 'Membuka kuis sebelum materi wajib selesai', '403', lambda: http(low.api('GET', f'/lms/quizzes/{quiz}'), 403)),
        (DT, 'Klaim sertifikat sebelum kelas selesai', 'Ditolak', lambda: http(cert(low), 403, 409, 422)),
        (ST, 'Tandai selesai tanpa membaca sampai akhir', '422', lambda: http(complete(low, texts[0], 'confirm'), 422)),
        (EG, 'Tandai selesai memakai sidik isi yang salah', '409 atau 422', lambda: http(complete(low, texts[0], 'reached_end', '0' * 64), 409, 422)),
        (ST, 'Baca sampai akhir lalu tandai selesai', '200', lambda: finish(low)),
        (ST, 'Tandai selesai sekali lagi', '200 tanpa efek ganda', lambda: http(complete(low, texts[0], 'confirm'), 200)),
        (EG, 'Lompat ke akhir video 60 detik', 'Tidak dihitung selesai', skip_video),
        (BVA, 'Posisi video 86.401 detik', '422', lambda: http(play([(86401, 'playing')]), 422)),
        (ST, 'Mulai kuis dua kali karena tombol tertekan dua kali', 'Satu percobaan', same_attempt),
        (ST, 'Mulai percobaan baru saat masih ada yang berjalan', 'Tidak menambah percobaan', second_attempt),
        (EG, 'Kunci jawaban di data kuis', 'Tidak dikirim', no_answer_key),
        (EG, 'Simpan jawaban dengan versi lama', '409', lambda: http(save(low, {**st['a'], 'version': 99}, []), 409, 422)),
        (EG, 'Jawab soal milik kuis lain', '422', lambda: http(save(low, st['a'], [{'question_id': 1, 'value': 'x'}]), 422)),
        (BVA, 'Jawaban 5.001 karakter', '422', lambda: http(save(low, st['a'], [{'question_id': questions(st['a'])[0]['id'], 'value': 'a' * 5001}]), 422)),
        (EG, 'Mengirim nilai sendiri', '422', lambda: http(save(low, st['a'], [], score=100), 422)),
        (EP, 'Kirim kuis dengan semua jawaban salah', 'Nilai 0', fail_quiz),
        (ST, 'Kirim ulang kuis yang sudah dikirim', 'Nilai tidak berubah', resubmit),
        (ST, 'Ubah jawaban setelah dikirim', 'Jawaban dan nilai tidak berubah', late_change),
        (DT, 'Klaim sertifikat setelah kuis gagal', 'Ditolak', lambda: http(cert(low), 403, 409, 422)),
        (BVA, 'Percobaan kuis ke-5 dan ke-6 (maksimum 5)', 'Ke-5 boleh, ke-6 ditolak', limit),
        (EP, 'Semua jawaban benar', 'Nilai 100, kelas 100%', pass_class),
        (ST, 'Klaim sertifikat dua kali', 'Satu nomor sertifikat', one_cert),
        (ST, 'Sertifikat privat lalu publik', 'Nama hanya tampil setelah publik', private_cert),
        (EG, 'Tandai PDF selesai langsung dari halaman terakhir', '422', lambda: http(reading(3, True), 422)),
        (BVA, 'PDF halaman 0', '422', lambda: http(reading(0, False), 422)),
        (BVA, 'PDF halaman 1.001', '422', lambda: http(reading(1001, False), 422)),
        (EP, 'Unggah bukti tugas PNG', 'Diterima untuk dipindai (202)', lambda: http(up('a.png', png(100, 100), 'image/png'), 200, 201, 202)),
        (EP, 'Unggah bukti tugas berupa program', '422', lambda: http(up('a.exe', b'MZ' + b'0' * 99, 'application/octet-stream'), 422)),
        (EG, 'Unggah HTML bernama .pdf', '422', lambda: http(up('a.pdf', b'<html>x</html>', 'application/pdf'), 422)),
        (BVA, 'Unggah berkas 0 byte', '422', lambda: http(up('a.png', b'', 'image/png'), 422)),
        (DT, 'Kirim tugas kelas yang tidak dimiliki', '403', lambda: http(other.api('POST', f'/lms/assignments/{asg}/submit', {'request_id': U(), 'text_body': 'x'}), 403)),
        (DT, 'Simpan offline PDF kelas yang tidak dimiliki', '403', lambda: http(lic(other, pdf_id, 'hp-x'), 403)),
        (EP, 'Simpan offline materi teks', '422', lambda: http(lic(al, texts[0], 'hp-x'), 403, 422)),
        (BVA, 'Simpan offline di 3 HP (maksimum 2)', 'Dua diterima, ketiga 409', devices),
        (DT, 'Unduh PDF offline dari HP terdaftar dan HP lain', '200 dan 403', lambda: (st['offline'] == (200, 403), f"HTTP {st['offline']}")),
        (ST, 'Unduh setelah perangkat dicabut', 'Ditolak', lambda: (st['revoked'] in (403, 404, 409, 410), f"HTTP {st['revoked']}")),
        (DT, 'Tautan notifikasi ke tugas yang tidak dimiliki', '403', lambda: http(link(other, f'/assignment?id={asg}&courseId={ANDROID}'), 403)),
        (EG, 'Tautan notifikasi ke situs luar', 'Ditolak', lambda: http(link(other, 'https://evil.example/x'), 403, 404, 422)),
    ]
