"""Black-box client: talks to a running server only over HTTP, like a browser (Livewire forms) or the app (API)."""
import html, http.client, json, os, re, struct, sys, threading, time, urllib.parse, uuid, zlib
sys.stdout.reconfigure(encoding='utf-8')
BASE=os.environ.get('BB_BASE','http://157.173.97.6:8088').rstrip('/')
ACC=json.loads(os.environ.get('UAT_ACCT','{}'))   # key -> {email,password}, set by run.ps1, never written to disk
def multipart(fields,files):
    b='----uat'+uuid.uuid4().hex; out=b''
    for k,v in fields: out+=f'--{b}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode()
    for k,n,data,m in files: out+=f'--{b}\r\nContent-Disposition: form-data; name="{k}"; filename="{n}"\r\nContent-Type: {m}\r\n\r\n'.encode()+data+b'\r\n'
    return out+f'--{b}--\r\n'.encode(), 'multipart/form-data; boundary='+b
class R:
    def __init__(s,st,h,b): s.status=st;s.headers=h;s.raw=b
    @property
    def text(s): return s.raw.decode('utf-8','replace')
    @property
    def json(s):
        try: return json.loads(s.raw)
        except Exception: return None
    @property
    def loc(s): return (s.headers.get('Location') or '').replace(BASE,'')
_local=threading.local()
def _conn():
    """One open connection per thread: a new one for every request would more than double the run time."""
    if not getattr(_local,'c',None): u=urllib.parse.urlsplit(BASE); _local.c=(http.client.HTTPSConnection if u.scheme=='https' else http.client.HTTPConnection)(u.netloc,timeout=90)
    return _local.c
class Sess:
    def __init__(s): s.jar={}; s.token=None
    def req(s,m,path,data=None,headers=None,form=None,js=None,files=None,fields=None):
        h={'User-Agent':'vbat-blackbox','Accept':'text/html'}; h.update(headers or {})
        if js is not None: data=json.dumps(js).encode(); h['Content-Type']='application/json'
        elif files is not None: data,h['Content-Type']=multipart(fields or [],files)
        elif form is not None: data=urllib.parse.urlencode(form).encode(); h['Content-Type']='application/x-www-form-urlencoded'
        if s.jar: h['Cookie']='; '.join(f'{k}={v}' for k,v in s.jar.items())
        for n in range(5):
            try: _conn().request(m,path.replace(BASE,'') or '/',body=data,headers=h); r=_conn().getresponse(); body=r.read(); break
            except (OSError,http.client.HTTPException) as e:
                _local.c=None  # the server closed an idle connection; a write that got an answer is never repeated
                if n==4 or isinstance(e,http.client.IncompleteRead): raise
                time.sleep(n)
        for c in r.headers.get_all('Set-Cookie') or []: k,v=c.split(';')[0].split('=',1); s.jar[k]=v
        return R(r.status,r.headers,body)
    def get(s,p,**k): return s.req('GET',p,**k)
    def follow(s,p,n=5):
        r=s.get(p); chain=[(p,r.status)]
        while r.status in(301,302,303) and n: p=r.loc; r=s.get(p); chain.append((p,r.status)); n-=1
        r.chain=chain; return r
    def csrf(s,path='/login'):
        r=s.follow(path); m=re.search(r'name="_token" value="([^"]+)"',r.text) or re.search(r'data-csrf="([^"]+)"',r.text) or re.search(r'csrf-token" content="([^"]+)"',r.text); return m and m.group(1)
    def login(s,key=None,email=None,password=None):
        if key: email,password=ACC[key]['email'],ACC[key]['password']
        t=s.csrf('/login'); return s.req('POST','/login',form={'_token':t,'email':email,'password':password})
    # API
    def api(s,m,path,js=None,files=None,fields=None,token=None):
        h={'Accept':'application/json'}; t=token or s.token
        if t: h['Authorization']='Bearer '+t
        return s.req(m,path if path.startswith('http') else '/api/v1'+path,headers=h,js=js,files=files,fields=fields)
    def apilogin(s,key):
        r=s.api('POST','/auth/login',{'email':ACC[key]['email'],'password':ACC[key]['password']})
        if r.status==429: time.sleep(int(r.headers.get('Retry-After') or 60)+1); return s.apilogin(key)
        s.token=r.json['data']['token'] if r.status==200 else None; s.user=r.json.get('data',{}).get('user') if r.json else None; return r
