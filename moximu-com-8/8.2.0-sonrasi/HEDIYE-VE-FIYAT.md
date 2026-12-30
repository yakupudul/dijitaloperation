# 31 Aralık 2026: 6 aylık pakette web sitesi hediyesi (2027) ve fiyatların tek yerden gelmesi

moximu.com (tema moximu-klinik 8.2.0 üstüne):
- parca/fiyatlar.php, assets/site.js: hesaplayıcı siteyi yalnız SEO + İşletme Profili (ya da onu içeren planlarda) ve 6 aylık seçimde hediye gösterir.
- inc/fiyat.php, inc/ayar.php: kampanya bitince bant kendiliğinden "2027 boyunca" yazısına geçer. Bitiş günü Moximu ayarları > Kampanya.
- inc/vitrin.php: /wp-json/moximu/v1/vitrin yanıtında "fiyatlar" alanı (ham tutarlar).

hesap.moximu.com (tema moximu-hesap 1.6.0):
- inc/urunler.php: aylık hizmet listesi fiyatları moximu.com'dan okur (mx_moximu_fiyatlar, bir saat saklanır, ulaşılamazsa son okunan değer). Yalnız değişen iki işlev bu klasörde: hesap-moximu-com/inc/urunler-fiyat-parcasi.php.
- Denetim fiyatları WooCommerce ürünlerinden gelir (27 mevzuat, 28 denetim, 29 çok şubeli, 36 dijital performans).

Hizmet fiyatı değişince: moximu.com > Moximu ayarları > Fiyatlar. Başka yere yazmaya gerek yoktur.
