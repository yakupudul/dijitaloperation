<?php if (! defined('ABSPATH')) { exit; } wp_enqueue_style('mxp-foto', MXP_URI . '/assets/foto.css', ['mxp-site'], (string) filemtime(MXP_DIR . '/assets/foto.css')); ?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<?php mxp_part('sprite'); mxp_part('header'); ?>
