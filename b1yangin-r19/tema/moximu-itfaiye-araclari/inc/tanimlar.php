<?php
defined('ABSPATH') || exit;

/** Alan tanımı: anahtar, etiket, tür ve ek bilgiler (g: 12 sütunda genişlik, y: yardım, s: seçenekler, alt: satır alanları) */
function b1t_alan(string $k, string $e, string $t = 'metin', array $x = []): array
{
    return ['k' => $k, 'e' => $e, 't' => $t] + $x;
}

function b1t_link_alani(string $k, string $e, int $g = 6): array
{
    return b1t_alan($k, $e, 'link', ['g' => $g]);
}

function b1t_acilis_kutusu(string $ek = ''): array
{
    return ['b' => 'Sayfa başı', 'y' => 'Sayfanın en üstündeki fotoğraflı bölüm.'.($ek ? ' '.$ek : ''), 'a' => [
        b1t_alan('ust', 'Küçük üst yazı', 'metin', ['g' => 4]),
        b1t_alan('baslik', 'Büyük başlık', 'metin', ['g' => 8]),
        b1t_alan('metin', 'Başlığın altındaki cümle', 'uzun', ['r' => 2]),
        b1t_alan('gorsel', 'Arka plan fotoğrafı', 'gorsel', ['enaz' => 1600]),
    ]];
}

function b1t_form_kutusu(): array
{
    return ['b' => 'Form alanları', 'y' => 'Satırları sürükleyip sıralayabilir, silebilir ya da yenisini ekleyebilirsiniz.', 'a' => [
        b1t_alan('f_alanlar', 'Formdaki sorular', 'liste', ['ekle' => 'Soru ekle', 'baslik' => 'etiket', 'alt' => [
            b1t_alan('kod', '', 'gizli'),
            b1t_alan('etiket', 'Soru', 'metin', ['g' => 6]),
            b1t_alan('tur', 'Türü', 'secim', ['g' => 3, 's' => ['metin' => 'Kısa yazı', 'uzun' => 'Uzun yazı', 'eposta' => 'E-posta', 'telefon' => 'Telefon', 'secim' => 'Listeden seçme', 'coklu' => 'Birden çok seçme', 'dosya' => 'Dosya (PDF, Word)', 'onay' => 'Onay kutusu']]),
            b1t_alan('en', 'Genişlik', 'secim', ['g' => 3, 's' => ['yarim' => 'Yarım', 'tam' => 'Tam']]),
            b1t_alan('ipucu', 'Kutunun içindeki soluk yazı', 'metin', ['g' => 6, 'duz' => 1]),
            b1t_alan('zorunlu', 'Doldurulması zorunlu', 'isaret', ['g' => 6]),
            b1t_alan('secenek', 'Seçenekler (her satıra bir tane)', 'uzun', ['r' => 3, 'yalniz' => 'secim,coklu', 'duz' => 1]),
        ]]),
    ]];
}

function b1t_kart_alanlari(): array
{
    return [
        b1t_alan('baslik', 'Başlık', 'metin', ['g' => 6]),
        b1t_link_alani('link', 'Gideceği sayfa'),
        b1t_alan('metin', 'Kısa açıklama', 'uzun', ['r' => 2]),
        b1t_alan('gorsel', 'Fotoğraf', 'gorsel'),
    ];
}

function b1t_tablo_kutusu(): array
{
    return ['b' => 'Teknik tablolar', 'y' => 'Excel’den kopyaladığınız hücreleri tablonun bir kutusuna yapıştırabilirsiniz, satır ve sütunlara kendisi dağılır.', 'a' => [
        b1t_alan('tablolar', 'Tablolar', 'liste', ['ekle' => 'Tablo ekle', 'baslik' => 'baslik', 'alt' => [
            b1t_alan('baslik', 'Tablonun başlığı', 'metin', ['g' => 6]),
            b1t_alan('bicim', 'Biçimi', 'secim', ['g' => 6, 's' => ['iki' => 'İki sütun: özellik ve değer', 'cok' => 'Karşılaştırma: ilk satır sütun adları']]),
            b1t_alan('satirlar', 'Tablo', 'izgara'),
        ]]),
    ]];
}

