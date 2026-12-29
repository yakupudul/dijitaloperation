import sys; sys.path.insert(0,'/tmp/n/uret')
from yaz import *
import os
H={EN:258,TR:431}
def sayfa(d):
    i=0 if d==EN else 1
    V={}
    p=H[d]
    fam=[('5d294ee','b6ebe7d','85bef5e','6a5fdb6','08552c1','b49a61c','bae529f'),('e16e611','246ee2f','9bb5b02','88e4388','2209d6a','4331605','a696941'),('0f1d93d','ac7bc7e','a5590a0','8bc1891','a215a8a','2d5eb6c','a6679a2')]
    one=[('7776034','b4b4434','33623c5',[('8aff462','ec3c971'),('5d5483b','56bd45c'),('2a30398','3ca350d')],'586a9e1'),
         ('3cf40ba','23853b7','26967de',[('885e528','37a5cc3'),('5f5c7a0','772a51b')],'eca5fea'),
         ('1dd82fc','89b4577','18f6ede',[('d36e195','a708dfc'),('81abc23','3c8b3d5'),('980f626','95513bb')],'679632d'),
         ('a7dfada','49631d3','9076308',[('eb84773','6244268'),('f739d6a','5ea8df8'),('90ee94e','77b3f8a')],'6a97d19')]
    def gorsel(p,*es):
        for e in es:
            g=gor(p,e)
            if isinstance(g,int): return g
        return gor(p,es[0])
    ailel=[]
    for ad,ln,bg,sy,nt,mt,im in fam:
        n,bi=s(p,sy); ailel.append({'ad':t(p,ad),'link':b(p,ln,d),'gorsel':gorsel(p,im,bg),'sayi':n,'birim':bi,'not':t(p,nt),'metin':t(p,mt)})
    onel=[]
    for et,ba,im,ss,dg in one:
        r={'etiket':t(p,et),'baslik':t(p,ba),'gorsel':gorsel(p,im)}
        for k in range(3):
            if k<len(ss): r['s%d'%(k+1)],r['b%d'%(k+1)]=s(p,ss[k][0]); r['n%d'%(k+1)]=t(p,ss[k][1])
            else: r['s%d'%(k+1)]=r['b%d'%(k+1)]=r['n%d'%(k+1)]=''
        r['dugme']=t(p,dg); r['link']=b(p,dg,d); onel.append(r)
    V['ana']={'ust':t(p,'6beed99'),'baslik':t(p,'8953fcd'),'metin':t(p,'6885e66'),'d1':t(p,'660fa27'),'d1l':b(p,'660fa27',d),'d2':t(p,'b5e923d'),'d2l':b(p,'b5e923d',d),'video':695,'gorsel':gorsel(p,'a92ae3f'),
      'a_no':t(p,'b4908ef'),'a_etiket':t(p,'c73ef36'),'aileler':ailel,'a_metin':t(p,'c2ff92a'),'a_d':t(p,'56fc1c2'),'a_dl':b(p,'56fc1c2',d),
      'b_no':t(p,'56836e6'),'b_etiket':t(p,'76e5d46'),'b_baslik':t(p,'f4464a6'),'b_kaydir':t(p,'37f3790').replace('→','').strip(),'one':onel,
      'c_gorsel':gorsel(p,'7a4906e'),'c_etiket':t(p,'5aefa5e'),'c_baslik':t(p,'f6c1eac'),'c_metin':t(p,'b93712c'),'c_d':t(p,'ee7a133'),'c_dl':b(p,'ee7a133',d),
      'd_no':t(p,'765f09a'),'d_etiket':t(p,'5e14afd'),'d_baslik':t(p,'4e5aae8'),'d_metin':t(p,'65a62c8'),'d_d':t(p,'50dca50'),'d_dl':b(p,'50dca50',d),'d_tel':'1'}
    p=(172,459)[i]
    V['kurumsal']={**acilis(p,('6506d96','04a2b58','8a7b690','11f1ce6')),'kartlar':[{'baslik':t(p,'b1kr%df'%k),'metin':t(p,'b1kr%dg'%k),'gorsel':gor(p,'b1kr%dc'%k),'link':b(p,'b1kr%da'%k,d)} for k in (1,2,3,4)]}
    kur=(172,575)[i]
    V['_kurulus']={'ust':t(172 if i==0 else 575,'172d23b' if i==0 else '75c1e6b'),'baslik':t(172 if i==0 else 575,'3a0f477' if i==0 else 'f128324'),'metin':t(172 if i==0 else 575,'435835b' if i==0 else '05b1be0')}
    V['_kurulus_kurumsal']={'baslik':t(p,'3a0f477'),'metin':t(p,'435835b')}
    p=(173,458)[i]
    V['hakkimizda']={**acilis(p,('b26cac7','1594f95','1ae09d0','b6cb74e')),'a_ust':t(p,'447b1c3'),'a_baslik':t(p,'cf0291a'),'a_metin':t(p,'bdbe44f'),
      'r_ust':t(p,'abd42c1'),'r_baslik':t(p,'794241e'),'logolar':[{'gorsel':gor(p,e),'link':b(p,e,d)} for e in ('a4ab8c5','e0dcbb1','e11bd48')],
      'c_ust':t(p,'cdad771'),'c_baslik':t(p,'3530771'),'c_metin':t(p,'627b8cb')}
    p=(174,461)[i]
    V['misyon']={**acilis(p,('ba23e4d','d07581e','b1262b6','aca6605')),'a_ust':t(p,'3404b4a'),'a_baslik':t(p,'f925735'),'b_gorsel':gorsel(p,'d002186','b92a80a'),'b_ust':t(p,'4519f45'),'b_baslik':t(p,'26f771a'),'b_metin':t(p,'c6ee9f0'),
      'c_ust':t(p,'8f0ef9e'),'c_baslik':t(p,'eb3baed'),'d_gorsel':gorsel(p,'493031f','5b3285d'),'d_ust':t(p,'b06056e'),'d_baslik':t(p,'611ce67'),'d_metin':t(p,'e44548d'),'k_baslik':t(p,'0eaed72')}
    p=(610,611)[i]
    V['kariyer']={**acilis(p,('ba23e4d','d07581e','b1262b6','aca6605')),'a_ust':t(p,'infoeye'),'a_baslik':t(p,'infohd'),'a_metin':t(p,'infotx'),'f_baslik':t(p,'formhd'),'f_metin':t(p,'formtx')}
    p=(176,462)[i]
    V['iletisim']={**acilis(p,('62699a1','0291d9f','b5fb423','4841fae')),'a_ust':t(p,'0cb7262'),'a_baslik':t(p,'7a3deeb'),'a_adres':t(p,'fd666e3'),'a_tel':t(p,'e8c88e2'),'a_posta':t(p,'0a2155d'),'f_ust':t(p,'3f05dc2'),'f_baslik':t(p,'5230e3c'),
      'k_ust':t(p,'e7550eb'),'k_baslik':t(p,'2773617'),'k_metin':t(p,'bc9d65c')}
    p=(177,463)[i]
    import json as J
    bel=[]
    for e in J.loads(AL[str(p)]['meta']['_elementor_data']) if isinstance(AL[str(p)]['meta']['_elementor_data'],str) else AL[str(p)]['meta']['_elementor_data']:
        if e['id']!='bb6f76e': continue
        for c in e['elements'][0]['elements']:
            bas=[x for x in c['elements'] if x.get('widgetType')=='heading'][0]
            u=(c['settings'].get('link') or {}).get('url','')
            bel.append({'ad':html.unescape(bas['settings']['title']),'dosya':MED.get(u) or MED.get(u.replace('http:','https:')) or u})
    V['kvkk']={**acilis(p,('e52ee54','42324c1','4b4a5d7','a05df4e')),'belgeler':bel}
    p=(210,577)[i]
    V['haberler']=acilis(p,('bd4f9ab','d2b8b62','3408e41','81cde34'))
    p=(691,692)[i]
    kart=[('f9fc2c9','d12148e','f356bc1','e47531a'),('7bba9a4','9e56d4c','fef3ff1','040b417'),('cb92824','2ff458c','018489a','d2868bd'),('42b53f5','5dc2519','a8375bd','17ed8be'),('0fe5288','025dc33',None,None),None]
    son=[]
    E=el(p)
    # kart kapsayicilari sirayla
    kok=[x for x in E.values() if x['id']=='4d0f058'][0]
    for c in kok['elements']:
        ids=[]
        def w(e):
            ids.append(e)
            for q in e.get('elements') or []: w(q)
        w(c)
        im=[x for x in ids if x.get('widgetType')=='image'][0]; he=[x for x in ids if x.get('widgetType')=='heading'][0]; te=[x for x in ids if x.get('widgetType')=='text-editor'][0]
        g=gor(p,im['id'])
        son.append({'baslik':t(p,he['id']),'metin':t(p,te['id']),'gorsel':g,'link':yol((c['settings'].get('link') or {}).get('url','') or bag(p,c['id']),d)})
    V['urunler']={**acilis(p,('c81cf70','b56d378','a1f20a3','88c32d5')),'katalog':t(p,'abc0005'),'kartlar':son}
    V['urunler']['baslik']='Products' if i==0 else 'Ürünler'
    p=(208,575)[i]
    V['kategori']={'ust':t(p,'b56d378'),'metin':t(p,'88c32d5')}
    p=(213,580)[i]
    V['haber']={'hepsi':t(p,'4d6bfb0'),'son':t(p,'33a1660')}
    p=(207,574)[i]
    V['haberkart']={'etiket':t(p,'5582d76'),'devam':t(p,'e7c9d42')}
    p=(204,581)[i]
    V['yok']={**acilis(p,('6afc615','f0af0fb','90b1076','8262a18')),'d1':t(p,'ef4a6de'),'d1l':b(p,'ef4a6de',d),'d2':t(p,'7762ee4'),'d2l':b(p,'7762ee4',d)}
    p=(203,571)[i]
    def liste(e):
        r=[]
        for x in st(p,e)['icon_list']:
            u=x['link']['url']; r.append({'yazi':html.unescape(x['text']),'link':yol(u,d)})
        return r
    V['alt']={'soz':t(p,'84f0bd6'),'u_baslik':t(p,'493b213'),'u_liste':liste('200e0bf'),'k_baslik':t(p,'ad1b798'),'k_liste':liste('1b06c25'),'i_baslik':t(p,'4e1d79e'),'i_liste':liste('5e06eac'),'dev':t(p,'ae5dedd'),'hak':t(p,'8a83d67'),'kvkk':t(p,'6e748ff'),'kvkkl':b(p,'6e748ff',d)}
    p=(202,570)[i]
    V['ust']={'dugme':t(p,'4d5ba3c'),'dugmel':b(p,'4d5ba3c',d)}
    return V
if __name__=='__main__':
    A={d:sayfa(d) for d in (EN,TR)}
    json.dump(A,open('/tmp/n/uret/icerik.json','w'),ensure_ascii=False,indent=1)
    for d in (EN,TR):
        for k,v in A[d].items(): print('##',d,k); print(json.dumps(v,ensure_ascii=False)[:2600])
