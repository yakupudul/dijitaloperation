import json,re,html
A=json.load(open('/tmp/n/uret/icerik.json')); R=json.load(open('/tmp/n/uret/r18.json'))
HEDEF='/tmp/gitm/b1yangin-r19/tema/moximu-itfaiye-araclari/veri/'
def kes(x):
    if isinstance(x,str):
        x=re.sub(r"(?<=\w)'(?=\w)","’",x)
        x=re.sub(r' style="font-weight: 400;"| aria-level="1"','',x).replace('<b> ',' <b>').replace('Directo</a>','Directo</a>').replace('.tr" >','.tr">').replace('<br />','<br>')
        x=x.replace('[b1_eposta]','{e-posta}').strip()
        return x
    if isinstance(x,list): return [kes(i) for i in x]
    if isinstance(x,dict): return {k:kes(v) for k,v in x.items()}
    return x
def php(v,g=0):
    t='    '*(g+1); s='    '*g
    if isinstance(v,bool): return 'true' if v else 'false'
    if isinstance(v,int): return str(v)
    if v is None: return "''"
    if isinstance(v,str): return "'"+v.replace('\\','\\\\').replace("'","\\'")+"'"
    if isinstance(v,list):
        if not v: return '[]'
        if all(isinstance(i,(int,str)) for i in v) and sum(len(str(i)) for i in v)<260 and not any('\n' in str(i) for i in v): return '['+', '.join(php(i) for i in v)+']'
        return '[\n'+''.join(t+php(i,g+1)+',\n' for i in v)+s+']'
    if isinstance(v,dict):
        if g>2 and sum(len(str(i)) for i in v.values())<170 and all(isinstance(i,(int,str)) for i in v.values()): return '['+', '.join(php(str(k))+' => '+php(i) for k,i in v.items())+']'
        return '[\n'+''.join(t+(str(k) if isinstance(k,int) else php(k))+' => '+php(i,g+1)+',\n' for k,i in v.items())+s+']'
KATID={'riv':(17,56),'urban':(19,37),'aerial':(20,51),'industrial':(18,46),'hazmat':(121,123),'water':(125,127),'tankers':(129,131),'components':(7,61)}
SL={'riv':[769,773,771,397,395,398,655,396],'urban':[767,766,765,770,383,892,893,894,895],'aerial':[763,886,792,790,791,887,888],'industrial':[768,764,387,652,897,898,899],'hazmat':[764,653,652],'water':[768,765,410,387,409,388,390],'tankers':[779,780,889,890],'components':[793,794,795,145,142,144,143,787,789,788]}
FOTO={'riv':769,'urban':767,'aerial':763,'industrial':768,'hazmat':764,'water':768,'tankers':779,'components':400}
ALTM={'industrial':('Special purpose firefighting vehicles for industrial sites, refineries and high-risk facilities.','Endüstriyel tesisler, rafineriler ve yüksek riskli alanlar için özel amaçlı itfaiye araçları.'),
 'tankers':('High-capacity water tankers for urban, industrial and large-scale firefighting operations.','Şehir içi, endüstriyel ve büyük ölçekli yangın müdahaleleri için yüksek kapasiteli su tankerleri.')}
def huc(x): return re.sub(r'\s*<br\s*/?>\s*','\n',x).strip()
def tablo(ad,d):
    v=R['veri'][{'hazmat':'industrial','water':'industrial'}.get(ad,ad)][d]
    if isinstance(v[0],dict): return [{'bicim':'iki','baslik':t['title'],'satirlar':[[huc(c) for c in r] for r in t['rows']]} for t in v]
    if ad=='hazmat': return [{'bicim':'iki','baslik':v[0][4],'satirlar':[[r[0],huc(r[4])] for r in v[1:] if r[4] not in ('','-')]}]
    if ad=='water': return [{'bicim':'cok','baslik':'','satirlar':[[huc(c) for c in r[:4]] for r in v]}]
    return [{'bicim':'cok','baslik':'','satirlar':[[huc(c) for c in r] for r in v]}]
