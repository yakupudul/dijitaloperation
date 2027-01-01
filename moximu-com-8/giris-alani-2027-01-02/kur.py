import re,os,subprocess,concurrent.futures as cf,sys
K='/home/user/mxgiris'; C=K+'/cikti'; T='https://www.moximu.com/wp-content/themes/moximu-klinik/assets/'
UA='Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/148.0.0.0 Safari/537.36'
s=open(K+'/canli.html',encoding='utf-8').read()
# olcum, yapisal veri ve cerez kutusu ornekte yok
s=re.sub(r'<script[^>]*type="(?:text/mx-later|application/ld\+json|speculationrules)"[^>]*>.*?</script>','',s,flags=re.S)
s=re.sub(r'<script>window\.dataLayer.*?</script>','',s,flags=re.S)
s=re.sub(r'<script[^>]*data-no-optimize[^>]*>.*?</script>','',s,flags=re.S)
s=re.sub(r'<div class="czk" id="czk".*?</div></div>\s*<script>.*?</script>','',s,flags=re.S)
s=re.sub(r'<noscript>.*?</noscript>','',s,flags=re.S)
s=re.sub(r'<meta (?:property|name)="(?:og|twitter|article|google|msvalidate|yandex)[^>]*>\s*','',s)
s=re.sub(r'<link rel="(?:canonical|alternate|shortlink|https://api\.w\.org/|EditURI|dns-prefetch|preconnect)"[^>]*>\s*','',s)
s=re.sub(r'<title>.*?</title>','<title>moximu.com yeni giriş alanı</title>',s,flags=re.S)
# giris alani
i=s.index('<div class="hero he8">'); j=s.index('<div class="w"><div class="sec s1">')
eski=s[i:j]
wa=re.search(r'<a class="b wa" href="([^"]+)"[^>]*>(<svg.*?</svg>)',eski,re.S)
lg=re.search(r'<div class="lgk"[^>]*><div>(.*?)</div>',eski,re.S).group(1).replace(' loading="lazy"','')
bos=re.sub(r'alt="[^"]*"','alt=""',lg)
asa=re.search(r'data-mg="hz"[^>]*>Hizmetler(<svg.*?</svg>)',s,re.S).group(1)
p=re.search(r'<p class="ld">(.*?)</p>',eski,re.S).group(1)
yeni=f'''<section class="mxg" aria-labelledby="mxg-b"><div class="mxg-z" aria-hidden="true"><i class="mxg-i"></i><canvas class="mxg-c"></canvas></div>
<h1 id="mxg-b"><span class="st"><span>Klinikler için </span></span><span class="sat"><span class="st"><span>SEO, GEO </span></span><span class="st"><span>ve reklam </span></span></span><span class="st"><span>danışmanlığı</span></span></h1>
<div class="mxg-s"><p>{p}</p><div class="mxg-d"><a class="mxg-wa" href="{wa.group(1)}" target="_blank" rel="noopener"><img src="{T}img/yakup-yuz.webp" width="192" height="192" alt="Yakup Udül"><span>{wa.group(2)}WhatsApp’tan başlayın</span></a><a class="mxg-a" href="#hizmetler">Hizmetler{asa}</a></div></div>
<div class="mxg-l" role="group" aria-label="Birlikte çalıştığımız klinikler"><div class="mxg-k ky"><div>{lg}</div><div aria-hidden="true">{bos}</div></div><div class="mxg-k ak" aria-hidden="true"><div>{bos}</div><div>{bos}</div></div></div></section>
'''
s=s[:i]+yeni+s[j:].replace('<div class="sec s1">','<div class="sec s1" id="hizmetler">',1)
s=s.replace("</head>",f'<link rel="stylesheet" href="{T}giris.css">\n<script src="{T}giris.js" defer></script>\n</head>',1)
# baglantilar canli siteye, yeni sekmede
def ac(m):
    t=m.group(0)
    return t if 'target=' in t else t[:-1]+' target="_blank" rel="noopener">'
s=re.sub(r'<a\b[^>]*href="https://www\.moximu\.com/[^"]*"[^>]*>',ac,s)
u=sorted(set(re.findall(re.escape(T)+r'([^"\'\s)?>]+)',s)))
css=subprocess.run(['curl','-s','-A',UA,T+'site.css'],capture_output=True).stdout.decode()
u=sorted(set(u)|{x for x in re.findall(r'url\((?:"|\')?([^)"\']+)',css) if not x.startswith('data:')}|{'veri/dizin.json'})
kendi={'giris.css','giris.js','img/yakup-yuz.webp','veri/dizin.json','site.css'}
def indir(x):
    h=f'{C}/assets/{x}'
    if os.path.exists(h) and os.path.getsize(h)>0: return
    os.makedirs(os.path.dirname(h),exist_ok=True)
    r=subprocess.run(['curl','-sf','-A',UA,T+x,'-o',h])
    if r.returncode: print('inmedi',x)
with cf.ThreadPoolExecutor(4) as e: list(e.map(indir,[x for x in u if x not in kendi]))
os.makedirs(C+'/assets/veri',exist_ok=True)
if not os.path.exists(C+'/assets/veri/dizin.json'): subprocess.run(['curl','-sf','-A',UA,'https://www.moximu.com/wp-json/moximu/v1/dizin','-o',C+'/assets/veri/dizin.json'])
js=open(C+'/assets/site.js',encoding='utf-8').read().replace("fetch(V.rest + 'dizin')","fetch('assets/veri/dizin.json')")
open(C+'/assets/site.js','w',encoding='utf-8').write(js)
open(C+'/assets/site.css','w',encoding='utf-8').write(css)
for f in ('giris.css','giris.js'): open(f'{C}/assets/{f}','w',encoding='utf-8').write(open(f'{K}/kaynak/{f}',encoding='utf-8').read())
subprocess.run(['cp',K+'/etut/img/yakup-yuz.webp',C+'/assets/img/yakup-yuz.webp'])
# ornekte form gonderilmez: dugme, ayni yere giden duz baglanti olur; rozet sayfanin kendi dosyasi
s=re.sub(r'(<form data-ku[^>]*>.*?)<button class="b wa">(.*?)</button>',lambda m:re.sub(r' data-ku action="[^"]*"',' onsubmit="return false"',m.group(1))+'<a class="b wa" href="'+wa.group(1)+'" target="_blank" rel="noopener">'+m.group(2)+'</a>',s,flags=re.S)
roz='https://www.gstatic.com/partners/badge/images/2026/PartnerBadgeClickable.svg'
if not os.path.exists(C+'/assets/img/partner-rozet.svg'): subprocess.run(['curl','-sf','-A',UA,roz,'-o',C+'/assets/img/partner-rozet.svg'])
s=s.replace(roz,'assets/img/partner-rozet.svg')
s=s.replace('</title>','</title>\n<meta name="claude:search" content="moximu.com ana sayfasının yeni giriş alanı için çalışan örnek. İlk ekranda petrol yeşili bir ışık dairesi, sarı ışınlar, büyük beyaz başlık, WhatsApp düğmesi ve akan klinik logoları var; altında sitenin bugünkü ana sayfası sürüyor.">',1)
s=s.replace(T,'assets/')
s=re.sub(r'(assets/[\w./-]+\.(?:css|js))\?ver=[\d.]+',r'\1',s)
open(C+'/index.html','w',encoding='utf-8').write(s)
print('sayfa',len(s),'dosya',sum(len(f) for _,_,f in os.walk(C)))
