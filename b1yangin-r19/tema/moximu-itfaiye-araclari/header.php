<?php defined('ABSPATH') || exit; ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script>document.documentElement.className+=' js';addEventListener('load',function(){window.b1hazir||document.documentElement.classList.remove('js')})</script>
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="atla" href="#icerik"><?php echo esc_html(b1t_sec('Skip to content', 'İçeriğe geç')); ?></a>
<header class="ust" id="ust">
<div class="ust-ic">
<a class="marka" href="<?php echo esc_url(b1t_ana_sayfa()); ?>"<?php echo is_front_page() ? ' aria-current="page"' : ''; ?>><?php echo b1t_gorsel((int) b1t_f('logo'), '58px', ['loading' => '', 'alt' => '', 'class' => 'marka-logo']); ?><span><?php echo esc_html((string) b1t_f('marka')); ?></span></a>
<nav class="menu" id="menu" aria-label="<?php echo esc_attr(b1t_sec('Main menu', 'Ana menü')); ?>">
<?php b1t_menu(); ?>
<?php echo b1t_dugme(b1t_o('dugme'), b1t_o('dugmel'), 'ana', '', ' data-menu-dugme'); ?>
</nav>
<div class="ust-sag">
<?php if ($d = b1t_oteki_dil()) { ?>
<a class="dil" href="<?php echo esc_url($d['url']); ?>" hreflang="<?php echo esc_attr($d['kod']); ?>" lang="<?php echo esc_attr($d['kod']); ?>" aria-label="<?php echo esc_attr($d['ad']); ?>"><?php echo esc_html(strtoupper($d['kod'])); ?></a>
<?php } ?>
<?php echo b1t_dugme(b1t_o('dugme'), b1t_o('dugmel'), 'acik', '', ' data-ust-dugme'); ?>
<button type="button" class="menu-ac" aria-expanded="false" aria-controls="menu" aria-label="<?php echo esc_attr(b1t_sec('Menu', 'Menü')); ?>"><i></i><i></i><i></i></button>
</div>
</div>
</header>
<main id="icerik">
