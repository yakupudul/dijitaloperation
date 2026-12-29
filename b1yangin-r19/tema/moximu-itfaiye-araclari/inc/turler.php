<?php
defined('ABSPATH') || exit;

add_action('init', function () {
    register_taxonomy('product_category', ['product'], [
        'labels' => [
            'name' => 'Ürün kategorileri', 'singular_name' => 'Ürün kategorisi', 'menu_name' => 'Ürün kategorileri',
            'all_items' => 'Bütün kategoriler', 'edit_item' => 'Kategori sayfasını düzenle', 'view_item' => 'Sayfayı gör',
            'update_item' => 'Güncelle', 'add_new_item' => 'Yeni kategori ekle', 'new_item_name' => 'Yeni kategorinin adı',
            'parent_item' => 'Üst kategori', 'parent_item_colon' => 'Üst kategori:', 'search_items' => 'Kategori ara',
            'not_found' => 'Kategori bulunamadı.', 'back_to_items' => 'Kategorilere dön',
            'name_field_description' => 'Menüde, kartlarda ve sayfa başında görünen ad.',
            'slug_field_description' => 'Sayfanın adresi. Yayındaki sayfada değiştirmeyin, eski bağlantılar ve arama sonuçları bozulur.',
            'parent_field_description' => 'Kategorinin bağlı olduğu ana grup.',
            'desc_field_description' => 'Boş bırakılabilir. Yazılırsa teknik tablonun üstünde paragraf olarak görünür.',
        ],
        'public' => true, 'hierarchical' => true, 'show_admin_column' => true, 'show_in_rest' => true, 'show_tagcloud' => false,
        'rewrite' => ['slug' => 'product-category', 'with_front' => false, 'hierarchical' => true],
    ]);
    register_post_type('product', [
        'labels' => [
            'name' => 'Ürünler', 'singular_name' => 'Ürün', 'menu_name' => 'Ürünler', 'add_new' => 'Yeni ekle', 'add_new_item' => 'Yeni ürün ekle',
            'edit_item' => 'Ürünü düzenle', 'new_item' => 'Yeni ürün', 'view_item' => 'Ürünü gör', 'view_items' => 'Ürünleri gör', 'search_items' => 'Ürün ara',
            'not_found' => 'Ürün bulunamadı.', 'not_found_in_trash' => 'Çöpte ürün yok.', 'all_items' => 'Bütün ürünler', 'featured_image' => 'Ürün fotoğrafı',
            'set_featured_image' => 'Ürün fotoğrafı seç', 'remove_featured_image' => 'Ürün fotoğrafını kaldır',
        ],
        'public' => true, 'has_archive' => 'products', 'hierarchical' => false, 'show_in_rest' => true, 'menu_position' => 21, 'menu_icon' => 'dashicons-car',
        'supports' => ['title', 'editor', 'thumbnail', 'excerpt', 'custom-fields', 'page-attributes', 'revisions'],
        'taxonomies' => ['product_category'],
        'rewrite' => ['slug' => 'products', 'with_front' => false, 'feeds' => false],
    ]);
}, 4);

/** Ürünler ve kategorileri iki dillidir. */
add_filter('pll_get_post_types', function ($l) {
    return $l + ['product' => 'product'];
});
add_filter('pll_get_taxonomies', function ($l) {
    return $l + ['product_category' => 'product_category'];
});

/** Yazılar bu sitede haberlerdir. */
add_filter('post_type_labels_post', function ($e) {
    foreach (['name' => 'Haberler', 'singular_name' => 'Haber', 'add_new' => 'Yeni ekle', 'add_new_item' => 'Yeni haber ekle', 'edit_item' => 'Haberi düzenle', 'new_item' => 'Yeni haber', 'view_item' => 'Haberi gör', 'view_items' => 'Haberleri gör', 'search_items' => 'Haber ara', 'not_found' => 'Haber bulunamadı.', 'not_found_in_trash' => 'Çöpte haber yok.', 'all_items' => 'Bütün haberler', 'menu_name' => 'Haberler', 'name_admin_bar' => 'Haber', 'featured_image' => 'Liste görseli (fotoğraf ya da fuar logosu)', 'set_featured_image' => 'Görsel seç', 'remove_featured_image' => 'Görseli kaldır'] as $k => $v) {
        $e->$k = $v;
    }

    return $e;
});
add_action('admin_menu', function () {
    global $menu;
    foreach ((array) $menu as $i => $m) {
        if (($m[2] ?? '') === 'edit.php') {
            $menu[$i][6] = 'dashicons-megaphone';
        }
    }
}, 99);

/** Kaydın hangi sayfa türü olduğu: şablon seçiliyse o, değilse sayfa adresi belirler. */
function b1t_tur($yazi = null): string
{
    $yazi = get_post($yazi ?: get_queried_object_id());
    if (! $yazi) {
        return '';
    }
    if ($yazi->post_type === 'post') {
        return 'yazi';
    }
    if ($yazi->post_type === 'product') {
        return 'urun';
    }
    if ($yazi->post_type !== 'page') {
        return '';
    }
    if (preg_match('/^sablon-([a-z]+)\.php$/', (string) get_post_meta($yazi->ID, '_wp_page_template', true), $m)) {
        return $m[1];
    }
    if (b1t_ayni_sayfa((int) get_option('page_on_front'), $yazi->ID)) {
        return 'ana';
    }
    if (b1t_ayni_sayfa((int) get_option('page_for_posts'), $yazi->ID)) {
        return 'haberler';
    }
    $yer = ['company' => 'kurumsal', 'kurumsal' => 'kurumsal', 'about-us' => 'hakkimizda', 'hakkimizda' => 'hakkimizda', 'mission-vision' => 'misyon', 'misyon-ve-vizyon' => 'misyon', 'careers' => 'kariyer', 'kariyer' => 'kariyer', 'contact-us' => 'iletisim', 'iletisim' => 'iletisim', 'kvkk' => 'kvkk', 'kvkk-tr' => 'kvkk'];

    return $yer[$yazi->post_name] ?? 'sade';
}

/** Sayfa, verilen sayfanın kendisi ya da öteki dildeki karşılığı mı? */
function b1t_ayni_sayfa(int $a, int $b): bool
{
    if (! $a || ! $b) {
        return false;
    }
    if ($a === $b) {
        return true;
    }

    return function_exists('pll_get_post_translations') && in_array($b, array_map('intval', pll_get_post_translations($a)), true);
}

/** Sayfa türünün şablon dosyası seçilir. */
add_filter('template_include', function ($dosya) {
    if (! is_page()) {
        return $dosya;
    }
    $tur = b1t_tur(get_queried_object_id());
    $aday = $tur === 'ana' ? 'front-page.php' : ($tur === 'sade' ? 'page.php' : 'sablon-'.$tur.'.php');

    return is_file(B1T_YOL.'/'.$aday) ? B1T_YOL.'/'.$aday : $dosya;
}, 5);
