<?php
defined('ABSPATH') || exit;

define('B1T_YOL', get_template_directory());
define('B1T_URL', get_template_directory_uri());

foreach (['temel', 'turler', 'veri', 'tanimlar', 'dil', 'simgeler', 'parcalar', 'form', 'seo', 'yonlendirme', 'kurulum'] as $b1t_dosya) {
    require B1T_YOL.'/inc/'.$b1t_dosya.'.php';
}
if (is_admin()) {
    foreach (['alanlar', 'ekranlar', 'ayarlar', 'kayitlar'] as $b1t_dosya) {
        require B1T_YOL.'/inc/'.$b1t_dosya.'.php';
    }
}
unset($b1t_dosya);