/** Sayfa türlerinin düzenleme kutuları */
function b1t_kutular(string $tur): array
{
    switch ($tur) {
        case 'ana':
            $sayi = [];
            for ($i = 1; $i <= 3; $i++) {
                array_push($sayi, b1t_alan('s'.$i, $i.'. sayı', 'metin', ['g' => 3]), b1t_alan('b'.$i, 'Birimi', 'metin', ['g' => 3]), b1t_alan('n'.$i, 'Sayının açıklaması', 'metin', ['g' => 6]));
            }

            return [
                'acilis' => ['b' => 'Sayfa başı', 'y' => 'Video varsa o oynar; fotoğraf video açılana kadar görünür.', 'a' => [
                    b1t_alan('ust', 'Küçük üst yazı', 'metin', ['g' => 4]), b1t_alan('baslik', 'Büyük başlık', 'metin', ['g' => 8]),
                    b1t_alan('metin', 'Başlığın altındaki cümle', 'uzun', ['r' => 2]),
                    b1t_alan('d1', 'Kırmızı düğme', 'metin', ['g' => 6]), b1t_link_alani('d1l', 'Gideceği sayfa'),
                    b1t_alan('d2', 'Çizgili düğme', 'metin', ['g' => 6]), b1t_link_alani('d2l', 'Gideceği sayfa'),
                    b1t_alan('video', 'Video', 'video', ['g' => 6]), b1t_alan('gorsel', 'Fotoğraf', 'gorsel', ['g' => 6]),
                ]],
                'gruplar' => ['b' => 'Ürün grupları', 'a' => [
                    b1t_alan('a_etiket', 'Bölümün adı', 'metin', ['g' => 4]), b1t_alan('a_d', 'Düğme', 'metin', ['g' => 4]), b1t_link_alani('a_dl', 'Gideceği sayfa', 4),
                    b1t_alan('a_metin', 'Kısa açıklama', 'uzun', ['r' => 2]),
                    b1t_alan('aileler', 'Gruplar', 'liste', ['ekle' => 'Grup ekle', 'baslik' => 'ad', 'alt' => [
                        b1t_alan('ad', 'Grubun adı', 'metin', ['g' => 6]), b1t_link_alani('link', 'Gideceği sayfa'),
                        b1t_alan('gorsel', 'Fotoğraf', 'gorsel', ['g' => 6]),
                        b1t_alan('sayi', 'Büyük sayı', 'metin', ['g' => 3]), b1t_alan('birim', 'Birimi', 'metin', ['g' => 3]),
                        b1t_alan('not', 'Sayının açıklaması', 'metin', ['g' => 6]), b1t_alan('metin', 'Kısa açıklama', 'metin', ['g' => 6]),
                    ]]),
                ]],
                'one' => ['b' => 'Öne çıkan ürünler', 'a' => [
                    b1t_alan('b_etiket', 'Bölümün adı', 'metin', ['g' => 4]), b1t_alan('b_baslik', 'Büyük başlık', 'metin', ['g' => 6]), b1t_alan('b_kaydir', 'Kaydırma yazısı', 'metin', ['g' => 2]),
                    b1t_alan('one', 'Kartlar', 'liste', ['ekle' => 'Ürün ekle', 'baslik' => 'baslik', 'alt' => array_merge([
                        b1t_alan('etiket', 'Küçük üst yazı', 'metin', ['g' => 4]), b1t_alan('baslik', 'Ürünün adı', 'metin', ['g' => 8]),
                        b1t_alan('gorsel', 'Fotoğraf', 'gorsel'),
                    ], $sayi, [b1t_alan('dugme', 'Düğme', 'metin', ['g' => 6]), b1t_link_alani('link', 'Gideceği sayfa')])]),
                ]],
                'yapim' => ['b' => 'Geniş fotoğraf ve altındaki bölüm', 'a' => [
                    b1t_alan('c_gorsel', 'Geniş fotoğraf', 'gorsel', ['enaz' => 1600]),
                    b1t_alan('c_etiket', 'Küçük üst yazı', 'metin', ['g' => 4]), b1t_alan('c_baslik', 'Büyük başlık', 'metin', ['g' => 8]),
                    b1t_alan('c_metin', 'Metin', 'uzun', ['r' => 2]),
                    b1t_alan('c_d', 'Düğme', 'metin', ['g' => 6]), b1t_link_alani('c_dl', 'Gideceği sayfa'),
                ]],
                'teklif' => ['b' => 'Teklif bölümü', 'a' => [
                    b1t_alan('d_etiket', 'Bölümün adı', 'metin', ['g' => 4]), b1t_alan('d_baslik', 'Büyük başlık', 'metin', ['g' => 8]),
                    b1t_alan('d_metin', 'Metin', 'uzun', ['r' => 2]),
                    b1t_alan('d_d', 'Düğme', 'metin', ['g' => 6]), b1t_link_alani('d_dl', 'Gideceği sayfa'),
                    b1t_alan('d_tel', 'Telefon düğmesi de görünsün', 'isaret'),
                ]],
            ];
        case 'kurumsal':
            return [
                'acilis' => b1t_acilis_kutusu(),
                'kartlar' => ['b' => 'Kurumsal kartları', 'y' => 'Bu kartlar burada yan yana durur. Hakkımızda, Misyon ve Vizyon, Kariyer ve Haberler sayfalarının sonunda da görünür; her sayfa kendi kartını göstermez.', 'a' => [
                    b1t_alan('kartlar', 'Kartlar', 'liste', ['ekle' => 'Kart ekle', 'baslik' => 'baslik', 'alt' => b1t_kart_alanlari()]),
                ]],
            ];
        case 'hakkimizda':
            return [
                'acilis' => b1t_acilis_kutusu(),
                'biz' => ['b' => 'Biz kimiz', 'a' => [
                    b1t_alan('a_ust', 'Küçük üst yazı', 'metin', ['g' => 4]), b1t_alan('a_baslik', 'Başlık', 'uzun', ['g' => 8, 'r' => 2]),
                    b1t_alan('a_metin', 'Metin', 'zengin', ['r' => 16]),
                ]],
                'referans' => ['b' => 'Referanslar', 'a' => [
                    b1t_alan('r_ust', 'Küçük üst yazı', 'metin', ['g' => 4]), b1t_alan('r_baslik', 'Başlık', 'metin', ['g' => 8]),
                    b1t_alan('logolar', 'Logolar', 'liste', ['ekle' => 'Logo ekle', 'alt' => [b1t_alan('gorsel', 'Logo', 'gorsel', ['g' => 6]), b1t_link_alani('link', 'Tıklanınca (boş kalabilir)')]]),
                ]],
                'cevre' => ['b' => 'Çevre bölümü', 'a' => [
                    b1t_alan('c_ust', 'Küçük üst yazı', 'metin', ['g' => 4]), b1t_alan('c_baslik', 'Başlık', 'metin', ['g' => 8]),
                    b1t_alan('c_metin', 'Metin', 'uzun', ['r' => 4]),
                ]],
            ];
        case 'misyon':
            return [
                'acilis' => b1t_acilis_kutusu(),
                'a' => ['b' => 'Misyon cümlesi', 'a' => [b1t_alan('a_ust', 'Küçük üst yazı', 'metin', ['g' => 4]), b1t_alan('a_baslik', 'Cümle', 'uzun', ['g' => 8, 'r' => 2])]],
                'b' => ['b' => 'Misyon bölümü', 'a' => [b1t_alan('b_gorsel', 'Fotoğraf', 'gorsel'), b1t_alan('b_ust', 'Küçük üst yazı', 'metin', ['g' => 4]), b1t_alan('b_baslik', 'Başlık', 'metin', ['g' => 8]), b1t_alan('b_metin', 'Metin', 'uzun', ['r' => 5])]],
                'c' => ['b' => 'Vizyon cümlesi', 'a' => [b1t_alan('c_ust', 'Küçük üst yazı', 'metin', ['g' => 4]), b1t_alan('c_baslik', 'Cümle', 'uzun', ['g' => 8, 'r' => 2])]],
                'd' => ['b' => 'Vizyon bölümü', 'a' => [b1t_alan('d_gorsel', 'Fotoğraf', 'gorsel'), b1t_alan('d_ust', 'Küçük üst yazı', 'metin', ['g' => 4]), b1t_alan('d_baslik', 'Başlık', 'metin', ['g' => 8]), b1t_alan('d_metin', 'Metin', 'uzun', ['r' => 5])]],
                'k' => ['b' => 'Kartların başlığı', 'y' => 'Kartların kendisi Kurumsal sayfasında düzenlenir.', 'a' => [b1t_alan('k_baslik', 'Başlık')]],
            ];
        case 'kariyer':
            return [
                'acilis' => b1t_acilis_kutusu(),
                'sol' => ['b' => 'Sol bölüm', 'y' => 'Adres, e-posta ve sosyal medya Firma bilgileri ekranından gelir. Boş bıraktığınız satır sayfada görünmez.', 'a' => [
                    b1t_alan('a_ust', 'Küçük üst yazı', 'metin', ['g' => 4]), b1t_alan('a_baslik', 'Başlık', 'metin', ['g' => 8]),
                    b1t_alan('a_metin', 'Metin', 'uzun', ['r' => 3]),
                    b1t_alan('a_yer', 'Adres satırının adı', 'metin', ['g' => 4]), b1t_alan('a_ilet', 'E-posta satırının adı', 'metin', ['g' => 4]), b1t_alan('a_sosyal', 'Sosyal medya satırının adı', 'metin', ['g' => 4]),
                ]],
                'form' => ['b' => 'Başvuru formu', 'y' => 'Başvurular Firma bilgileri ekranındaki kariyer adresine gider ve Form kayıtları bölümünde saklanır.', 'a' => [
                    b1t_alan('f_baslik', 'Başlık', 'metin', ['g' => 6]), b1t_alan('f_konu', 'Gelen e-postanın konusu', 'metin', ['g' => 6, 'duz' => 1]),
                    b1t_alan('f_metin', 'Açıklama', 'uzun', ['r' => 2]),
                    b1t_alan('f_ac', 'Formu açan düğme', 'metin', ['g' => 6, 'y' => 'Boş bırakılırsa form hep açık durur.']), b1t_alan('f_gonder', 'Gönderme düğmesi', 'metin', ['g' => 6]),
                    b1t_alan('f_tamam', 'Gönderilince çıkan yazı', 'metin', ['g' => 6, 'duz' => 1]), b1t_alan('f_hata', 'Gönderilemezse çıkan yazı', 'metin', ['g' => 6, 'duz' => 1]),
                ]],
                'alanlar' => b1t_form_kutusu(),
            ];
        case 'iletisim':
            return [
                'acilis' => b1t_acilis_kutusu(),
                'kutu' => ['b' => 'İletişim kutusu', 'y' => 'Adres, telefon ve e-posta Firma bilgileri ekranından gelir.', 'a' => [
                    b1t_alan('a_ust', 'Küçük üst yazı', 'metin', ['g' => 4]), b1t_alan('a_baslik', 'Başlık', 'metin', ['g' => 8]),
                    b1t_alan('a_adres', 'Adres satırının adı', 'metin', ['g' => 4]), b1t_alan('a_tel', 'Telefon satırının adı', 'metin', ['g' => 4]), b1t_alan('a_posta', 'E-posta satırının adı', 'metin', ['g' => 4]),
                ]],
                'form' => ['b' => 'Mesaj formu', 'y' => 'Mesajlar Firma bilgileri ekranındaki iletişim adresine gider ve Form kayıtları bölümünde saklanır.', 'a' => [
                    b1t_alan('f_ust', 'Küçük üst yazı', 'metin', ['g' => 4]), b1t_alan('f_baslik', 'Başlık', 'metin', ['g' => 8]),
                    b1t_alan('f_konu', 'Gelen e-postanın konusu', 'metin', ['g' => 6, 'duz' => 1]), b1t_alan('f_gonder', 'Gönderme düğmesi', 'metin', ['g' => 6]),
                    b1t_alan('f_tamam', 'Gönderilince çıkan yazı', 'metin', ['g' => 6, 'duz' => 1]), b1t_alan('f_hata', 'Gönderilemezse çıkan yazı', 'metin', ['g' => 6, 'duz' => 1]),
                ]],
                'alanlar' => b1t_form_kutusu(),
                'harita' => ['b' => 'Harita', 'a' => [
                    b1t_alan('harita', 'Haritada aranacak yer', 'metin', ['g' => 8, 'y' => 'Boş bırakılırsa harita görünmez.', 'duz' => 1]), b1t_alan('harita_yakinlik', 'Yakınlık (10 ile 20 arası)', 'sayi', ['g' => 4]),
                ]],
                'kurulus' => ['b' => 'Kuruluş yazısı', 'a' => [
                    b1t_alan('k_ust', 'Küçük üst yazı', 'metin', ['g' => 4]), b1t_alan('k_baslik', 'Başlık', 'metin', ['g' => 8]), b1t_alan('k_metin', 'Metin', 'uzun', ['r' => 4]),
                ]],
            ];
        case 'kvkk':
            return [
                'acilis' => b1t_acilis_kutusu(),
                'belgeler' => ['b' => 'Belgeler', 'a' => [
                    b1t_alan('belgeler', 'Belgeler', 'liste', ['ekle' => 'Belge ekle', 'baslik' => 'ad', 'alt' => [b1t_alan('ad', 'Belgenin adı', 'metin', ['g' => 6]), b1t_alan('dosya', 'PDF dosyası', 'belge', ['g' => 6])]]),
                ]],
            ];
        case 'haberler':
            return ['acilis' => b1t_acilis_kutusu('Haberlerin kendisi Haberler menüsünden, alttaki kartlar Kurumsal sayfasından düzenlenir.')];
        case 'sade':
            return ['acilis' => b1t_acilis_kutusu('Başlık boş bırakılırsa sayfanın adı yazılır.')];
        case 'yazi':
            return ['haber' => ['b' => 'Haber sayfası', 'y' => 'Listede ve sayfa başındaki kutuda sağdaki “Liste görseli” görünür. Haberin fotoğraflarını buraya ya da metnin içine Ortam ekle düğmesiyle galeri olarak koyabilirsiniz.', 'a' => [
                b1t_alan('metin', 'Başlığın altındaki cümle (boş kalabilir)', 'uzun', ['r' => 2]),
                b1t_alan('gorsel', 'Geniş başlık fotoğrafı (boş kalabilir)', 'gorsel', ['y' => 'Seçilirse sayfa başında bu fotoğraf tam genişlikte durur.']),
                b1t_alan('galeri', 'Metnin altındaki fotoğraflar', 'gorseller'),
            ]]];
        case 'urun':
            return [
                'urun' => ['b' => 'Ürün sayfası', 'y' => 'Kısa açıklama “Özet” kutusundan, liste fotoğrafı sağdaki “Ürün fotoğrafı” kutusundan gelir.', 'a' => [
                    b1t_alan('gorsel', 'Sayfa başı fotoğrafı', 'gorsel', ['y' => 'Boş bırakılırsa ürün fotoğrafı kullanılır.']),
                    b1t_alan('slayt', 'Fotoğraf şeridi', 'gorseller'),
                ]],
                'tablolar' => b1t_tablo_kutusu(),
            ];
        case 'kategori':
            return [
                'acilis' => ['b' => 'Sayfa başı', 'y' => 'Küçük üst yazı ve sayfa düğmeleri bütün kategorilerde ortaktır; Site düzenle, Ürünler sayfası ekranından değişir.', 'a' => [
                    b1t_alan('baslik', 'Büyük başlık (boşsa kategorinin adı)', 'metin', ['g' => 6]), b1t_alan('metin', 'Başlığın altındaki cümle', 'uzun', ['g' => 6, 'r' => 2]),
                    b1t_alan('gorsel', 'Arka plan fotoğrafı', 'gorsel', ['enaz' => 1600]),
                ]],
                'tablolar' => b1t_tablo_kutusu(),
                'slayt' => ['b' => 'Fotoğraf şeridi', 'y' => 'Fotoğrafları sürükleyerek sıralayabilirsiniz.', 'a' => [b1t_alan('slayt', 'Fotoğraflar', 'gorseller')]],
                'arama' => ['b' => 'Arama sonuçlarındaki görünüm', 'a' => [
                    b1t_alan('seo_baslik', 'Arama başlığı (boşsa kategorinin adı)', 'metin', ['say' => 60, 'duz' => 1]), b1t_alan('seo_metin', 'Arama açıklaması (boşsa kendisi yazılır)', 'uzun', ['r' => 2, 'say' => 155, 'duz' => 1]),
                ]],
            ];
    }

    return [];
}