class Comp:
    def __init__(s,page,snap): s.page=page; s.snap=snap; s.effects={}; s.html=''
    @property
    def d(s): return json.loads(s.snap)
    @property
    def name(s): return s.d['memo']['name']
    @property
    def data(s): return s.d['data']
    @property
    def errors(s): return s.d['memo'].get('errors') or {}
    def val(s,k):
        v=s.data.get(k)
        return v[0] if isinstance(v,list) and len(v)==2 and isinstance(v[1],dict) and 's' in v[1] else v
    def call(s,method=None,*params,**up):
        s.status=None
        calls=[{'method':method,'params':list(params),'metadata':{}}] if method else []
        r=s.page.s.req('POST',s.page.upd,js={'_token':s.page.csrf,'components':[{'snapshot':s.snap,'updates':up,'calls':calls}]},headers={'X-Livewire':'1','X-CSRF-TOKEN':s.page.csrf,'Accept':'application/json','Referer':BASE+s.page.path})
        s.status=r.status; s.last=r
        if r.status!=200: s.effects={}; return s
        c=r.json['components'][0]; s.snap=c['snapshot']; s.effects=c['effects']; s.html=s.effects.get('html') or s.html
        for e in s.effects.get('dispatches',[]): s.page.events.append(e)
        return s
    def set(s,**up): return s.call(None,**up)
    def upload(s,prop,name,data,mime):
        s.call('_startUpload',prop,[{'name':name,'size':len(data),'type':mime}],False)
        u=[e for e in s.effects.get('dispatches',[]) if e['name']=='upload:generatedSignedUrl'][0]['params']['url']
        r=s.page.s.req('POST',u,files=[('files[]',name,data,mime)],headers={'X-CSRF-TOKEN':s.page.csrf,'Accept':'application/json'})
        s.upstatus=r.status
        if r.status!=200: s.upbody=r.text[:300]; return s
        return s.call('_finishUpload',prop,r.json['paths'],False)
    def text(s): return totext(s.html)
def totext(h):
    h=re.sub(r'(?s)<(script|style|svg)[^>]*>.*?</\1>',' ',h); h=re.sub(r'<!--.*?-->',' ',h,flags=re.S); h=re.sub(r'<[^>]+>',' ',h); return re.sub(r'\s+',' ',html.unescape(h)).strip()
class Page:
    def __init__(s,sess,path):
        s.s=sess; s.path=path; r=sess.get(path); s.r=r; s.status=r.status; s.html=r.text; s.events=[]
        s.csrf=(re.search(r'data-csrf="([^"]+)"',s.html) or [None,None])[1]; u=re.search(r'data-update-uri="([^"]+)"',s.html); s.upd=u and u.group(1)
        s.comps=[Comp(s,html.unescape(x)) for x in re.findall(r'wire:snapshot="([^"]*)"',s.html)]
        for c in s.comps: c.html=s.html
    def comp(s,frag):
        for c in s.comps:
            if frag in c.name: return c
        raise Exception(f'{s.path} {s.status} no comp {frag}: {[c.name for c in s.comps]}')
    def text(s): return totext(s.html)
def png(w=600,h=400,rgb=(30,90,200),noise=False):
    row=b''.join
    raw=b''.join(b'\0'+(os.urandom(w*3) if noise else bytes(rgb)*w) for _ in range(h))
    def ch(t,d): return struct.pack('>I',len(d))+t+d+struct.pack('>I',zlib.crc32(t+d))
    return b'\x89PNG\r\n\x1a\n'+ch(b'IHDR',struct.pack('>IIBBBBB',w,h,8,2,0,0,0))+ch(b'IDAT',zlib.compress(raw))+ch(b'IEND',b'')
def pdf(title,pages=2):
    objs=['<< /Type /Catalog /Pages 2 0 R >>','<< /Type /Pages /Kids [%s] /Count %d >>'%(' '.join(f'{4+2*i} 0 R' for i in range(pages)),pages),'<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>']
    for i in range(pages):
        st=f'BT /F1 20 Tf 60 700 Td ({title} - halaman {i+1}) Tj ET'
        objs+= [f'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents {5+2*i} 0 R /Resources << /Font << /F1 3 0 R >> >> >>',f'<< /Length {len(st)} >>\nstream\n{st}\nendstream']
    out=b'%PDF-1.4\n'; off=[]
    for i,o in enumerate(objs): off.append(len(out)); out+=f'{i+1} 0 obj\n{o}\nendobj\n'.encode()
    x=len(out); out+=f'xref\n0 {len(objs)+1}\n0000000000 65535 f \n'.encode()+b''.join(f'{o:010d} 00000 n \n'.encode() for o in off)
    return out+f'trailer\n<< /Size {len(objs)+1} /Root 1 0 R >>\nstartxref\n{x}\n%%EOF'.encode()
SD=os.environ.get('BB_SESSIONS') or os.path.join(os.path.expanduser('~'),'.vbat-blackbox'); os.makedirs(SD,exist_ok=True)
def web(key):
    """cached web session of an account"""
    f=os.path.join(SD,key+'.web'); s=Sess()
    with _lock:
        if key in _ready: s.jar=dict(_ready[key]); return s
        if os.path.exists(f):
            s.jar=json.load(open(f))
            if s.get('/student-app').status==200: _ready[key]=s.jar; return s
            s=Sess()
        r=s.login(key); assert r.status==302 and r.loc!='/login',(key,r.status,r.loc)
        json.dump(s.jar,open(f,'w')); _ready[key]=s.jar; return s
_lock=threading.RLock(); _ready={}; _tokens={}
def app(key):
    """cached API session of an account"""
    f=os.path.join(SD,key+'.api'); s=Sess()
    if key in _tokens: s.token,s.user=_tokens[key]; return s
    if os.path.exists(f):
        s.token=open(f).read(); r=s.api('GET','/auth/me')
        if r.status==200: s.user=r.json.get('data',{}); _tokens[key]=(s.token,s.user); return s
    r=s.apilogin(key); assert r.status==200,(key,r.status,r.text[:200]); open(f,'w').write(s.token); _tokens[key]=(s.token,s.user); return s