FORM={
'en':{'iletisim':[('name','metin','Full name','Full name','',1,'yarim'),('company','metin','Company','Company','',0,'yarim'),('email','eposta','E-mail','E-mail','',1,'yarim'),('phone','telefon','Phone','Phone','',0,'yarim'),('message','uzun','Message','How can we help?','',1,'tam'),('kvkk','onay','I have read the <a href="/kvkk/" target="_blank">KVKK privacy notice</a> and consent to the processing of my personal data.','','',1,'tam')],
 'kariyer':[('position','secim','Position Applied For','','General Application\nR&D\nProcurement\nAccounting',1,'tam'),('name','metin','Full Name','','',1,'yarim'),('email','eposta','E-mail Address','','',1,'yarim'),('phone','telefon','Phone Number','','',1,'yarim'),('residence','metin','City / District of Residence','e.g. İzmir / Torbalı','',1,'yarim'),('education','secim','Education Level','','High School\nAssociate Degree\nBachelor’s Degree\nMaster’s Degree',0,'yarim'),('school','metin','School and Department','','',0,'yarim'),('language','secim','Foreign Language','Select','English\nGerman\nFrench\nSpanish\nArabic\nRussian\nOther',0,'yarim'),('language_level','secim','Level','Select','Basic\nIntermediate\nAdvanced\nNative',0,'yarim'),('language_2','secim','Second Foreign Language (optional)','Select','English\nGerman\nFrench\nSpanish\nArabic\nRussian\nOther',0,'yarim'),('language_2_level','secim','Level','Select','Basic\nIntermediate\nAdvanced\nNative',0,'yarim'),('licenses','coklu','Driving Licence Classes','','A1\nA2\nB\nC\nD\nE\nF\nH',0,'yarim'),('heavy_vehicle','secim','Heavy Vehicle / Forklift Experience','','Yes\nNo',0,'yarim'),('software','uzun','Technical Software / Programs','e.g. SolidWorks, AutoCAD, ERP','',0,'tam'),('certificates','uzun','Certificates / Documents','e.g. Welding, OHS, ISO','',0,'tam'),('cv','dosya','Upload CV / Résumé','','',1,'tam'),('cover_letter','uzun','Cover Letter / Additional Note','','',0,'tam'),('kvkk','onay','I have read the <a href="/kvkk/" target="_blank">KVKK privacy notice</a> and consent to the processing of my personal data for this job application.','','',1,'tam')]},
'tr':{'iletisim':[('name','metin','Ad Soyad','Ad Soyad','',1,'yarim'),('company','metin','Firma','Firma','',0,'yarim'),('email','eposta','E-posta','E-posta','',1,'yarim'),('phone','telefon','Telefon','Telefon','',0,'yarim'),('message','uzun','Mesaj','Size nasıl yardımcı olabiliriz?','',1,'tam'),('kvkk','onay','<a href="/tr/kvkk-tr/" target="_blank">KVKK aydınlatma metnini</a> okudum ve kişisel verilerimin işlenmesine onay veriyorum.','','',1,'tam')],
 'kariyer':[('position','secim','Başvurulan Pozisyon','','Genel Başvuru\nAr-Ge\nSatın Alma\nMuhasebe',1,'tam'),('name','metin','Ad Soyad','','',1,'yarim'),('email','eposta','E-posta Adresi','','',1,'yarim'),('phone','telefon','Telefon Numarası','','',1,'yarim'),('residence','metin','İkamet Edilen İl / İlçe','Örn. İzmir / Torbalı','',1,'yarim'),('education','secim','Eğitim Düzeyi','','Lise\nÖn Lisans\nLisans\nYüksek Lisans',0,'yarim'),('school','metin','Mezun Olunan Okul ve Bölüm','','',0,'yarim'),('language','secim','Yabancı Dil','Seçiniz','İngilizce\nAlmanca\nFransızca\nİspanyolca\nArapça\nRusça\nDiğer',0,'yarim'),('language_level','secim','Seviye','Seçiniz','Başlangıç\nOrta\nİleri\nAna dil',0,'yarim'),('language_2','secim','İkinci Yabancı Dil (isteğe bağlı)','Seçiniz','İngilizce\nAlmanca\nFransızca\nİspanyolca\nArapça\nRusça\nDiğer',0,'yarim'),('language_2_level','secim','Seviye','Seçiniz','Başlangıç\nOrta\nİleri\nAna dil',0,'yarim'),('licenses','coklu','Ehliyet Sınıfları','','A1\nA2\nB\nC\nD\nE\nF\nH',0,'yarim'),('heavy_vehicle','secim','Aktif Ağır Vasıta / Forklift Kullanım Tecrübesi','','Var\nYok',0,'yarim'),('software','uzun','Kullanılan Teknik Yazılımlar / Programlar','Örn. SolidWorks, AutoCAD, ERP','',0,'tam'),('certificates','uzun','Sertifikalar / Belgeler','Örn. Kaynakçılık, İSG, ISO','',0,'tam'),('cv','dosya','CV / Özgeçmiş Yükle','','',1,'tam'),('cover_letter','uzun','Ön Yazı / Ek Not','','',0,'tam'),('kvkk','onay','<a href="/tr/kvkk-tr/" target="_blank">KVKK aydınlatma metnini</a> okudum ve kişisel verilerimin iş başvurusu kapsamında işlenmesine onay veriyorum.','','',1,'tam')]}}