/** Sayfaların arama alanları; değerler bağlayıcı eklentiyle aynı yerde durur. */
function b1t_arama_kutusu(): array
{
    return ['b' => 'Arama sonuçlarındaki görünüm', 'a' => [
        b1t_alan('seo_baslik', 'Arama başlığı', 'metin', ['m' => '_moxdop_seo_title', 'say' => 60, 'duz' => 1]),
        b1t_alan('seo_metin', 'Arama açıklaması', 'uzun', ['m' => '_moxdop_seo_description', 'r' => 2, 'say' => 155, 'duz' => 1]),
    ]];
}

/** Site düzenle ekranları: anahtar => [ad, dile bağlı mı, kutular] */
function b1t_ayar_ekranlari(): array
{
    $baglanti = ['ekle' => 'Bağlantı ekle', 'baslik' => 'yazi', 'alt' => [b1t_alan('yazi', 'Yazı', 'metin', ['g' => 6]), b1t_link_alani('link', 'Gideceği sayfa')]];

    return [
        'firma' => ['Firma bilgileri', false, [
            'iletisim' => ['b' => 'İletişim', 'y' => 'Bu bilgiler sitenin her yerinde kullanılır; burada değişince bütün sayfalarda değişir.', 'a' => [
                b1t_alan('marka', 'Logonun yanındaki ad', 'metin', ['g' => 12, 'duz' => 1]), b1t_alan('logo', 'Üst bölümdeki logo (koyu zeminde durur)', 'gorsel', ['g' => 6, 'koyu' => 1]), b1t_alan('logo_acik', 'Açık zemin logosu (arama sonuçları için)', 'gorsel', ['g' => 6]),
                b1t_alan('telefon', 'Telefon', 'metin', ['g' => 6, 'duz' => 1]), b1t_alan('eposta', 'Sitede görünen e-posta', 'metin', ['g' => 6, 'duz' => 1]),
                b1t_alan('adres1', 'Adresin ilk satırı', 'metin', ['g' => 6, 'duz' => 1]), b1t_alan('adres2', 'Adresin ikinci satırı', 'metin', ['g' => 6, 'duz' => 1]),
                b1t_alan('yol', 'Google Haritalar bağlantısı', 'adres'),
            ]],
            'form' => ['b' => 'Formların gideceği adresler', 'y' => 'Birden çok adresi virgülle ayırın. Bu adresler sitede görünmez.', 'a' => [
                b1t_alan('alici_iletisim', 'İletişim formu', 'metin', ['g' => 6, 'duz' => 1]), b1t_alan('alici_kariyer', 'Kariyer başvuruları', 'metin', ['g' => 6, 'duz' => 1]),
                b1t_alan('gonderen', 'Gönderen adresi', 'metin', ['g' => 6, 'y' => 'Sitenin kendi alan adından bir adres olmalı, yoksa e-postalar istenmeyen klasörüne düşer.', 'duz' => 1]),
            ]],
            'kapasite' => ['b' => 'Üretim alanı ve kataloglar', 'y' => 'Üretim alanını metinlerin içine {tesis alanı} yazarak koyabilirsiniz.', 'a' => [
                b1t_alan('alan_en', 'Üretim alanı, İngilizce', 'metin', ['g' => 6, 'duz' => 1]), b1t_alan('alan_tr', 'Üretim alanı, Türkçe', 'metin', ['g' => 6, 'duz' => 1]),
                b1t_alan('katalog_en', 'Katalog, İngilizce', 'belge', ['g' => 6]), b1t_alan('katalog_tr', 'Katalog, Türkçe', 'belge', ['g' => 6]),
            ]],
            'sosyal' => ['b' => 'Sosyal medya', 'y' => 'Boş bırakılan hesap sitede görünmez.', 'a' => [
                b1t_alan('linkedin', 'LinkedIn', 'adres', ['g' => 6]), b1t_alan('instagram', 'Instagram', 'adres', ['g' => 6]),
                b1t_alan('youtube', 'YouTube', 'adres', ['g' => 6]), b1t_alan('x', 'X', 'adres', ['g' => 6]), b1t_alan('facebook', 'Facebook', 'adres', ['g' => 6]),
                b1t_alan('paylas', 'Sayfa paylaşılınca görünen fotoğraf', 'gorsel', ['g' => 6]),
            ]],
        ]],
        'ust-alt' => ['Üst ve alt bölüm', true, [
            'ust' => ['b' => 'Üst bölüm', 'y' => 'Menü bağlantıları Görünüm, Menüler ekranından düzenlenir.', 'a' => [b1t_alan('dugme', 'Düğme', 'metin', ['g' => 6]), b1t_link_alani('dugmel', 'Gideceği sayfa')]],
            'alt' => ['b' => 'Alt bölüm', 'a' => [
                b1t_alan('soz', 'Büyük cümle', 'uzun', ['r' => 2]),
                b1t_alan('u_baslik', 'İlk sütunun başlığı'), b1t_alan('u_liste', 'İlk sütunun bağlantıları', 'liste', $baglanti),
                b1t_alan('k_baslik', 'İkinci sütunun başlığı'), b1t_alan('k_liste', 'İkinci sütunun bağlantıları', 'liste', $baglanti),
                b1t_alan('i_baslik', 'İletişim sütununun başlığı', 'metin', ['g' => 6]), b1t_alan('dev', 'Alttaki dev yazı', 'metin', ['g' => 6]),
                b1t_alan('hak', 'En alttaki satır', 'uzun', ['r' => 2]),
                b1t_alan('hakl', 'Sağdaki bağlantı', 'metin', ['g' => 6]), b1t_link_alani('hakll', 'Gideceği sayfa'),
            ]],
        ]],
        'urunler' => ['Ürünler sayfası', true, [
            'acilis' => ['b' => 'Sayfa başı', 'a' => [
                b1t_alan('pu_ust', 'Küçük üst yazı', 'metin', ['g' => 4]), b1t_alan('pu_baslik', 'Büyük başlık', 'metin', ['g' => 8]),
                b1t_alan('pu_metin', 'Başlığın altındaki cümle', 'uzun', ['r' => 2]),
                b1t_alan('pu_gorsel', 'Arka plan fotoğrafı', 'gorsel', ['g' => 6, 'enaz' => 1600]), b1t_alan('pu_katalog', 'Katalog düğmesi', 'metin', ['g' => 6]),
            ]],
            'kartlar' => ['b' => 'Ürün kartları', 'a' => [b1t_alan('pu_kartlar', 'Kartlar', 'liste', ['ekle' => 'Kart ekle', 'baslik' => 'baslik', 'alt' => b1t_kart_alanlari()])]],
            'kategori' => ['b' => 'Kategori sayfalarının ortak düğmeleri', 'y' => 'Her kategorinin başlığı, fotoğrafı, tablosu ve fotoğraf şeridi Ürünler, Ürün kategorileri bölümünde kendi sayfasından düzenlenir.', 'a' => [
                b1t_alan('ka_ust', 'Küçük üst yazı', 'metin', ['g' => 6]), b1t_alan('ka_katalog', 'Katalog düğmesi', 'metin', ['g' => 6]),
                b1t_alan('ka_dugmeler', 'Sayfa düğmeleri', 'liste', $baglanti),
            ]],
        ]],
        'ortak' => ['Ortak yazılar', true, [
            'kurulus' => ['b' => 'Kuruluş yazısı', 'y' => 'Kurumsal, Misyon ve Vizyon, Haberler, Ürünler ve kategori sayfalarının sonunda görünür.', 'a' => [
                b1t_alan('ku_ust', 'Küçük üst yazı', 'metin', ['g' => 4]), b1t_alan('ku_baslik', 'Başlık', 'metin', ['g' => 8]), b1t_alan('ku_metin', 'Metin', 'uzun', ['r' => 5]),
            ]],
            'haber' => ['b' => 'Haber yazıları', 'a' => [
                b1t_alan('h_etiket', 'Haber etiketi', 'metin', ['g' => 4]), b1t_alan('h_devam', 'Devam bağlantısı', 'metin', ['g' => 4]), b1t_alan('h_hepsi', 'Bütün haberler düğmesi', 'metin', ['g' => 4]),
                b1t_alan('h_son', 'Son haberler başlığı', 'metin', ['g' => 4]), b1t_alan('h_once', 'Önceki', 'metin', ['g' => 4]), b1t_alan('h_sonra', 'Sonraki', 'metin', ['g' => 4]),
                b1t_alan('h_yok', 'Haber yokken çıkan yazı'),
            ]],
            'form' => ['b' => 'Form uyarıları', 'a' => [
                b1t_alan('fu_zorunlu', 'Zorunlu alan boşsa', 'metin', ['g' => 6, 'duz' => 1]), b1t_alan('fu_onay', 'Onay verilmediyse', 'metin', ['g' => 6, 'duz' => 1]),
                b1t_alan('fu_eposta', 'E-posta hatalıysa', 'metin', ['g' => 6, 'duz' => 1]), b1t_alan('fu_telefon', 'Telefon hatalıysa', 'metin', ['g' => 6, 'duz' => 1]),
                b1t_alan('fu_tur', 'Dosya türü uymuyorsa', 'metin', ['g' => 6, 'duz' => 1]), b1t_alan('fu_boyut', 'Dosya büyükse', 'metin', ['g' => 6, 'duz' => 1]),
                b1t_alan('fu_sec', 'Dosya seçme düğmesi', 'metin', ['g' => 6, 'duz' => 1]), b1t_alan('fu_bekle', 'Gönderilirken', 'metin', ['g' => 6, 'duz' => 1]),
            ]],
            'yok' => ['b' => 'Sayfa bulunamadı ekranı', 'a' => [
                b1t_alan('y_ust', 'Küçük üst yazı', 'metin', ['g' => 4]), b1t_alan('y_baslik', 'Büyük başlık', 'metin', ['g' => 8]), b1t_alan('y_metin', 'Metin', 'uzun', ['r' => 2]),
                b1t_alan('y_d1', 'Kırmızı düğme', 'metin', ['g' => 6]), b1t_link_alani('y_d1l', 'Gideceği sayfa'),
                b1t_alan('y_d2', 'Çizgili düğme', 'metin', ['g' => 6]), b1t_link_alani('y_d2l', 'Gideceği sayfa'),
                b1t_alan('y_gorsel', 'Arka plan fotoğrafı', 'gorsel', ['enaz' => 1600]),
            ]],
            'arama' => ['b' => 'Site içi arama ekranı', 'a' => [
                b1t_alan('ar_baslik', 'Başlık', 'metin', ['g' => 6]), b1t_alan('ar_dugme', 'Düğme', 'metin', ['g' => 6]), b1t_alan('ar_ipucu', 'Kutunun içindeki soluk yazı', 'metin', ['g' => 6]), b1t_alan('ar_yok', 'Sonuç yoksa', 'metin', ['g' => 6]),
            ]],
        ]],
        'arama' => ['Arama motorları', true, [
            'arama' => ['b' => 'Ürünler sayfası', 'y' => 'Öteki sayfaların ve kategorilerin arama başlığı ile açıklaması kendi düzenleme ekranlarının sonundadır.', 'a' => [
                b1t_alan('seo_urunler_b', 'Arama başlığı', 'metin', ['say' => 60, 'duz' => 1]), b1t_alan('seo_urunler', 'Arama açıklaması', 'uzun', ['r' => 2, 'say' => 155, 'duz' => 1]),
            ]],
        ]],
        'renk' => ['Renkler', false, [
            'renk' => ['b' => 'Site renkleri', 'a' => [
                b1t_alan('ana', 'Kırmızı: düğme, ok ve çizgiler', 'renk', ['g' => 6]), b1t_alan('koyu', 'Koyu zemin ve başlık yazısı', 'renk', ['g' => 6]),
                b1t_alan('koyu2', 'Koyu bölümdeki kartlar', 'renk', ['g' => 6]), b1t_alan('soluk', 'Açıklama yazıları', 'renk', ['g' => 6]),
                b1t_alan('cizgi', 'İnce çizgiler', 'renk', ['g' => 6]), b1t_alan('zemin', 'Sayfa zemini', 'renk', ['g' => 6]),
            ]],
        ]],
    ];
}

/** Ekranın değerlerinin durduğu ayar kaydı */
function b1t_ayar_kaydi(string $ekran, string $dil): string
{
    return $ekran === 'renk' ? 'b1t_renk' : ($dil === '' ? 'b1t_ayar' : 'b1t_ayar_'.$dil);
}

/** Ekranın temayla gelen değerleri */
function b1t_ayar_ilk(string $ekran, string $dil): array
{
    return $ekran === 'renk' ? b1t_renk_ilk() : ($dil === '' ? b1t_firma_ilk() : (array) (b1t_ilk($dil)['ayar'] ?? []));
}
