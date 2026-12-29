<?php
defined('ABSPATH') || exit;
get_header();
b1t_acilis([
    'sinif' => 'acilis-yok', 'ust' => b1t_o('y_ust'), 'baslik' => b1t_o('y_baslik'), 'metin' => b1t_o('y_metin'), 'gorsel' => b1t_o('y_gorsel'),
    'dugmeler' => b1t_dugme(b1t_o('y_d1'), b1t_o('y_d1l')).b1t_dugme(b1t_o('y_d2'), b1t_o('y_d2l'), 'acik'),
]);
get_footer();
