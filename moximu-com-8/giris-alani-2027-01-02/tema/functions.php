<?php
defined('ABSPATH') || exit;

define('MX_DIR', get_template_directory());
define('MX_URI', get_template_directory_uri());
define('MX_VER', '8.3.0');

foreach (['ayar', 'veri', 'kurulum', 'fiyat', 'parca', 'yazi', 'sayfa', 'blok', 'arac', 'sehir', 'talep', 'hesap', 'vitrin', 'sema', 'seo', 'olcum', 'hiz', 'partner', 'uc'] as $mx_dosya) {
    require MX_DIR.'/inc/'.$mx_dosya.'.php';
}
if (is_file(MX_DIR.'/inc/yama.php')) {
    require MX_DIR.'/inc/yama.php';
}