def form(d,k): return [dict(zip(('kod','tur','etiket','ipucu','secenek','zorunlu','en'),(a,b,c,e,f,str(g) if g else '',h))) for a,b,c,e,f,g,h in FORM[d][k]]
YAZI={
'en':{'gonder_i':'Send message','tamam_i':'Thank you. We will get back to you soon.','hata_i':'The message could not be sent. Please try again or call us.','gonder_k':'Submit application','tamam_k':'Your application has been received. Thank you.','hata_k':'The form could not be submitted. Please try again.','ac':'Apply now','yer':'Location:','ilet':'Contact:','sos':'Social media:'},
'tr':{'gonder_i':'Mesaj gönder','tamam_i':'Teşekkür ederiz. En kısa sürede size döneceğiz.','hata_i':'Mesajınız gönderilemedi. Lütfen tekrar deneyin veya bizi arayın.','gonder_k':'Başvuruyu gönder','tamam_k':'Başvurunuz alınmıştır. Teşekkür ederiz.','hata_k':'Form gönderilemedi. Lütfen tekrar deneyin.','ac':'Başvur','yer':'Çalışma yeri:','ilet':'İletişim:','sos':'Sosyal medya:'}}
FU={'en':{'fu_zorunlu':'Please fill in this field.','fu_onay':'Please confirm to continue.','fu_eposta':'Please enter a valid e-mail address.','fu_telefon':'Please enter a valid phone number.','fu_tur':'Please choose a PDF, DOC or DOCX file.','fu_boyut':'The file must be 5 MB or smaller.','fu_sec':'Choose file','fu_bekle':'Sending…',
 'seo_urunler_b':'Fire Trucks, Aerial Ladders and Components','seo_urunler':'Rapid intervention, urban, industrial and tanker fire trucks, aerial ladders from 18 to 32 metres and fire monitors, designed and built in İzmir, Türkiye.'},
'tr':{'fu_zorunlu':'Lütfen bu alanı doldurun.','fu_onay':'Devam etmek için onay verin.','fu_eposta':'Geçerli bir e-posta adresi yazın.','fu_telefon':'Geçerli bir telefon numarası yazın.','fu_tur':'PDF, DOC ya da DOCX dosyası seçin.','fu_boyut':'Dosya en fazla 5 MB olabilir.','fu_sec':'Dosya seç','fu_bekle':'Gönderiliyor…',
 'seo_urunler_b':'İtfaiye Araçları, Merdivenler ve Ekipmanlar','seo_urunler':'Hızlı müdahale, şehir içi, endüstriyel ve tanker tipi itfaiye araçları, 18 ile 32 metre arası merdivenler ve yangın monitörleri. İzmir’de tasarım ve üretim.'}}
