<nav class="quick-categories" aria-label="دسته‌های پرطرفدار">
<?php foreach ($args as $item): ?>
<a href="<?php echo esc_url($item['url']); ?>"><span class="category-orb orb-<?php echo esc_attr(($item['style'] ?? '') ?: 'orange'); ?>">
<?php if (!empty($item['cord'])): ?><img class="cord" alt="" src="<?php echo esc_url(get_theme_file_uri('assets/images/store/cord.webp')); ?>"><?php endif; ?>
<?php if (!empty($item['image'])): ?><img alt="" src="<?php echo esc_url($item['image']); ?>"><?php endif; ?></span><?php echo esc_html($item['label'] ?? $item['title']); ?></a>
<?php endforeach; if ($url=jaam_page_url('categories')): ?><a class="all-cats" href="<?php echo esc_url($url); ?>"><span class="category-orb"><?php echo JaamStore\UI\Icons::get('grid-2x2',32); ?></span>همه دسته‌ها</a><?php endif; ?>
</nav>
