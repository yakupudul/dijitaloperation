<?php
/* Template Name: Kurumsal */
defined('ABSPATH') || exit;
get_header();
b1t_sayfa_acilisi((int) get_queried_object_id(), ['sinif' => 'acilis-orta']);
b1t_kurumsal_kartlari('', true);
b1t_kurulus();
get_footer();
