"""Short helpers shared by the case files."""
from client import *

EP, BVA, DT, ST, EG = 'Kelas ekuivalen', 'Batas nilai', 'Tabel keputusan', 'Transisi status', 'Tebak kesalahan'
STAMP = str(int(time.time()))


def err(r):
    j = r.json or {}
    return (j.get('error') or {}).get('code') if isinstance(j.get('error'), dict) else None


def fields(r):
    return sorted((r.json or {}).get('errors') or {})


def http(r, *codes):
    extra = err(r) or ','.join(fields(r)) or ((r.json or {}).get('message') if isinstance(r.json, dict) else '') or ''
    return r.status in codes, f'HTTP {r.status} {extra}'.strip()


def rejects(r, field):
    """422 that names the field and answers in Indonesian."""
    text = json.dumps(r.json or {}, ensure_ascii=False)
    english = re.search(r'\b(field is required|must be|has already been taken|does not match)\b', text)
    return r.status == 422 and field in fields(r) and not english, f'HTTP {r.status} {",".join(fields(r))}' + (' (pesan Inggris)' if english else '')


def student(pool, tag, password='Sandi123'):
    """A fresh student with a token, added to the pool of the module that deletes it again with drop()."""
    s = Sess(); email = f'bb-{STAMP}-{tag}@example.com'
    r = s.api('POST', '/auth/register', {'name': f'BB {tag}', 'email': email, 'password': password, 'password_confirmation': password})
    assert r.status == 201, r.text[:200]
    s.token = r.json['data']['token']; s.email, s.password, s.uid = email, password, r.json['data']['user']['id']
    pool.append(s); return s


def drop(pool):
    while pool:
        s = pool.pop(); s.api('DELETE', '/auth/account', {'current_password': s.password})


def form(sess, path, comp, *opening):
    """A Livewire form, opened by the given calls: ('openCreateModal',) or ('editBrand', 3)."""
    c = Page(sess, path).comp(comp)
    for call in opening:
        c.call(*(call if isinstance(call, tuple) else (call,)))
    return c


def form_rejects(c, field):
    return field in c.errors, f'galat: {",".join(c.errors) or "tidak ada"} (HTTP {c.status})'


def form_accepts(c, field):
    """The field itself is accepted. Another field is left wrong on purpose, so nothing is stored."""
    return c.status == 200 and field not in c.errors and bool(c.errors), f'galat hanya: {",".join(c.errors) or "tidak ada"}'


def product_of(sponsor_id):
    """Any product this sponsor shows now; the catalog on staging changes."""
    return next(p['id'] for p in Sess().api('GET', '/shop/products').json['data'] if p['sponsor']['id'] == sponsor_id)
