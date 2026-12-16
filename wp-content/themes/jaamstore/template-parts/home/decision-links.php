<section class="decision-links">
<?php foreach (array_slice($args,0,2) as $i=>$item): if (empty($item['url'])) continue; ?>
<a class="<?php echo $i?'decision-price':'decision-compare'; ?>" href="<?php echo esc_url($item['url']); ?>">
<div><h2><?php echo esc_html($item['title']); ?></h2><p><?php echo esc_html($item['subtitle'] ?? ''); ?></p><b><?php echo esc_html(($item['button'] ?? '') ?: 'مشاهده'),JaamStore\UI\Icons::get('arrow-left'); ?></b></div>
<?php if (!$i): ?><div class="decision-art"><?php endif; ?>
<?php foreach (array_filter([$item['image'] ?? '',$item['pair'] ?? '']) as $image): ?><img loading="lazy" src="<?php echo esc_url($image); ?>" alt=""><?php endforeach; ?>
<?php if (!$i): ?></div><?php endif; ?></a>
<?php endforeach; ?></section>
