"""Black-box test runner. Every case is a claim about the outside behaviour of the server, with the technique that produced it.

Modules run at the same time, the cases of one module in order. Writes results.json and docs/testing/black-box.md (full run only).
"""
import importlib, sys, traceback
from concurrent.futures import ThreadPoolExecutor
from datetime import datetime, timedelta, timezone
from pathlib import Path

from client import *

HERE = Path(__file__).parent
MODULES = {  # file -> heading of the report
    'auth': 'Akun dan masuk', 'profile': 'Profil dan unggahan', 'catalog': 'Katalog, pencarian, dan belanja',
    'payment': 'Pembayaran', 'access': 'Hak akses', 'learning': 'Belajar, kuis, dan sertifikat', 'forms': 'Form panel admin',
    'sponsor': 'Portal sponsor', 'security': 'Keamanan', 'lockout': 'Pembatas percobaan',
}


def run(name):
    mod = importlib.import_module('cases_' + name)
    out = []
    try:
        def one(item):
            n, (technique, title, expected, fn) = item
            try:
                ok_, actual = fn()
            except Exception as e:  # a broken case is a failure of that case only
                ok_, actual = False, f'{type(e).__name__}: {e} @{traceback.extract_tb(e.__traceback__)[-1].lineno}'
            return dict(id=f'BB-{name.upper()[:4]}-{n:02d}', technique=technique, title=title, expected=expected, actual=str(actual)[:160], passed=bool(ok_))
        with ThreadPoolExecutor(getattr(mod, 'PARALLEL', 1)) as ex:  # 1 keeps the order that stateful modules need
            for c in ex.map(one, enumerate(mod.cases(), 1)):
                out.append(c)
                if not c['passed']:
                    print(f"GAGAL {c['id']} [{c['technique']}] {c['title']} | harap: {c['expected']} | nyata: {c['actual']}", flush=True)
    finally:
        if hasattr(mod, 'cleanup'):
            mod.cleanup()
    return out


def report(results):
    now = datetime.now(timezone(timedelta(hours=7)))
    total = sum(map(len, results.values())); passed = sum(c['passed'] for r in results.values() for c in r)
    cell = lambda s: str(s).replace('|', '\\|').replace('\n', ' ')
    md = ['# Kasus uji black box', '', 'Dibuat otomatis oleh `tests/blackbox/run.py`; jangan disunting. Server diuji dari luar lewat HTTP, tanpa melihat kode atau database.', '',
          f'Terakhir dijalankan {now:%d-%m-%Y %H.%M} WIB di `{BASE}`: **{passed} dari {total} lulus**.', '',
          '| Bagian | Kasus | Lulus |', '|---|---|---|']
    md += [f'| {MODULES[m]} | {len(r)} | {sum(c["passed"] for c in r)} |' for m, r in results.items()]
    for m, r in results.items():
        md += ['', f'## {MODULES[m]}', '', '| ID | Teknik | Kasus | Hasil yang diharapkan | Hasil nyata | Status |', '|---|---|---|---|---|---|']
        md += [f"| {c['id']} | {c['technique']} | {cell(c['title'])} | {cell(c['expected'])} | {cell(c['actual'])} | {'LULUS' if c['passed'] else '**GAGAL**'} |" for c in r]
    (HERE.parents[1] / 'docs/testing/black-box.md').write_text('\n'.join(md) + '\n', encoding='utf-8', newline='\n')


if __name__ == '__main__':
    want = sys.argv[1:] or list(MODULES)
    for key in ('admin', 'instruktur', 'sponsor-a', 'sponsor-b'):
        web(key)
    for key in ('admin', 'instruktur', 'sponsor-a', 'sponsor-b', 'siswa-a', 'pembeli-qris', 'pembeli-pending', 'alumni-c'):
        app(key)
    t0 = time.time()
    first = [m for m in want if m != 'lockout']
    with ThreadPoolExecutor(4) as ex:  # the server is shared, so stay well below its capacity
        results = dict(zip(first, ex.map(run, first)))
    if 'lockout' in want:  # last: it uses up the login attempts of this address
        results['lockout'] = run('lockout')
    for m, r in results.items():
        print(f"{MODULES[m]}: {sum(c['passed'] for c in r)}/{len(r)}")
    print(f'selesai {time.time() - t0:.0f} dtk')
    if not sys.argv[1:]:
        report(results)
    sys.exit(0 if all(c['passed'] for r in results.values() for c in r) else 1)
