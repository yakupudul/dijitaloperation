<?php
defined('ABSPATH') || exit;

add_action('after_setup_theme', function () {
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('html5', ['search-form', 'gallery', 'caption', 'style', 'script']);
    add_theme_support('responsive-embeds');
    add_theme_support('custom-logo', ['height' => 120, 'width' => 120, 'flex-height' => true, 'flex-width' => true]);
    add_editor_style('varlik/css/duzenleyici.css');
    remove_theme_support('core-block-patterns');
    remove_theme_support('widgets-block-editor');
    register_nav_menus(['ust' => 'Üst menü']);
    load_theme_textdomain('moximu-itfaiye-araclari');
});

function b1t_surum(string $yol): string
{
    $dosya = B1T_YOL.'/'.$yol;

    return is_file($dosya) ? (string) filemtime($dosya) : '1';
}

add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style('b1t-site', B1T_URL.'/varlik/css/site.css', [], b1t_surum('varlik/css/site.css'));
    if ($renk = b1t_renk_css()) {
        wp_add_inline_style('b1t-site', $renk);
    }
    wp_enqueue_script('b1t-site', B1T_URL.'/varlik/js/site.js', [], b1t_surum('varlik/js/site.js'), ['in_footer' => true, 'strategy' => 'defer']);
    foreach (['wp-block-library', 'wp-block-library-theme', 'global-styles', 'classic-theme-styles'] as $ad) {
        wp_dequeue_style($ad);
    }
}, 100);

/** Yazı tipi dosyaları sayfa açılırken hemen istenir. */
add_action('wp_head', function () {
    foreach (['latin', 'latin-ext'] as $p) {
        echo '<link rel="preload" href="'.esc_url(B1T_URL.'/varlik/yazitipi/figtree-'.$p.'.woff2').'" as="font" type="font/woff2" crossorigin>'."\n";
    }
    echo '<meta name="theme-color" content="'.esc_attr(b1t_renk('koyu')).'">'."\n";
}, 3);

add_action('init', function () {
    remove_action('wp_enqueue_scripts', 'wp_enqueue_global_styles');
    remove_action('wp_footer', 'wp_enqueue_global_styles', 1);
    remove_action('wp_head', 'wp_print_auto_sizes_contain_css_fix', 1);
    remove_action('wp_head', 'print_emoji_detection_script', 7);
    remove_action('wp_print_styles', 'print_emoji_styles');
    remove_action('admin_print_scripts', 'print_emoji_detection_script');
    remove_action('admin_print_styles', 'print_emoji_styles');
    remove_action('wp_head', 'wp_generator');
    remove_action('wp_head', 'rsd_link');
    remove_action('wp_head', 'wlwmanifest_link');
    remove_action('wp_head', 'wp_shortlink_wp_head', 10);
    remove_action('template_redirect', 'wp_shortlink_header', 11);
    remove_action('wp_head', 'rest_output_link_wp_head', 10);
    remove_action('template_redirect', 'rest_output_link_header', 11);
    remove_action('wp_head', 'wp_oembed_add_discovery_links');
    remove_action('wp_head', 'feed_links_extra', 3);
    remove_filter('the_content_feed', 'wp_staticize_emoji');
    remove_filter('comment_text_rss', 'wp_staticize_emoji');
    remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
});
add_filter('the_generator', '__return_empty_string');
add_filter('emoji_svg_url', '__return_false');
add_filter('wp_img_tag_add_auto_sizes', '__return_false');
add_filter('wp_speculation_rules_configuration', '__return_null');

/** Sayfa, haber ve ürünler klasik ekranda düzenlenir. */
add_filter('use_block_editor_for_post_type', function ($ac, $tur) {
    return in_array($tur, ['page', 'post', 'product'], true) ? false : $ac;
}, 20, 2);
add_filter('use_widgets_block_editor', '__return_false');

/** Yorumlar kapalı. */
add_filter('comments_open', '__return_false', 20);
add_filter('pings_open', '__return_false', 20);
add_filter('comments_array', '__return_empty_array', 20);
add_action('init', function () {
    foreach (['post', 'page', 'product'] as $tur) {
        remove_post_type_support($tur, 'comments');
        remove_post_type_support($tur, 'trackbacks');
    }
}, 30);
add_action('admin_menu', function () {
    remove_menu_page('edit-comments.php');
    remove_submenu_page('options-general.php', 'options-discussion.php');
});
add_action('wp_before_admin_bar_render', function () {
    global $wp_admin_bar;
    $wp_admin_bar->remove_menu('comments');
    $wp_admin_bar->remove_menu('wp-logo');
});

/** Kullanıcı adları dışarıya verilmez. */
add_filter('rest_endpoints', function ($uclar) {
    if (! is_user_logged_in()) {
        foreach (array_keys($uclar) as $uc) {
            if (preg_match('#^/wp/v2/users(/|$)#', $uc)) {
                unset($uclar[$uc]);
            }
        }
    }

    return $uclar;
});
add_filter('oembed_response_data', function ($veri) {
    unset($veri['author_url']);
    $veri['author_name'] = get_bloginfo('name');

    return $veri;
});
add_filter('the_author', function ($ad) {
    return is_feed() ? get_bloginfo('name') : $ad;
});
add_filter('xmlrpc_enabled', '__return_false');

/** Haber listesi sayfa başına 12 kayıt gösterir. */
add_action('pre_get_posts', function ($s) {
    if (! is_admin() && $s->is_main_query() && $s->is_home()) {
        $s->set('posts_per_page', 12);
    }
    if (! is_admin() && $s->is_main_query() && $s->is_search() && ! $s->get('post_type')) {
        $s->set('post_type', ['page', 'post', 'product']);
        $s->set('posts_per_page', 20);
    }
});

/** Metindeki fotoğraf galerisi: her fotoğraf kendi oranında, sütun düzeninde. */
add_filter('post_gallery', function ($cikti, $o) {
    $ids = array_filter(array_map('absint', explode(',', (string) ($o['include'] ?? $o['ids'] ?? ''))));
    if (! $ids || is_feed()) {
        return $cikti;
    }
    $h = '';
    foreach ($ids as $id) {
        if ($g = b1t_gorsel($id, '(max-width:600px) 100vw, 33vw')) {
            $yazi = wp_get_attachment_caption($id);
            $h .= '<figure>'.$g.($yazi ? '<figcaption>'.esc_html($yazi).'</figcaption>' : '').'</figure>';
        }
    }

    return $h === '' ? $cikti : '<div class="b1-galeri">'.$h.'</div>';
}, 10, 2);
