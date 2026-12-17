<?php
use JaamStore\Navigation\MegaMenuResolver as Nav;
use JaamStore\UI\Icons;
use JaamStore\Admin\ThemeOptions\StudioPresets as Art;
$slides=$args['hero']['enabled']?$args['hero']['slides']:[];
$side=$args['banners'];
$shop=Nav::route('shop'); ?>
<section class="showcase">
<?php if($slides): ?><div class="main-banner" tabindex="0" aria-label="<?php esc_attr_e( 'ویترین', 'jaamstore' ); ?>">
<?php foreach($slides as $i=>$slide): ?>
<div class="slide-<?php echo esc_attr(sanitize_html_class(pathinfo($slide['image'],PATHINFO_FILENAME))); ?>" data-slide <?php if($i) echo 'hidden'; ?> style="background:<?php echo esc_attr($slide['color']); ?>">
<?php if($slide['image']): ?><img class="studio" src="<?php echo esc_url(Art::url($slide['image'])); ?>" alt=""><?php endif; ?>
<div class="hero-copy"><?php echo Icons::get($slide['icon'],36); ?><h1><?php echo esc_html($slide['title']); ?></h1><p><?php echo esc_html($slide['subtitle']); ?></p>
<a class="button dark" href="<?php echo esc_url($slide['url'] ?: ($slide['icon']==='arrow-right-left'?Nav::route('compare'):$shop)); ?>"><?php echo esc_html($slide['button']),Icons::get('arrow-left'); ?></a></div></div>
<?php endforeach; if(count($slides)>1): ?>
<div class="slide-dots"><?php foreach($slides as $i=>$slide): ?><button aria-current="<?php echo $i?'false':'true'; ?>" aria-label="<?php echo esc_attr($slide['title']); ?>"><span></span></button><?php endforeach; ?></div>
<div class="slide-arrows"><button aria-label="<?php esc_attr_e( 'قبلی', 'jaamstore' ); ?>"><?php echo Icons::get('chevron-right'); ?></button><button aria-label="<?php esc_attr_e( 'بعدی', 'jaamstore' ); ?>"><?php echo Icons::get('chevron-left'); ?></button></div>
<?php endif; ?></div><?php endif; if($side['enabled']): ?>
<div class="side-banners"><?php foreach(['top'=>'audio','bottom'=>'watch'] as $key=>$style): $ad=$side[$key]; ?>
<a class="ad ad-<?php echo $style; ?>" href="<?php echo esc_url($ad['url'] ?: $shop); ?>" style="background:<?php echo esc_attr($ad['color']); ?>"><div class="ad-text"><h2><span class="jaam-wide"><?php echo esc_html($ad['title']); ?></span><span class="jaam-small"><?php echo esc_html($ad['mobile'] ?: $ad['title']); ?></span></h2><span><?php esc_html_e( 'مشاهده', 'jaamstore' ); ?> <?php echo Icons::get('arrow-left'); ?></span></div>
<?php if($ad['image']): ?><div class="ad-image"><img src="<?php echo esc_url(Art::url($ad['image'])); ?>" alt=""></div><?php endif; ?></a>
<?php endforeach; ?></div><?php endif; ?></section>
