<?php
defined('ABSPATH') || exit;
$id = (int) get_queried_object_id();
get_header();
b1t_sayfa_acilisi($id, ['sinif' => 'acilis-kisa']);
while (have_posts()) {
    the_post();
    if (trim(get_the_content()) !== '') { ?>
<section class="yazi"><div class="yazi-ic metin"><?php the_content(); ?></div></section>
<?php }
}
b1t_kurulus();
get_footer();