SEO={'en':{
 'ana':('B1yangın | Fire Trucks and Firefighting Components','Fire trucks, aerial ladders, hydraulic platforms up to 45 metres and firefighting components, designed and built in İzmir, Türkiye.'),
 'kurumsal':('Company | B1yangın','B1yangın designs and builds fire trucks and firefighting components in a {tesis alanı} plant in Yazıbaşı, İzmir. Meet the company and its team.'),
 'haberler':('News | B1yangın','Trade fairs, new vehicles and company news from B1yangın, manufacturer of fire trucks and firefighting components in İzmir.'),
 'kvkk':('KVKK | B1yangın','Personal data protection notices, policies and application forms of B1yangın.'),
 'k':{'riv':'Light-duty and pickup-based rapid intervention vehicles: 4x2 or 4x4 chassis, up to 1,000 L water, high-pressure system at 100 bar. Built in İzmir.',
  'urban':'Urban fire trucks with 4,000–6,000 L water tank, 3,000 L/min pump at 10 bar and roof monitor. Technical specifications and options.',
  'aerial':'Aerial ladder fire trucks with 18–32 m rescue height, 400 kg cage and electric cage monitor. Technical specifications and options.',
  'industrial':'Light, medium and heavy duty industrial fire trucks and hazmat vehicles with up to 20,000 L water and 10,000 L/min pumps. Compare specifications.',
  'hazmat':'Hazmat response vehicles for CBRN, chemical and industrial incidents: chassis, tank, pump and cab options in one table.',
  'water':'Industrial water tenders from light to heavy duty, up to 20,000 L water tank and 10,000 L/min pump. Compare specifications by class.',
  'tankers':'Fire tankers with up to 20,000 L water and 2,000 L foam tank, 540 HP chassis and roof monitor. Technical specifications and options.',
  'components':'Stratus and Stratus PB fire monitors with up to 3,000 L/min flow at 10 bar, and hose reel systems up to 60 m. Compare specifications.'}},
'tr':{'k':{'riv':'Hafif hizmet ve pickup tipi hızlı müdahale araçları: 4x2 veya 4x4 şasi, 1.000 litreye kadar su, 100 bar yüksek basınç sistemi. İzmir’de üretim.',
  'urban':'4.000–6.000 L su tanklı, 10 bar’da 3.000 L/dak pompalı ve çatı monitörlü şehir içi itfaiye araçları. Teknik özellikler ve seçenekler.',
  'aerial':'18–32 m kurtarma yüksekliği, 400 kg sepet ve elektrikli sepet monitörü olan merdivenli itfaiye araçları. Teknik özellikler ve seçenekler.',
  'industrial':'Hafif, orta ve ağır sınıf endüstriyel itfaiye araçları ile hazmat araçları: 20.000 L’ye kadar su, 10.000 L/dak’ya kadar pompa. Karşılaştırma tablosu.',
  'hazmat':'KBRN, kimyasal ve endüstriyel olaylar için tehlikeli madde müdahale araçları: şasi, tank, pompa ve kabin seçenekleri tek tabloda.',
  'water':'Hafiften ağır sınıfa endüstriyel su ikmal araçları: 20.000 L’ye kadar su tankı, 10.000 L/dak’ya kadar pompa. Sınıflara göre karşılaştırma.',
  'tankers':'20.000 L’ye kadar su ve 2.000 L’ye kadar köpük tanklı, 540 HP’ye kadar şasili, çatı monitörlü itfaiye tankerleri. Teknik özellikler ve seçenekler.',
  'components':'10 bar’da 3.000 L/dak debili Stratus ve Stratus PB yangın monitörleri ile 60 m’ye kadar çıkrık sistemleri. Karşılaştırma tablosu.'}}}
