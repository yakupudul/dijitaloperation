<?php
defined('ABSPATH') || exit;

/** Ürün kategorilerinde ve ürün listesinde öteki dilin karşılığı her zaman gösterilir. */
add_filter('pll_hide_archive_translation_url', '__return_false');

/** Sayfanın öteki dildeki karşılığı; yoksa o dilin ana sayfası */
function b1t_oteki_dil(): array
{
    if (! function_exists('pll_the_languages')) {
        return [];
    }
    foreach ((array) pll_the_languages(['raw' => 1, 'hide_if_empty' => 0, 'hide_if_no_translation' => 0]) as $d) {
        if (is_array($d) && empty($d['current_lang'])) {
            return ['kod' => strtolower((string) $d['slug']), 'ad' => (string) $d['name'], 'url' => (string) $d['url']];
        }
    }

    return [];
}

function b1t_ana_sayfa(): string
{
    return function_exists('pll_home_url') ? (string) pll_home_url() : home_url('/');
}

/** Görselin iki dilde açıklaması: Türkçe sayfada Türkçe olan, yoksa ortak alt metin */
function b1t_alt(int $id): string
{
    $tr = b1t_dil() === 'tr' ? trim((string) get_post_meta($id, '_b1t_alt_tr', true)) : '';

    return $tr !== '' ? $tr : trim((string) get_post_meta($id, '_wp_attachment_image_alt', true));
}
add_filter('wp_get_attachment_image_attributes', function ($o, $ek) {
    if (! is_admin() && b1t_dil() === 'tr' && ($tr = trim((string) get_post_meta($ek->ID, '_b1t_alt_tr', true))) !== '') {
        $o['alt'] = $tr;
    }

    return $o;
}, 10, 2);
