# moximu.com yeni giriş alanı, 2 Ocak 2027

İstek (2 Ocak 00:47): "moximu.com için buradaki gibi çok iyi bir giriş alanı tasarlayamaz mısın? https://www.omtera.com/en"
Onay (2 Ocak 01:10): "Çok iyi yayına al. logoların siyahtan beyaza geçiş yerinde ufak bir sıkıntı var. onu da düzelterek yayına al. whatsapp hoverda da yazı okunmuyor düzgünce."
Durum: CANLI, 2 Ocak 2027 01:20 (Türkiye). Tema 8.3.0. Bilgisayar (1522) ve telefonda (390) kontrol edildi, hata ve kırık dosya yok.
Örnek sayfa (düzeltmelerden önceki hâli): https://claude.ai/artifact/YG1vdsGvf2xAF2x1UY4L52

## Canlıda değişen dosyalar (tema/)
- Yeni: parca/giris.php (başlık, cümle, düğme, logolar), assets/giris.css, assets/giris.js, assets/img/yakup-yuz.webp
- Değişen: front-page.php (eski giriş ve logo şeridi yerine parca/giris.php; stil ve betik yalnız ana sayfada yüklenir), functions.php ve style.css (sürüm 8.3.0)
- inc/parca.php içindeki mx_logo_seridi() artık çağrılmıyor ama duruyor.

## İki düzeltme
- Logolar: eskiden ışığın kenarında logonun yarısı beyaz yarısı koyu kalıyordu. Şimdi her logo kenarı geçince bütün olarak renk değiştirir (giris.js boya(), .mxg-k img.ac).
- WhatsApp düğmesi: temanın genel bağlantı rengi fareyle üstüne gelince yazıyı yeşile çeviriyordu. Yazı artık hep beyaz, zemin koyulaşır.

## Fikir
Omtera kendi logosundaki ışınları büyütüp girişe koymuş. Burada Moximu logosundaki petrol yeşili daire ve ince sarı çizgiler büyütüldü.
Büyük beyaz başlık dairenin içinde, sağda tek cümle ve yüzüyle birleşik WhatsApp düğmesi, altta akan klinik logoları.
Işık 70 saniyede, ışınlar 240 saniyede bir tur döner; fare gelince ışık oraya yönelir, yakındaki ışınlar uzar. "Hareketi azalt" açıksa durur.

## Bilinmesi gerekenler
- Başlık ve cümle sayfa alanlarından gelir (_mx_h1, _mx_giris). Başlık değişirse satırları tarayıcı böler.
- Üstteki sarı kampanya şeridi varsa giriş 40 px kısalır, yoksa tam ekran olur.
- Sınıflar mxg- ile başlar; .he8 CSS'i silinmez, rehber sayfası kullanıyor.
- Üst menü yalnız ana sayfada tam genişlikte ve saydamdır, iç sayfalarda eskisi gibidir.

## Dosyalar
kaynak/ elle yazılmış kaynak; kur.py canlı sayfadan örnek kurar.
