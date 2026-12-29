import json,re,html
AL=json.load(open('/tmp/n/ham2/hepsi.json'))
OZ=json.load(open('/tmp/n/veri/ozet.json'))
C='https://www.kralsoftware.com/newbyangn'
MED={}
for i,m in OZ['media'].items():
    MED[m['url']]=int(i)
    b=m['url'].rsplit('/',1)[0]
    for k,s in (m['sizes'] or {}).items(): MED[b+'/'+s[0]]=int(i)
_c={}
def el(pid):
    pid=str(pid)
    if pid in _c: return _c[pid]
    d=AL[pid]['meta']['_elementor_data']; d=json.loads(d) if isinstance(d,str) else d
    r={}
    def w(es,ust):
        for e in es:
            r[e['id']]=e; e['_ust']=ust; w(e.get('elements') or [],e['id'])
    w(d,None); _c[pid]=r; return r
def st(pid,eid): 
    e=el(pid).get(eid)
    return None if e is None else (e.get('settings') or {})
def duz(t):
    t=(t or '').replace('\r','')
    t=re.sub(r'^\s*<p[^>]*>(.*?)</p>\s*$',r'\1',t,flags=re.S) if t.count('<p')==1 else t
    t=t.replace(C,'').replace('&nbsp;',' ').replace('\xa0',' ')
    return re.sub(r'[ \t]+',' ',t).strip()
def yazi(pid,eid):
    s=st(pid,eid)
    if s is None: return '??'+eid
    for k in ('title','editor','text'):
        if k in s and isinstance(s[k],str): return duz(s[k])
    return ''
def bag(pid,eid):
    s=st(pid,eid) or {}
    l=s.get('link') or {}
    u=l.get('url') if isinstance(l,dict) else ''
    return (u or '').replace(C,'')
def gor(pid,eid):
    s=st(pid,eid) or {}
    for k in ('image','background_image'):
        v=s.get(k)
        if isinstance(v,dict) and (v.get('id') or v.get('url')):
            u=v.get('url') or ''
            return int(v['id']) if v.get('id') else MED.get(u, u)
    return None
def sayi(pid,eid):
    s=st(pid,eid) or {}
    return dict(on=s.get('prefix') or '',n=s.get('ending_number'),birim=(s.get('suffix') or ''),bin=s.get('thousand_separator_char'),ayir=s.get('thousand_separator'))
