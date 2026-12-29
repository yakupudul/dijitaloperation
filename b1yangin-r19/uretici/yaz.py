import sys,re,html,json
sys.path.insert(0,'/tmp/n/uret')
from oku import *
HEDEF='/tmp/gitm/b1yangin-r19/tema/moximu-itfaiye-araclari/veri/'
EN='en'; TR='tr'
KAT={'riv':('/product-category/fire-trucks/rapid-intervention-vehicles/','/tr/product-category/itfaiye-araclari-tr/hizli-mudahale-araclari-tr/'),
 'urban':('/product-category/fire-trucks/urban-vehicles/','/tr/product-category/itfaiye-araclari-tr/sehir-ici-itfaiye-araclari-tr/'),
 'aerial':('/product-category/fire-trucks/aerial-ladders/','/tr/product-category/itfaiye-araclari-tr/merdivenli-itfaiye-araclari-tr/'),
 'industrial':('/product-category/fire-trucks/industrial-vehicles/','/tr/product-category/itfaiye-araclari-tr/endustriyel-itfaiye-araclari-tr/'),
 'tankers':('/product-category/fire-trucks/industrial-vehicles/tankers/','/tr/product-category/itfaiye-araclari-tr/endustriyel-itfaiye-araclari-tr/tanker-tipi-itfaiye-araclari/'),
 'components':('/product-category/components/','/tr/product-category/yanginla-mucadele-ekipmanlari-tr/')}
ESKI={'rapid-intervention-vehicles':'riv','hizli-mudahale-araclari-tr':'riv','urban-vehicles':'urban','sehir-ici-itfaiye-araclari-tr':'urban','aerial-ladders':'aerial','merdivenli-itfaiye-araclari-tr':'aerial','hidrolik-merdivenler':'aerial','industrial-vehicles':'industrial','endustriyel-itfaiye-araclari-tr':'industrial','hazmat-response-vehicle':'industrial','tankers':'tankers','tanker-tipi-itfaiye-araclari':'tankers','tanker-type-firefighting-vehicle':'tankers','su-tankeri-tipi-itfaiye-araci':'tankers','components':'components','yanginla-mucadele-ekipmanlari-tr':'components','stratus-pb':'components','stratus-pb-tr':'components'}
def yol(u,d):
    u=u.replace(C,'')
    if u.startswith('/product-category/') or u.startswith('/tr/product-category/') or re.match(r'^(/tr)?/products/.+',u):
        s=u.strip('/').split('/')[-1]
        if s in ('fire-trucks','itfaiye-araclari-tr'): return '/products/' if d==EN else '/tr/products/'
        if s in ESKI: return KAT[ESKI[s]][0 if d==EN else 1]
        print('BILINMEYEN LINK',u)
    if u=='/tr/ana-sayfa/': return '/tr/'
    return u
def t(p,e):
    x=yazi(p,e)
    x=re.sub(r'\[b1_tesis_alani\]','{tesis alanı}',x); x=re.sub(r'\[b1_eposta\]','{e-posta}',x)
    x=re.sub(r'<span[^>]*>|</span>','',x)
    if '<' not in x: x=html.unescape(x)
    else: x=x.replace('&amp;','&')
    return re.sub(r'\s+',' ',x).strip()
def b(p,e,d): return yol(bag(p,e),d)
def s(p,e):
    v=sayi(p,e); n=v['n']; n=str(n) if n not in (None,'') else ''
    a=v['ayir'] if v['ayir'] is not None else ','
    if n and v['bin']!='' : n='{:,}'.format(int(float(n))).replace(',', v['bin'] or ',')
    return (v['on'] or '')+n, (v['birim'] or '').strip()
def acilis(p,ids,**x):
    ust,bas,met=ids[1:4]; r={'ust':t(p,ust),'baslik':t(p,bas),'metin':t(p,met),'gorsel':gor(p,ids[0])}; r.update(x); return r
if __name__=='__main__':
    for p in (258,431):
        for e in ('6a5fdb6','88e4388','8bc1891','8aff462','5d5483b','2a30398','885e528','5f5c7a0','d36e195','81abc23','980f626','eb84773','f739d6a'): print(p,e,s(p,e), sayi(p,e))
