<?php
use JaamStore\UI\Icons;
$slides = $args['slides'] ?? [];
$banners = array_slice($args['banners'] ?? [],0,2);
if (!$slides && !$banners) return;
?>
<section class="showcase" aria-label="ویترین فروشگاه">
<?php if ($slides): ?>
<div data-slider tabindex="0" aria-label="پیشنهادهای فروشگاه" aria-roledescription="اسلایدر">
<?php foreach ($slides as $i=>$slide):
    $art = sanitize_html_class(pathinfo((string)wp_parse_url($slide['image'] ?? '',PHP_URL_PATH),PATHINFO_FILENAME)); ?>
<div class="main-banner slide-<?php echo esc_attr($art); ?>" data-slide <?php if ($i) echo 'hidden'; ?> style="background-color:<?php echo esc_attr(sanitize_hex_color($slide['background'] ?? '') ?: ''); ?>">
    <?php if (!empty($slide['image'])): ?><img class="studio" alt="" src="<?php echo esc_url($slide['image']); ?>" <?php echo $i ? 'loading="lazy"' : 'fetchpriority="high"'; ?>><?php endif; ?>
    <div class="hero-copy"><?php echo Icons::get($slide['icon'] ?? '',42,['class'=>'apple-mark']); ?>
        <h1><?php echo esc_html($slide['title']); ?></h1><p><?php echo esc_html($slide['subtitle'] ?? ''); ?></p>
        <?php if (!empty($slide['url'])): ?><a class="button dark" href="<?php echo esc_url($slide['url']); ?>"><?php echo esc_html(($slide['button'] ?? '') ?: 'مشاهده'), Icons::get('arrow-left'); ?></a><?php endif; ?>
    </div>
</div>
<?php endforeach; if (count($slides)>1): ?>
<div class="slide-arrows"><button data-step="-1" aria-label="قبلی"><?php echo Icons::get('chevron-right'); ?></button><button data-step="1" aria-label="بعدی"><?php echo Icons::get('chevron-left'); ?></button></div>
<div class="slide-dots"><?php foreach ($slides as $i=>$slide): ?><button data-dot="<?php echo (int)$i; ?>" aria-label="<?php echo esc_attr($slide['title']); ?>" aria-current="<?php echo $i?'false':'true'; ?>"><span></span></button><?php endforeach; ?></div>
<?php endif; ?>
</div>
<?php endif; if ($banners): ?>
<div class="side-banners">
<?php foreach ($banners as $i=>$b): ?>
<a class="ad <?php echo $i?'ad-watch':'ad-audio'; ?>" <?php if (!empty($b['url'])) echo 'href="',esc_url($b['url']),'"'; ?>>
<div class="ad-image"><?php if (!empty($b['image'])): ?><img src="<?php echo esc_url($b['image']); ?>" alt=""><?php endif; ?></div>
<div class="ad-text"><h2><b class="wide-label"><?php echo esc_html($b['title']); ?></b><b class="small-label"><?php echo esc_html(($b['mobile'] ?? '') ?: $b['title']); ?></b></h2><span><?php echo esc_html(($b['button'] ?? '') ?: 'مشاهده'),Icons::get('arrow-left'); ?></span></div></a>
<?php endforeach; ?></div><?php endif; ?>
</section>
