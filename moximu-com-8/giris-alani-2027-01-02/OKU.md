# moximu.com yeni giriş alanı (örnek), 2 Ocak 2027

İstek (2 Ocak 00:47): "moximu.com için buradaki gibi çok iyi bir giriş alanı tasarlayamaz mısın? https://www.omtera.com/en"
Durum: ÖRNEK. Canlı siteye dokunulmadı. "Yayına al" denmeden yazılmaz.
Açılan örnek: https://claude.ai/artifact/YG1vdsGvf2xAF2x1UY4L52 (sürüm 1798841084-8fee)

## Fikir
Omtera kendi logosundaki ışınları büyütüp girişe koymuş. Burada Moximu logosundaki petrol yeşili daire ve ince sarı çizgiler büyütüldü.
Büyük beyaz başlık dairenin içinde, sağda tek cümle ve yüzüyle birleşik WhatsApp düğmesi, altta akan klinik logoları (koyu alanda beyaz, beyaz alanda koyu).
Işık 70 saniyede, ışınlar 240 saniyede bir tur döner; fare gelince ışık oraya yönelir, yakındaki ışınlar uzar. "Hareketi azalt" açıksa durur.

## Dosyalar
- kaynak/giris.css, kaynak/giris.js: elle yazılmış kaynak. Sınıflar mxg- ile başlar (temada .gr başka yerde kullanılıyor).
- kaynak/yakup-yuz.webp: sitedeki kendi portresinden 192 x 192 kesit, renk değişmedi.
- kur.py: canlı ana sayfadan örneği kurar (ölçüm ve çerez kutusu çıkar, dosyalar yerelleşir).
- cek.cjs, etkilesim.cjs: ekran görüntüsü ve menü, arama, kaydırma denemesi.

## Yayına alırken
1. Canlı dosyaları önce site üzerinden oku (front-page.php, inc/hiz.php); yereldeki kopya eski olabilir.
2. front-page.php: .hero.he8 bloğu ve logo şeridi (.lgx) yerine <section class="mxg">; "hizmetler" kimliği bir sonraki bölüme.
   .he8 CSS'i silinmez, rehber sayfası da kullanıyor.
3. inc/hiz.php: giris.css ve giris.js yalnız ana sayfada yüklenir.
4. assets/img/yakup-yuz.webp eklenir. Yazı tipi aynı iki dosyadan gelir, yeni indirme yok.
5. Ana sayfada üst menü tam genişliktedir, iç sayfalarda 1190 px kapsayıcıda kalır.
6. site_check, 1440 ve 390, sonra önbellek temizliği. Geri alma kodlarını buraya yaz.
Başlık, cümle, WhatsApp bağlantısı ve logolar canlıdakiyle aynıdır; fotoğraf (k-yol.webp) girişten kalkar.