for i,d in enumerate(('en','tr')):
    V=kes(A[d]); Y=YAZI[d]; o={}
    for k in ('ana','kurumsal','hakkimizda','misyon'): o[k]=V[k]
    o['ana']['a_no']=V['ana']['a_no']
    kr=V['kariyer']; ilk=re.match(r'<p>(.*?)</p>',kr['a_metin'],re.S).group(1)
    kr['a_metin']=ilk; kr.update({'a_yer':Y['yer'],'a_ilet':Y['ilet'],'a_sosyal':Y['sos']})
    kr.update({'f_ac':Y['ac'],'f_alanlar':form(d,'kariyer'),'f_gonder':Y['gonder_k'],'f_tamam':Y['tamam_k'],'f_hata':Y['hata_k'],'f_konu':'New career application' if d=='en' else 'Yeni kariyer başvurusu'})
    o['kariyer']=kr
    il=V['iletisim']; k3={k:il.pop(k) for k in ('k_ust','k_baslik','k_metin')}
    il.update({'f_alanlar':form(d,'iletisim'),'f_gonder':Y['gonder_i'],'f_tamam':Y['tamam_i'],'f_hata':Y['hata_i'],'f_konu':'Website contact' if d=='en' else 'Web sitesi iletişim formu','harita':'B1 Yangın Güvenlik Ekipmanları Torbalı','harita_yakinlik':'16',**k3})
    o['iletisim']=il; o['kvkk']=V['kvkk']; o['haberler']=V['haberler']
    kat={}
    for ad,ids in KATID.items():
        kat[ids[i]]={'gorsel':FOTO[ad],'metin':kes(ALTM[ad][i]) if ad in ALTM else V['kategori']['metin'],'tablolar':kes(tablo(ad,d)),'slayt':SL[ad],'seo_metin':SEO[d]['k'][ad]}
    o['kategori']=kat
    alt=V['alt']
    o['ayar']={'dugme':V['ust']['dugme'],'dugmel':V['ust']['dugmel'],'soz':alt['soz'],'u_baslik':alt['u_baslik'],'u_liste':alt['u_liste'],'k_baslik':alt['k_baslik'],'k_liste':alt['k_liste'],'i_baslik':alt['i_baslik'],'dev':alt['dev'],'hak':alt['hak'],'hakl':alt['kvkk'],'hakll':alt['kvkkl'],
      'pu_ust':V['urunler']['ust'],'pu_baslik':V['urunler']['baslik'],'pu_metin':V['urunler']['metin'],'pu_gorsel':V['urunler']['gorsel'],'pu_katalog':V['urunler']['katalog'],'pu_kartlar':V['urunler']['kartlar'],
      'ku_ust':V['_kurulus']['ust'],'ku_baslik':V['_kurulus']['baslik'],'ku_metin':V['_kurulus']['metin'],
      'ka_ust':V['kategori']['ust'],'ka_katalog':V['urunler']['katalog'],'ka_dugmeler':[{'yazi':x['yazi'],'link':x['link']} for x in alt['u_liste'][:6]],
      'h_etiket':V['haberkart']['etiket'],'h_devam':V['haberkart']['devam'],'h_hepsi':V['haber']['hepsi'],'h_son':V['haber']['son'],'h_yok':'No news yet.' if d=='en' else 'Henüz haber yok.','h_once':'Previous' if d=='en' else 'Önceki','h_sonra':'Next' if d=='en' else 'Sonraki',
      'y_ust':V['yok']['ust'],'y_baslik':V['yok']['baslik'],'y_metin':V['yok']['metin'],'y_gorsel':V['yok']['gorsel'],'y_d1':V['yok']['d1'],'y_d1l':V['yok']['d1l'],'y_d2':V['yok']['d2'],'y_d2l':V['yok']['d2l'],
      'ar_baslik':'Search results' if d=='en' else 'Arama sonuçları','ar_yok':'Nothing was found for this search.' if d=='en' else 'Bu aramaya uygun sonuç bulunamadı.','ar_ipucu':'Search on this site' if d=='en' else 'Sitede arayın','ar_dugme':'Search' if d=='en' else 'Ara',
      **FU[d]}
    if d=='tr': o['ayar']['y_d1l']='/tr/ana-sayfa/'
    # tekrar eden listelerde katalog linki ayardan gelsin
    for x in o['ayar']['u_liste']:
        if '/wp-content/' in x['link']: x['link']='{katalog}'
    for k,x in SEO[d].items():
        if k!='k': o[k]['seo_baslik'],o[k]['seo_metin']=x
    assert all(len(x)<=158 for x in SEO[d]['k'].values()),[len(x) for x in SEO[d]['k'].values()]
    def alan(v):
        if isinstance(v,str): return re.sub(r'12[.,]000 m²','{tesis alanı}',v).replace('B1Yangın','B1yangın')
        if isinstance(v,list): return [alan(i) for i in v]
        if isinstance(v,dict): return {k:alan(x) for k,x in v.items()}
        return v
    o=alan(o)
    open(HEDEF+d+'.php','w').write("<?php\ndefined('ABSPATH') || exit;\n\nreturn "+php(o)+";\n")
    json.dump(o,open('/tmp/n/uret/veri_%s.json'%d,'w'),ensure_ascii=False,indent=1)
